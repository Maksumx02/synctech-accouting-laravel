<?php

namespace App\Http\Controllers;

use App\Enums\ItemEntityType;
use App\Enums\JournalReferenceType;
use App\Enums\NormalBalance;
use App\Enums\SalesInvoiceStatus;
use App\Enums\TicketStatus;
use App\Models\AccountingPeriod;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\DownPaymentNote;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PaymentSplit;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Models\User;
use App\Services\AccountingLedgerService;
use App\Services\AuditService;
use App\Services\RbacPolicy;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request, AccountingLedgerService $ledger): View
    {
        $role = $request->user()->role;
        $startDate = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now()->toDateString();

        $canMargin = RbacPolicy::canViewGrossMargin($role);
        $canNet = RbacPolicy::canViewNetProfit($role);
        $canAudit = RbacPolicy::canViewAuditLog($role);

        // 1. Rekap Setoran Kasir (Kasir ke atas)
        $splits = PaymentSplit::query()
            ->whereHas('salesInvoice', fn ($q) => $q
                ->where('status', '!=', SalesInvoiceStatus::VOIDED->value)
                ->whereDate('created_at', '>=', $startDate)
                ->whereDate('created_at', '<=', $endDate))
            ->get();

        $byMethod = [
            'CASH' => Money::ZERO,
            'BANK_TRANSFER' => Money::ZERO,
            'QRIS' => Money::ZERO,
            'RECEIVABLE_AR' => Money::ZERO,
        ];
        foreach ($splits as $sp) {
            $m = $sp->payment_method?->value ?? 'CASH';
            if (! isset($byMethod[$m])) {
                $byMethod[$m] = Money::ZERO;
            }
            $byMethod[$m] = Money::add($byMethod[$m], $sp->amount);
        }

        $dpNotes = DownPaymentNote::query()
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->where('status', '!=', 'REFUNDED')
            ->get();
        $dpTotal = Money::ZERO;
        foreach ($dpNotes as $dp) {
            $dpTotal = Money::add($dpTotal, $dp->amount);
        }

        $periodInvoices = SalesInvoice::query()
            ->where('status', '!=', SalesInvoiceStatus::VOIDED->value)
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->get();
        $periodOmzet = Money::ZERO;
        foreach ($periodInvoices as $inv) {
            $periodOmzet = Money::add($periodOmzet, $inv->grand_total);
        }

        $cashierSummary = [
            'invoice_count' => $periodInvoices->count(),
            'total_omzet' => $periodOmzet,
            'cash' => $byMethod['CASH'],
            'bank_transfer' => $byMethod['BANK_TRANSFER'],
            'qris' => $byMethod['QRIS'],
            'receivable_ar' => $byMethod['RECEIVABLE_AR'],
            'dp_total' => $dpTotal,
            'dp_count' => $dpNotes->count(),
            'total_received' => Money::add(Money::add(Money::add($byMethod['CASH'], $byMethod['BANK_TRANSFER']), $byMethod['QRIS']), $dpTotal),
            'splits_count' => $splits->count(),
        ];

        // 2. Laporan Operasional & Teknisi (SPV ke atas)
        $opsReport = null;
        if ($canAudit) {
            $allActive = ServiceTicket::query()
                ->whereNotIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
                ->get();
            $statusCounts = [];
            foreach (TicketStatus::cases() as $st) {
                if (in_array($st, [TicketStatus::LUNAS, TicketStatus::BATAL], true)) {
                    continue;
                }
                $statusCounts[] = [
                    'label' => $st->adminLabel(),
                    'badge' => $st->badgeClass(),
                    'count' => $allActive->where('status', $st)->count(),
                ];
            }

            $finishedInPeriod = ServiceTicket::query()
                ->whereIn('status', [TicketStatus::SELESAI->value, TicketStatus::LUNAS->value])
                ->whereDate('updated_at', '>=', $startDate)
                ->whereDate('updated_at', '<=', $endDate)
                ->get();

            $techs = User::query()->where('is_active', true)->orderBy('full_name')->get()
                ->filter(fn (User $u) => $u->role->value === 'TEKNISI' || $allActive->where('technician_id', $u->id)->isNotEmpty() || $finishedInPeriod->where('technician_id', $u->id)->isNotEmpty())
                ->map(fn (User $u) => [
                    'name' => $u->full_name,
                    'role' => $u->role->label(),
                    'active_count' => $allActive->where('technician_id', $u->id)->count(),
                    'done_count' => $finishedInPeriod->where('technician_id', $u->id)->count(),
                ])->values();

            $lowStockItems = Item::query()
                ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
                ->where('is_active', true)
                ->get()
                ->filter(fn (Item $item) => $item->stock_available <= (int) $item->min_stock_alert)
                ->sortBy('stock_available')
                ->values();

            $opsReport = [
                'active_total' => $allActive->count(),
                'done_period' => $finishedInPeriod->count(),
                'status_counts' => $statusCounts,
                'technicians' => $techs,
                'low_stock_items' => $lowStockItems,
            ];
        }

        // 3. Piutang AR & Utang AP (Manager ke atas)
        $arInvoices = $canMargin
            ? SalesInvoice::query()->with('customer')->whereIn('status', ['UNPAID', 'PARTIAL'])->latest()->get()
            : collect();
        $apInvoices = $canMargin
            ? PurchaseInvoice::query()
                ->with('supplier')
                ->where('status', 'POSTED')
                ->where('payable_amount', '>', 0)
                ->orderBy('due_date')
                ->latest()
                ->get()
            : collect();

        $grossMargin = $canMargin ? $ledger->getGrossMarginReport($startDate, $endDate) : null;
        $income = $canNet ? $ledger->getIncomeStatement($startDate, $endDate) : null;
        $balanceSheet = $canNet ? $ledger->getBalanceSheet($endDate) : null;
        $cashFlow = $canNet ? $ledger->getCashFlowReport($startDate, $endDate) : null;
        $journals = $canMargin ? JournalEntry::query()->with(['lines.account', 'creator'])->latest('entry_date')->latest('created_at')->limit(50)->get() : collect();
        $auditLogs = $canAudit ? AuditLog::query()->with('actor')->latest('created_at')->limit(60)->get() : collect();

        // 4. Neraca Saldo (Trial Balance) & Buku Besar (General Ledger) — Manager+
        $trialBalance = null;
        $coaAccounts = collect();
        $ledgerAccount = null;
        $ledgerRows = collect();
        $ledgerOpening = Money::ZERO;
        $ledgerEnding = Money::ZERO;
        $ledgerAccountId = trim((string) $request->query('ledger_account_id', ''));

        if ($canMargin) {
            $coaAccounts = $ledger->listCoa();
            $tbRows = [];
            $tbTotalDebit = Money::ZERO;
            $tbTotalCredit = Money::ZERO;
            foreach ($ledger->computeAccountBalances(endDate: $endDate, includeOpening: true) as $row) {
                $bal = Money::normalize($row['balance']);
                $hasActivity = ! Money::isZero($bal) || ! Money::isZero($row['total_debit']) || ! Money::isZero($row['total_credit']);
                if (! $hasActivity) {
                    continue;
                }
                if ($row['normal_balance'] === NormalBalance::DEBIT->value) {
                    $dCol = Money::compare($bal, '0') >= 0 ? $bal : Money::ZERO;
                    $cCol = Money::compare($bal, '0') < 0 ? Money::abs($bal) : Money::ZERO;
                } else {
                    $dCol = Money::compare($bal, '0') < 0 ? Money::abs($bal) : Money::ZERO;
                    $cCol = Money::compare($bal, '0') >= 0 ? $bal : Money::ZERO;
                }
                $tbTotalDebit = Money::add($tbTotalDebit, $dCol);
                $tbTotalCredit = Money::add($tbTotalCredit, $cCol);
                $tbRows[] = [
                    'account_code' => $row['account_code'],
                    'account_name' => $row['account_name'],
                    'account_type' => $row['account_type'],
                    'debit' => $dCol,
                    'credit' => $cCol,
                    'balance' => $bal,
                ];
            }
            $trialBalance = [
                'as_of_date' => $endDate,
                'rows' => $tbRows,
                'total_debit' => $tbTotalDebit,
                'total_credit' => $tbTotalCredit,
                'is_balanced' => Money::compare($tbTotalDebit, $tbTotalCredit) === 0,
            ];

            if ($ledgerAccountId !== '') {
                $ledgerAccount = ChartOfAccount::query()->find($ledgerAccountId);
                if ($ledgerAccount) {
                    $prior = JournalLine::query()
                        ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as sum_d, COALESCE(SUM(journal_lines.credit), 0) as sum_c')
                        ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                        ->where('journal_entries.is_posted', true)
                        ->where('journal_lines.account_id', $ledgerAccount->id)
                        ->whereDate('journal_entries.entry_date', '<', $startDate)
                        ->first();

                    $priorD = Money::normalize($prior?->sum_d ?? 0);
                    $priorC = Money::normalize($prior?->sum_c ?? 0);
                    $openBase = Money::normalize($ledgerAccount->opening_balance);
                    $ledgerOpening = $ledgerAccount->normal_balance === NormalBalance::DEBIT
                        ? Money::sub(Money::add($openBase, $priorD), $priorC)
                        : Money::sub(Money::add($openBase, $priorC), $priorD);

                    $lines = JournalLine::query()
                        ->select('journal_lines.*', 'journal_entries.entry_date', 'journal_entries.journal_number', 'journal_entries.description as entry_description')
                        ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                        ->where('journal_entries.is_posted', true)
                        ->where('journal_lines.account_id', $ledgerAccount->id)
                        ->whereDate('journal_entries.entry_date', '>=', $startDate)
                        ->whereDate('journal_entries.entry_date', '<=', $endDate)
                        ->orderBy('journal_entries.entry_date')
                        ->orderBy('journal_entries.created_at')
                        ->orderBy('journal_lines.id')
                        ->get();

                    $running = $ledgerOpening;
                    $mapped = [];
                    foreach ($lines as $ln) {
                        $d = Money::normalize($ln->debit);
                        $c = Money::normalize($ln->credit);
                        $running = $ledgerAccount->normal_balance === NormalBalance::DEBIT
                            ? Money::sub(Money::add($running, $d), $c)
                            : Money::sub(Money::add($running, $c), $d);
                        $mapped[] = [
                            'entry_date' => $ln->entry_date,
                            'journal_number' => $ln->journal_number,
                            'description' => $ln->memo ?: $ln->entry_description,
                            'debit' => $d,
                            'credit' => $c,
                            'running_balance' => $running,
                        ];
                    }
                    $ledgerRows = collect($mapped);
                    $ledgerEnding = $running;
                }
            }
        }

        $defaultTab = ($canMargin && $ledgerAccountId !== '')
            ? 'buku_besar'
            : ($canNet ? 'laba_rugi' : ($canMargin ? 'margin' : ($canAudit ? 'operasional' : 'kasir')));

        $accountingPeriods = $canMargin
            ? AccountingPeriod::query()->with(['closedBy', 'reopenedBy'])->orderByDesc('period_ym')->limit(24)->get()
            : collect();

        return view('reports.index', compact(
            'startDate', 'endDate', 'canMargin', 'canNet', 'canAudit', 'defaultTab',
            'cashierSummary', 'opsReport', 'arInvoices', 'apInvoices',
            'grossMargin', 'income', 'balanceSheet', 'cashFlow', 'journals', 'auditLogs',
            'trialBalance', 'coaAccounts', 'ledgerAccount', 'ledgerRows', 'ledgerOpening', 'ledgerEnding', 'ledgerAccountId',
            'accountingPeriods'
        ));
    }

    public function storeManualJournal(Request $request, AccountingLedgerService $ledger, AuditService $audit): RedirectResponse
    {
        abort_unless(RbacPolicy::canViewGrossMargin($request->user()->role), 403, 'Bukti Jurnal Umum Manual khusus Manager ke atas.');

        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'uuid', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:200'],
        ]);

        $acctMap = ChartOfAccount::query()
            ->whereIn('id', collect($data['lines'])->pluck('account_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $mappedLines = [];
        foreach ($data['lines'] as $ln) {
            $d = Money::normalize($ln['debit'] ?? 0);
            $c = Money::normalize($ln['credit'] ?? 0);
            if (Money::isZero($d) && Money::isZero($c)) {
                continue;
            }
            $acct = $acctMap->get($ln['account_id']);
            if (! $acct) {
                continue;
            }
            $mappedLines[] = [
                'account' => $acct,
                'debit' => $d,
                'credit' => $c,
                'memo' => $ln['memo'] ?? null,
            ];
        }

        if (count($mappedLines) < 2) {
            return back()->with('error', 'Bukti Jurnal Umum minimal berisi 2 baris akun yang bernilai.');
        }

        try {
            $entry = $ledger->createBalancedJournal(
                entryDate: $data['entry_date'],
                description: $data['description'],
                referenceType: JournalReferenceType::MANUAL_JOURNAL,
                referenceId: null,
                lines: $mappedLines,
                createdBy: $request->user(),
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $audit->log(
            actor: $request->user(),
            action: 'MANUAL_JOURNAL_POSTED',
            entityType: 'journal_entries',
            entityId: $entry->id,
            reason: $data['description'],
            afterData: ['journal_number' => $entry->journal_number, 'total_debit' => $entry->total_debit, 'total_credit' => $entry->total_credit],
            ipAddress: $request->ip(),
        );

        return redirect()->route('reports.index', ['start_date' => $request->input('start_date', now()->startOfMonth()->toDateString()), 'end_date' => $request->input('end_date', now()->toDateString())])
            ->with('status', "Bukti Jurnal Umum {$entry->journal_number} berhasil diposting.");
    }

    public function dailyClosing(Request $request, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canViewGrossMargin($request->user()->role), 403);
        $closing = $ledger->generateDailyClosing();

        return back()->with('status', "Tutup buku harian tanggal {$closing->closing_date->toDateString()} berhasil disimpan.");
    }

    public function closePeriod(Request $request, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canViewGrossMargin($request->user()->role), 403, 'Tutup buku bulanan khusus Manager ke atas.');
        $data = $request->validate([
            'period_ym' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $period = $ledger->closeAccountingPeriod($data['period_ym'], $request->user(), $data['notes'] ?? null);

        return back()->with('status', "Periode akuntansi {$period->period_ym} berhasil ditutup buku (terkunci).");
    }

    public function reopenPeriod(Request $request, AccountingPeriod $period, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canViewGrossMargin($request->user()->role), 403, 'Buka kembali periode khusus Manager ke atas.');
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $updated = $ledger->reopenAccountingPeriod($period->id, $request->user(), $data['reason']);

        return back()->with('status', "Periode akuntansi {$updated->period_ym} dibuka kembali.");
    }

    public function pdf(Request $request, AccountingLedgerService $ledger): Response
    {
        abort_unless(RbacPolicy::canViewNetProfit($request->user()->role), 403, 'Laporan keuangan PDF hanya untuk Owner.');

        $startDate = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $endDate = $request->query('end_date') ?: now()->toDateString();

        $company = AppSetting::getValue('company_profile', ['name' => 'Synctech Solution']);
        $income = $ledger->getIncomeStatement($startDate, $endDate);
        $balanceSheet = $ledger->getBalanceSheet($endDate);
        $cashFlow = $ledger->getCashFlowReport($startDate, $endDate);

        $pdf = Pdf::loadView('pdf.financial-report', compact('company', 'startDate', 'endDate', 'income', 'balanceSheet', 'cashFlow'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream("Laporan-Keuangan-{$startDate}-sd-{$endDate}.pdf");
    }
}
