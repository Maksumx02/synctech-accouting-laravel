<?php

namespace App\Services;

use App\Enums\AccountType;
use App\Enums\JournalReferenceType;
use App\Enums\NormalBalance;
use App\Enums\PaymentMethod;
use App\Enums\SyncStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\ConflictException;
use App\Exceptions\DomainException;
use App\Exceptions\ForbiddenDomainException;
use App\Exceptions\NotFoundDomainException;
use App\Models\AccountingPeriod;
use App\Models\ChartOfAccount;
use App\Models\DailyClosingLog;
use App\Models\DownPaymentNote;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\PayrollRecord;
use App\Models\ServiceTicket;
use App\Models\TicketPartUsage;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * AccountingLedgerService — Double-Entry Ledger otomatis & laporan keuangan standar Accurate 5.
 */
class AccountingLedgerService
{
    public const PAYMENT_METHOD_ACCOUNT_CODE = [
        PaymentMethod::CASH->value => '1-101',
        PaymentMethod::BANK_TRANSFER->value => '1-102',
        PaymentMethod::QRIS->value => '1-103',
        PaymentMethod::RECEIVABLE_AR->value => '1-201',
        PaymentMethod::CREDIT_AP->value => '2-101',
    ];

    public const PAYROLL_CATEGORY_ACCOUNT_CODE = [
        'GAJI' => '6-201',
        'HONOR' => '6-202',
        'UANG_MAKAN' => '6-203',
    ];

    public const PAYROLL_CATEGORY_LABELS = [
        'GAJI' => 'Gaji Karyawan',
        'HONOR' => 'Honor Magang/Junior',
        'UANG_MAKAN' => 'Uang Makan',
    ];

    public function __construct(
        private readonly DocumentCodeGenerator $codes = new DocumentCodeGenerator(),
        private readonly AuditService $audit = new AuditService(),
    ) {}

    public function getAccountByCode(string $code): ChartOfAccount
    {
        $acct = ChartOfAccount::query()->where('code', $code)->first();
        if (! $acct) {
            throw new NotFoundDomainException("Akun CoA '{$code}' tidak ditemukan. Pastikan seeder sudah dijalankan.");
        }

        return $acct;
    }

    public function getAccountForPaymentMethod(PaymentMethod $method): ChartOfAccount
    {
        $code = self::PAYMENT_METHOD_ACCOUNT_CODE[$method->value] ?? null;
        if (! $code) {
            throw new DomainException("Metode pembayaran {$method->value} tidak memiliki pemetaan akun CoA.");
        }

        return $this->getAccountByCode($code);
    }

    public function resolvePaymentAccount(PaymentMethod $method, ?string $accountId = null): ChartOfAccount
    {
        if ($accountId !== null && in_array($method, [PaymentMethod::CASH, PaymentMethod::BANK_TRANSFER, PaymentMethod::QRIS], true)) {
            $acct = ChartOfAccount::query()->find($accountId);
            if (! $acct || ! $acct->is_active) {
                throw new NotFoundDomainException('Akun kas/bank yang dipilih tidak ditemukan atau nonaktif.');
            }
            if (! $acct->is_cash_or_bank) {
                throw new DomainException("Akun '{$acct->code} {$acct->name}' bukan akun kas/bank/QRIS.");
            }

            return $acct;
        }

        return $this->getAccountForPaymentMethod($method);
    }

    /**
     * @return Collection<int, ChartOfAccount>
     */
    public function listCashBankAccounts(): Collection
    {
        return ChartOfAccount::query()
            ->where('is_cash_or_bank', true)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getCashBankBalances(): array
    {
        $accounts = $this->listCashBankAccounts();
        $ids = $accounts->pluck('id')->all();
        $totals = [];

        if (! empty($ids)) {
            $rows = JournalLine::query()
                ->selectRaw('journal_lines.account_id, COALESCE(SUM(journal_lines.debit), 0) as sum_d, COALESCE(SUM(journal_lines.credit), 0) as sum_c')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->where('journal_entries.is_posted', true)
                ->whereIn('journal_lines.account_id', $ids)
                ->groupBy('journal_lines.account_id')
                ->get();

            foreach ($rows as $row) {
                $totals[$row->account_id] = [Money::normalize($row->sum_d), Money::normalize($row->sum_c)];
            }
        }

        $result = [];
        foreach ($accounts as $a) {
            [$d, $c] = $totals[$a->id] ?? [Money::ZERO, Money::ZERO];
            $opening = Money::normalize($a->opening_balance);
            $current = Money::sub(Money::add($opening, $d), $c);
            $result[] = [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'opening_balance' => $opening,
                'total_debit' => $d,
                'total_credit' => $c,
                'current_balance' => $current,
                'is_active' => $a->is_active,
            ];
        }

        return $result;
    }

    public function transferCashBank(
        string $fromAccountId,
        string $toAccountId,
        string|int|float $amount,
        User $actor,
        ?string $notes = null,
    ): JournalEntry {
        if ($fromAccountId === $toAccountId) {
            throw new DomainException('Akun asal dan akun tujuan transfer tidak boleh sama.');
        }

        $src = ChartOfAccount::query()->find($fromAccountId);
        $dst = ChartOfAccount::query()->find($toAccountId);
        if (! $src || ! $dst) {
            throw new NotFoundDomainException('Akun kas/bank asal atau tujuan tidak ditemukan.');
        }
        if (! $src->is_cash_or_bank || ! $dst->is_cash_or_bank) {
            throw new DomainException('Transfer hanya diperbolehkan antar akun kas/bank/QRIS.');
        }

        $amt = Money::normalize($amount);
        if (! Money::isPositive($amt)) {
            throw new DomainException('Nominal transfer harus lebih dari Rp 0.');
        }

        $desc = trim((string) $notes) !== '' ? trim((string) $notes) : "Transfer {$src->name} -> {$dst->name}";

        $entry = $this->createBalancedJournal(
            entryDate: now()->toDateString(),
            description: $desc,
            referenceType: JournalReferenceType::CASH_TRANSFER,
            referenceId: null,
            lines: [
                ['account' => $dst, 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => "Masuk dari {$src->code} {$src->name}"],
                ['account' => $src, 'debit' => Money::ZERO, 'credit' => $amt, 'memo' => "Keluar ke {$dst->code} {$dst->name}"],
            ],
            createdBy: $actor,
        );

        $this->audit->log(
            actor: $actor,
            action: 'CASH_BANK_TRANSFER',
            entityType: 'journal_entries',
            entityId: $entry->id,
            reason: $desc,
            afterData: ['from' => $src->code, 'to' => $dst->code, 'amount' => $amt],
        );

        return $entry;
    }

    /**
     * @param  list<string>  $deductionUsageIds
     * @return array<string, mixed>
     */
    public function recordPayrollPayment(
        string $category,
        string $recipientName,
        string|int|float $amount,
        User $actor,
        ?string $accountId = null,
        ?string $periodLabel = null,
        ?string $notes = null,
        ?string $userId = null,
        ?string $periodYm = null,
        array $deductionUsageIds = [],
    ): array {
        $cat = strtoupper(trim($category));
        if (! isset(self::PAYROLL_CATEGORY_ACCOUNT_CODE[$cat])) {
            throw new DomainException("Kategori penggajian '{$category}' tidak valid (GAJI / HONOR / UANG_MAKAN).");
        }

        if (in_array($cat, ['GAJI', 'HONOR'], true) && ! in_array($actor->role, [UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER], true)) {
            throw new ForbiddenDomainException('Hanya Manager atau Owner yang berhak mencatat pembayaran Gaji dan Honor.');
        }

        $grossAmt = Money::normalize($amount);
        if (! Money::isPositive($grossAmt)) {
            throw new DomainException('Nominal pembayaran harus lebih dari Rp 0.');
        }

        $selectedUser = ! empty($userId) ? User::query()->find($userId) : null;
        $recipient = trim($recipientName) !== '' ? trim($recipientName) : ($selectedUser?->full_name ?? '');
        if ($recipient === '') {
            throw new DomainException('Nama penerima wajib diisi.');
        }

        $expenseCode = self::PAYROLL_CATEGORY_ACCOUNT_CODE[$cat];
        $expenseAcct = $this->getAccountByCode($expenseCode);
        $fundingAcct = $this->resolvePaymentAccount(PaymentMethod::CASH, $accountId);
        $label = self::PAYROLL_CATEGORY_LABELS[$cat];
        $resolvedPeriodYm = ($periodYm && preg_match('/^\d{4}-\d{2}$/', trim($periodYm))) ? trim($periodYm) : now()->format('Y-m');

        return DB::transaction(function () use (
            $cat, $grossAmt, $selectedUser, $recipient, $expenseCode, $expenseAcct, $fundingAcct,
            $label, $periodLabel, $notes, $resolvedPeriodYm, $deductionUsageIds, $actor
        ): array {
            $deductionUsages = collect();
            $deductionTotal = Money::ZERO;
            if (! empty($deductionUsageIds)) {
                $deductionUsages = TicketPartUsage::query()
                    ->whereIn('id', $deductionUsageIds)
                    ->where('cost_bearer', 'TECHNICIAN_DEDUCTION')
                    ->whereNull('deducted_payroll_record_id')
                    ->get();

                foreach ($deductionUsages as $u) {
                    $deductionTotal = Money::add($deductionTotal, Money::mul($u->unit_hpp_snapshot, (string) $u->quantity));
                }
            }

            if (Money::compare($deductionTotal, $grossAmt) > 0) {
                throw new DomainException("Total potongan part ({$deductionTotal}) melebihi gaji bruto ({$grossAmt}).");
            }
            $netAmt = Money::sub($grossAmt, $deductionTotal);

            $parts = ["{$label} - {$recipient}"];
            if ($periodLabel !== null && trim($periodLabel) !== '') {
                $parts[] = 'Periode: '.trim($periodLabel);
            }
            if (Money::isPositive($deductionTotal)) {
                $parts[] = "Potongan Part: {$deductionTotal}";
            }
            if ($notes !== null && trim($notes) !== '') {
                $parts[] = trim($notes);
            }
            $description = implode(' | ', $parts);

            $lines = [
                ['account' => $expenseAcct, 'debit' => $grossAmt, 'credit' => Money::ZERO, 'memo' => $recipient],
            ];
            if (Money::isPositive($deductionTotal)) {
                $empArAcct = $this->ensureStandardAccount('1-202', 'Piutang Karyawan (Potongan Part)', AccountType::ASSET, NormalBalance::DEBIT);
                $lines[] = ['account' => $empArAcct, 'debit' => Money::ZERO, 'credit' => $deductionTotal, 'memo' => "Pelunasan potongan part {$recipient}"];
            }
            if (Money::isPositive($netAmt)) {
                $lines[] = ['account' => $fundingAcct, 'debit' => Money::ZERO, 'credit' => $netAmt, 'memo' => "{$label} bersih ke {$recipient}"];
            }

            $entry = $this->createBalancedJournal(
                entryDate: now()->toDateString(),
                description: $description,
                referenceType: JournalReferenceType::PAYROLL_EXPENSE,
                referenceId: null,
                lines: $lines,
                createdBy: $actor,
            );

            $record = PayrollRecord::query()->create([
                'payroll_number' => $this->codes->payrollNumber(),
                'user_id' => $selectedUser?->id,
                'recipient_name' => $recipient,
                'category' => $cat,
                'period_ym' => $resolvedPeriodYm,
                'period_label' => $periodLabel ? trim($periodLabel) : null,
                'gross_amount' => $grossAmt,
                'deduction_amount' => $deductionTotal,
                'net_amount' => $netAmt,
                'account_id' => $fundingAcct->id,
                'journal_entry_id' => $entry->id,
                'notes' => $notes ? trim($notes) : null,
                'paid_at' => now(),
                'created_by_id' => $actor->id,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            if ($deductionUsages->isNotEmpty()) {
                TicketPartUsage::query()
                    ->whereIn('id', $deductionUsages->pluck('id')->all())
                    ->update([
                        'deducted_payroll_record_id' => $record->id,
                        'sync_status' => SyncStatus::PENDING->value,
                    ]);
            }

            $this->audit->log(
                actor: $actor,
                action: 'PAYROLL_EXPENSE_RECORDED',
                entityType: 'payroll_records',
                entityId: $record->id,
                reason: $description,
                afterData: [
                    'payroll_number' => $record->payroll_number,
                    'category' => $cat,
                    'account_code' => $expenseCode,
                    'funding_account' => $fundingAcct->code,
                    'recipient_name' => $recipient,
                    'gross_amount' => $grossAmt,
                    'deduction_amount' => $deductionTotal,
                    'net_amount' => $netAmt,
                    'deducted_usage_count' => $deductionUsages->count(),
                ],
            );

            return [
                'id' => $record->id,
                'payroll_number' => $record->payroll_number,
                'journal_number' => $entry->journal_number,
                'entry_date' => $entry->entry_date->toDateString(),
                'period_ym' => $resolvedPeriodYm,
                'category' => $cat,
                'recipient_name' => $recipient,
                'amount' => $netAmt,
                'gross_amount' => $grossAmt,
                'deduction_amount' => $deductionTotal,
                'net_amount' => $netAmt,
                'account_code' => $fundingAcct->code,
                'account_name' => $fundingAcct->name,
                'description' => $entry->description,
                'created_at' => $record->created_at?->toIso8601String(),
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPayrollPayments(User $actor, int $limit = 100): array
    {
        $canViewSalary = in_array($actor->role, [UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER], true);

        $records = PayrollRecord::query()
            ->with(['account', 'journalEntry', 'user'])
            ->latest('paid_at')
            ->limit($limit)
            ->get();

        $result = [];
        $linkedJournalIds = [];

        foreach ($records as $rec) {
            if (! $canViewSalary && in_array($rec->category, ['GAJI', 'HONOR'], true)) {
                continue;
            }
            if ($rec->journal_entry_id) {
                $linkedJournalIds[$rec->journal_entry_id] = true;
            }
            $result[] = [
                'id' => $rec->id,
                'payroll_number' => $rec->payroll_number,
                'journal_number' => $rec->journalEntry?->journal_number ?? '-',
                'entry_date' => $rec->paid_at?->toDateString() ?? $rec->created_at?->toDateString(),
                'period_ym' => $rec->period_ym,
                'category' => $rec->category,
                'recipient_name' => $rec->recipient_name,
                'user_username' => $rec->user?->username,
                'gross_amount' => Money::normalize($rec->gross_amount),
                'deduction_amount' => Money::normalize($rec->deduction_amount),
                'net_amount' => Money::normalize($rec->net_amount),
                'amount' => Money::normalize($rec->net_amount),
                'account_code' => $rec->account?->code ?? '-',
                'account_name' => $rec->account?->name ?? '-',
                'description' => $rec->journalEntry?->description ?? ($rec->notes ?? $rec->category),
                'created_at' => $rec->created_at?->toIso8601String(),
            ];
        }

        // Backward-compatible fallback for legacy payroll journals before v1.1
        $entries = JournalEntry::query()
            ->with('lines')
            ->where('reference_type', JournalReferenceType::PAYROLL_EXPENSE->value)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();

        if ($entries->isNotEmpty()) {
            $acctMap = $this->listCoa()->keyBy('id');
            $codeToCategory = array_flip(self::PAYROLL_CATEGORY_ACCOUNT_CODE);

            foreach ($entries as $entry) {
                if (isset($linkedJournalIds[$entry->id])) {
                    continue;
                }
                $debitLine = $entry->lines->first(fn (JournalLine $ln) => Money::isPositive($ln->debit));
                $creditLine = $entry->lines->first(fn (JournalLine $ln) => Money::isPositive($ln->credit));
                if (! $debitLine || ! $creditLine) {
                    continue;
                }
                $expAcct = $acctMap->get($debitLine->account_id);
                $fundAcct = $acctMap->get($creditLine->account_id);
                if (! $expAcct || ! $fundAcct) {
                    continue;
                }
                $cat = $codeToCategory[$expAcct->code] ?? null;
                if (! $cat) {
                    continue;
                }
                if (! $canViewSalary && in_array($cat, ['GAJI', 'HONOR'], true)) {
                    continue;
                }

                $amt = Money::normalize($debitLine->debit);
                $result[] = [
                    'id' => $entry->id,
                    'payroll_number' => '-',
                    'journal_number' => $entry->journal_number,
                    'entry_date' => $entry->entry_date->toDateString(),
                    'period_ym' => $entry->entry_date->format('Y-m'),
                    'category' => $cat,
                    'recipient_name' => $debitLine->memo ?: $entry->description,
                    'user_username' => null,
                    'gross_amount' => $amt,
                    'deduction_amount' => Money::ZERO,
                    'net_amount' => $amt,
                    'amount' => $amt,
                    'account_code' => $fundAcct->code,
                    'account_name' => $fundAcct->name,
                    'description' => $entry->description,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ];
            }
        }

        return $result;
    }

    /**
     * @return Collection<int, ChartOfAccount>
     */
    public function listCoa(): Collection
    {
        return ChartOfAccount::query()->orderBy('code')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCoa(array $data, User $actor): ChartOfAccount
    {
        $code = trim((string) $data['code']);
        if (ChartOfAccount::query()->where('code', $code)->exists()) {
            throw new ConflictException("Kode akun '{$code}' sudah digunakan.");
        }

        $acct = ChartOfAccount::query()->create([
            'code' => $code,
            'name' => trim((string) $data['name']),
            'account_type' => $data['account_type'] instanceof AccountType ? $data['account_type'] : AccountType::from((string) $data['account_type']),
            'normal_balance' => $data['normal_balance'] instanceof NormalBalance ? $data['normal_balance'] : NormalBalance::from((string) $data['normal_balance']),
            'parent_id' => $data['parent_id'] ?? null,
            'is_system_account' => false,
            'is_cash_or_bank' => (bool) ($data['is_cash_or_bank'] ?? false),
            'opening_balance' => Money::normalize($data['opening_balance'] ?? 0),
            'is_active' => true,
            'node_origin' => config('synchtech.node_origin', 'PC'),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log(
            actor: $actor,
            action: 'COA_CREATED',
            entityType: 'chart_of_accounts',
            entityId: $acct->id,
            afterData: ['code' => $acct->code, 'name' => $acct->name, 'type' => $acct->account_type->value],
        );

        return $acct;
    }

    public function updateOpeningBalance(string $accountId, string|int|float $openingBalance, string $reason, User $actor): ChartOfAccount
    {
        $acct = ChartOfAccount::query()->find($accountId);
        if (! $acct) {
            throw new NotFoundDomainException('Akun CoA tidak ditemukan.');
        }

        $before = Money::normalize($acct->opening_balance);
        $after = Money::normalize($openingBalance);
        $acct->update([
            'opening_balance' => $after,
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log(
            actor: $actor,
            action: 'COA_OPENING_BALANCE_UPDATED',
            entityType: 'chart_of_accounts',
            entityId: $acct->id,
            reason: $reason,
            beforeData: ['opening_balance' => $before],
            afterData: ['opening_balance' => $after],
        );

        return $acct->fresh();
    }

    /**
     * Buat header + baris jurnal setelah validasi ketat SUM(debit) == SUM(credit) > 0.
     *
     * @param  list<array{account: ChartOfAccount, debit: string|int|float, credit: string|int|float, memo?: string|null}>  $lines
     */
    public function createBalancedJournal(
        string|CarbonInterface $entryDate,
        string $description,
        JournalReferenceType $referenceType,
        ?string $referenceId,
        array $lines,
        User $createdBy,
        bool $isReversal = false,
        ?string $reversedEntryId = null,
    ): JournalEntry {
        $normalizedLines = [];
        $totalDebit = Money::ZERO;
        $totalCredit = Money::ZERO;

        foreach ($lines as $line) {
            $d = Money::normalize($line['debit'] ?? 0);
            $c = Money::normalize($line['credit'] ?? 0);
            if (Money::isZero($d) && Money::isZero($c)) {
                continue;
            }
            if (Money::isNegative($d) || Money::isNegative($c) || (Money::isPositive($d) && Money::isPositive($c))) {
                throw new DomainException('Setiap baris jurnal wajib bernilai eksklusif debit > 0 atau credit > 0.');
            }
            $totalDebit = Money::add($totalDebit, $d);
            $totalCredit = Money::add($totalCredit, $c);
            $normalizedLines[] = [
                'account' => $line['account'],
                'debit' => $d,
                'credit' => $c,
                'memo' => $line['memo'] ?? null,
            ];
        }

        if (count($normalizedLines) < 2) {
            throw new DomainException('Jurnal double-entry wajib memiliki minimal 2 baris (debit & kredit).');
        }
        if (! Money::isPositive($totalDebit) || Money::compare($totalDebit, $totalCredit) !== 0) {
            throw new DomainException("Jurnal tidak seimbang: SUM(debit)={$totalDebit} != SUM(credit)={$totalCredit}.");
        }

        $dateStr = $entryDate instanceof CarbonInterface ? $entryDate->toDateString() : $entryDate;
        $this->assertPeriodOpen($dateStr);

        return DB::transaction(function () use (
            $dateStr,
            $description,
            $referenceType,
            $referenceId,
            $normalizedLines,
            $createdBy,
            $isReversal,
            $reversedEntryId,
        ): JournalEntry {
            $node = config('synchtech.node_origin', 'PC');
            $entry = JournalEntry::query()->create([
                'journal_number' => $this->codes->journalNumber(),
                'entry_date' => $dateStr,
                'description' => $description,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'is_reversal' => $isReversal,
                'reversed_entry_id' => $reversedEntryId,
                'is_posted' => true,
                'created_by_id' => $createdBy->id,
                'node_origin' => $node,
                'sync_status' => SyncStatus::PENDING->value,
            ]);

            foreach ($normalizedLines as $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account']->id,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                    'node_origin' => $node,
                    'sync_status' => SyncStatus::PENDING->value,
                ]);
            }

            return $entry->load('lines');
        });
    }

    public function postNotaDp(
        string $dpId,
        string $dpNumber,
        string|int|float $amount,
        ChartOfAccount $cashAccount,
        User $actor,
        string|CarbonInterface|null $entryDate = null,
    ): JournalEntry {
        $amt = Money::normalize($amount);
        $dpLiability = $this->getAccountByCode('2-201');

        return $this->createBalancedJournal(
            entryDate: $entryDate ?? now()->toDateString(),
            description: "Penerimaan Nota DP {$dpNumber}",
            referenceType: JournalReferenceType::NOTA_DP,
            referenceId: $dpId,
            lines: [
                ['account' => $cashAccount, 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => "DP masuk {$dpNumber}"],
                ['account' => $dpLiability, 'debit' => Money::ZERO, 'credit' => $amt, 'memo' => "Kewajiban DP {$dpNumber}"],
            ],
            createdBy: $actor,
        );
    }

    public function ensureStandardAccount(
        string $code,
        string $name,
        AccountType $type,
        NormalBalance $normal,
    ): ChartOfAccount {
        return ChartOfAccount::query()->firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'account_type' => $type,
                'normal_balance' => $normal,
                'is_system_account' => true,
                'is_cash_or_bank' => false,
                'opening_balance' => 0.00,
                'is_active' => true,
                'sync_status' => SyncStatus::SYNCED->value,
            ]
        );
    }

    public function postPurchaseSparepart(
        string $invoiceId,
        string $invoiceNumber,
        string|int|float $totalInventoryCost,
        ChartOfAccount $creditAccount,
        User $actor,
        string|CarbonInterface $entryDate,
        string|int|float $taxAmount = 0,
        ?ChartOfAccount $payableAccount = null,
        string|int|float $paidNowAmount = 0,
        string|int|float $payableAmount = 0,
    ): JournalEntry {
        $cost = Money::normalize($totalInventoryCost);
        $tax = Money::normalize($taxAmount);
        $invAcct = $this->getAccountByCode('1-301');

        $lines = [
            ['account' => $invAcct, 'debit' => $cost, 'credit' => Money::ZERO, 'memo' => "Persediaan {$invoiceNumber}"],
        ];
        if (Money::isPositive($tax)) {
            $ppnAcct = $this->ensureStandardAccount('1-401', 'PPN Masukan', AccountType::ASSET, NormalBalance::DEBIT);
            $lines[] = ['account' => $ppnAcct, 'debit' => $tax, 'credit' => Money::ZERO, 'memo' => "PPN Masukan 11% {$invoiceNumber}"];
        }

        $paidNow = Money::normalize($paidNowAmount);
        $payable = Money::normalize($payableAmount);
        $grandTotal = Money::add($cost, $tax);

        if ($payableAccount && Money::isPositive($paidNow) && Money::isPositive($payable)) {
            $lines[] = ['account' => $creditAccount, 'debit' => Money::ZERO, 'credit' => $paidNow, 'memo' => "DP/Bayar awal {$invoiceNumber}"];
            $lines[] = ['account' => $payableAccount, 'debit' => Money::ZERO, 'credit' => $payable, 'memo' => "Hutang usaha {$invoiceNumber}"];
        } else {
            $lines[] = ['account' => $creditAccount, 'debit' => Money::ZERO, 'credit' => $grandTotal, 'memo' => "Pembayaran/Hutang {$invoiceNumber}"];
        }

        return $this->createBalancedJournal(
            entryDate: $entryDate,
            description: "Faktur Beli Sparepart {$invoiceNumber} (termasuk ongkir/diskon)".(Money::isPositive($tax) ? ' + PPN 11%' : ''),
            referenceType: JournalReferenceType::FAKTUR_BELI_SPAREPART,
            referenceId: $invoiceId,
            lines: $lines,
            createdBy: $actor,
        );
    }

    /**
     * @param  list<array{account: ChartOfAccount, amount: string|int|float, memo: string}>  $expenseDebits
     */
    public function postPurchaseOperational(
        string $invoiceId,
        string $invoiceNumber,
        array $expenseDebits,
        ChartOfAccount $creditAccount,
        User $actor,
        string|CarbonInterface $entryDate,
        string|int|float $taxAmount = 0,
        ?ChartOfAccount $payableAccount = null,
        string|int|float $paidNowAmount = 0,
        string|int|float $payableAmount = 0,
    ): JournalEntry {
        $total = Money::ZERO;
        $lines = [];

        foreach ($expenseDebits as $row) {
            $amt = Money::normalize($row['amount']);
            $total = Money::add($total, $amt);
            $lines[] = ['account' => $row['account'], 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => $row['memo']];
        }

        $tax = Money::normalize($taxAmount);
        if (Money::isPositive($tax)) {
            $ppnAcct = $this->ensureStandardAccount('1-401', 'PPN Masukan', AccountType::ASSET, NormalBalance::DEBIT);
            $lines[] = ['account' => $ppnAcct, 'debit' => $tax, 'credit' => Money::ZERO, 'memo' => "PPN Masukan 11% {$invoiceNumber}"];
            $total = Money::add($total, $tax);
        }

        $paidNow = Money::normalize($paidNowAmount);
        $payable = Money::normalize($payableAmount);

        if ($payableAccount && Money::isPositive($paidNow) && Money::isPositive($payable)) {
            $lines[] = ['account' => $creditAccount, 'debit' => Money::ZERO, 'credit' => $paidNow, 'memo' => "DP/Bayar awal {$invoiceNumber}"];
            $lines[] = ['account' => $payableAccount, 'debit' => Money::ZERO, 'credit' => $payable, 'memo' => "Hutang usaha {$invoiceNumber}"];
        } else {
            $lines[] = ['account' => $creditAccount, 'debit' => Money::ZERO, 'credit' => $total, 'memo' => "Pembayaran/Hutang {$invoiceNumber}"];
        }

        return $this->createBalancedJournal(
            entryDate: $entryDate,
            description: "Faktur Beli Operasional / Consumables {$invoiceNumber}".(Money::isPositive($tax) ? ' + PPN 11%' : ''),
            referenceType: JournalReferenceType::FAKTUR_BELI_OPERASIONAL,
            referenceId: $invoiceId,
            lines: $lines,
            createdBy: $actor,
        );
    }

    /**
     * @param  list<array{account: ChartOfAccount, amount: string|int|float, memo: string}>  $paymentDebits
     * @param  list<array{account: ChartOfAccount, amount: string|int|float, memo: string}>  $hppDebits
     */
    public function postSalesInvoice(
        string $invoiceId,
        string $invoiceNumber,
        array $paymentDebits,
        string|int|float $dpDeducted,
        string|int|float $serviceRevenue,
        string|int|float $partsRevenue,
        string|int|float $checkFeeRevenue,
        string|int|float $totalHpp,
        User $actor,
        string|CarbonInterface|null $entryDate = null,
        array $hppDebits = [],
        string|int|float $taxAmount = 0,
    ): JournalEntry {
        $lines = [];

        foreach ($paymentDebits as $row) {
            $amt = Money::normalize($row['amount']);
            if (Money::isPositive($amt)) {
                $lines[] = ['account' => $row['account'], 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => $row['memo']];
            }
        }

        $dp = Money::normalize($dpDeducted);
        if (Money::isPositive($dp)) {
            $lines[] = ['account' => $this->getAccountByCode('2-201'), 'debit' => $dp, 'credit' => Money::ZERO, 'memo' => "Auto-potong DP {$invoiceNumber}"];
        }

        $svc = Money::normalize($serviceRevenue);
        if (Money::isPositive($svc)) {
            $lines[] = ['account' => $this->getAccountByCode('4-101'), 'debit' => Money::ZERO, 'credit' => $svc, 'memo' => "Jasa servis {$invoiceNumber}"];
        }

        $parts = Money::normalize($partsRevenue);
        if (Money::isPositive($parts)) {
            $lines[] = ['account' => $this->getAccountByCode('4-102'), 'debit' => Money::ZERO, 'credit' => $parts, 'memo' => "Sparepart {$invoiceNumber}"];
        }

        $check = Money::normalize($checkFeeRevenue);
        if (Money::isPositive($check)) {
            $lines[] = ['account' => $this->getAccountByCode('4-103'), 'debit' => Money::ZERO, 'credit' => $check, 'memo' => "Jasa cek {$invoiceNumber}"];
        }

        $tax = Money::normalize($taxAmount);
        if (Money::isPositive($tax)) {
            $ppnOutAcct = $this->ensureStandardAccount('2-104', 'PPN Keluaran (PKP)', AccountType::LIABILITY, NormalBalance::CREDIT);
            $lines[] = ['account' => $ppnOutAcct, 'debit' => Money::ZERO, 'credit' => $tax, 'memo' => "PPN Keluaran 11% {$invoiceNumber}"];
        }

        if (! empty($hppDebits)) {
            $hppSum = Money::ZERO;
            foreach ($hppDebits as $row) {
                $amt = Money::normalize($row['amount']);
                if (Money::isPositive($amt)) {
                    $lines[] = ['account' => $row['account'], 'debit' => $amt, 'credit' => Money::ZERO, 'memo' => $row['memo']];
                    $hppSum = Money::add($hppSum, $amt);
                }
            }
            if (Money::isPositive($hppSum)) {
                $lines[] = ['account' => $this->getAccountByCode('1-301'), 'debit' => Money::ZERO, 'credit' => $hppSum, 'memo' => "Pengurangan persediaan {$invoiceNumber}"];
            }
        } else {
            $hpp = Money::normalize($totalHpp);
            if (Money::isPositive($hpp)) {
                $lines[] = ['account' => $this->getAccountByCode('5-101'), 'debit' => $hpp, 'credit' => Money::ZERO, 'memo' => "HPP {$invoiceNumber}"];
                $lines[] = ['account' => $this->getAccountByCode('1-301'), 'debit' => Money::ZERO, 'credit' => $hpp, 'memo' => "Pengurangan persediaan {$invoiceNumber}"];
            }
        }

        return $this->createBalancedJournal(
            entryDate: $entryDate ?? now()->toDateString(),
            description: "Pelunasan Faktur Jual {$invoiceNumber}",
            referenceType: JournalReferenceType::FAKTUR_JUAL,
            referenceId: $invoiceId,
            lines: $lines,
            createdBy: $actor,
        );
    }

    public function postCancelDpSettlement(
        string $dpId,
        string $dpNumber,
        string|int|float $dpAmount,
        string|int|float $refundAmount,
        string|int|float $checkFeeAmount,
        ChartOfAccount $refundAccount,
        User $actor,
        string|CarbonInterface|null $entryDate = null,
    ): JournalEntry {
        $lines = [
            ['account' => $this->getAccountByCode('2-201'), 'debit' => Money::normalize($dpAmount), 'credit' => Money::ZERO, 'memo' => "Penyelesaian batal DP {$dpNumber}"],
        ];

        $refund = Money::normalize($refundAmount);
        if (Money::isPositive($refund)) {
            $lines[] = ['account' => $refundAccount, 'debit' => Money::ZERO, 'credit' => $refund, 'memo' => "Refund DP {$dpNumber}"];
        }

        $checkFee = Money::normalize($checkFeeAmount);
        if (Money::isPositive($checkFee)) {
            $lines[] = ['account' => $this->getAccountByCode('4-103'), 'debit' => Money::ZERO, 'credit' => $checkFee, 'memo' => "Biaya cek dari DP {$dpNumber}"];
        }

        return $this->createBalancedJournal(
            entryDate: $entryDate ?? now()->toDateString(),
            description: "Batal Servis & Penyelesaian DP {$dpNumber}",
            referenceType: JournalReferenceType::BATAL_SERVIS_DP,
            referenceId: $dpId,
            lines: $lines,
            createdBy: $actor,
        );
    }

    public function postReversalEntry(
        string $originalEntryId,
        User $actor,
        string $reason,
        ?string $referenceId = null,
    ): JournalEntry {
        $original = JournalEntry::query()->with('lines')->find($originalEntryId);
        if (! $original) {
            throw new NotFoundDomainException('Jurnal asal tidak ditemukan untuk pembalikan.');
        }

        $acctMap = $this->listCoa()->keyBy('id');
        $reversedLines = [];

        foreach ($original->lines as $line) {
            $acct = $acctMap->get($line->account_id);
            if (! $acct) {
                continue;
            }
            $reversedLines[] = [
                'account' => $acct,
                'debit' => $line->credit,
                'credit' => $line->debit,
                'memo' => 'REVERSAL: '.($line->memo ?: $original->journal_number),
            ];
        }

        return $this->createBalancedJournal(
            entryDate: now()->toDateString(),
            description: "Void/Reversal {$original->journal_number}: {$reason}",
            referenceType: JournalReferenceType::VOID_REVERSAL,
            referenceId: $referenceId ?? $original->reference_id,
            lines: $reversedLines,
            createdBy: $actor,
            isReversal: true,
            reversedEntryId: $original->id,
        );
    }

    public function postStockOpnameAdjustment(
        string $opnameId,
        string $opnameNumber,
        string|int|float $netAdjustmentValue,
        User $actor,
    ): ?JournalEntry {
        $net = Money::normalize($netAdjustmentValue);
        if (Money::isZero($net)) {
            return null;
        }

        $invAcct = $this->getAccountByCode('1-301');
        $cogsAcct = $this->getAccountByCode('5-101');
        $absVal = Money::abs($net);

        $lines = Money::isPositive($net)
            ? [
                ['account' => $invAcct, 'debit' => $absVal, 'credit' => Money::ZERO, 'memo' => "Selisih lebih opname {$opnameNumber}"],
                ['account' => $cogsAcct, 'debit' => Money::ZERO, 'credit' => $absVal, 'memo' => "Koreksi HPP opname {$opnameNumber}"],
            ]
            : [
                ['account' => $cogsAcct, 'debit' => $absVal, 'credit' => Money::ZERO, 'memo' => "Selisih kurang opname {$opnameNumber}"],
                ['account' => $invAcct, 'debit' => Money::ZERO, 'credit' => $absVal, 'memo' => "Penurunan persediaan opname {$opnameNumber}"],
            ];

        return $this->createBalancedJournal(
            entryDate: now()->toDateString(),
            description: "Penyesuaian Stok Opname {$opnameNumber}",
            referenceType: JournalReferenceType::STOCK_OPNAME,
            referenceId: $opnameId,
            lines: $lines,
            createdBy: $actor,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function computeAccountBalances(
        ?string $startDate = null,
        ?string $endDate = null,
        bool $includeOpening = false,
    ): array {
        $accounts = $this->listCoa();
        $query = JournalLine::query()
            ->selectRaw('journal_lines.account_id, COALESCE(SUM(journal_lines.debit), 0) as sum_d, COALESCE(SUM(journal_lines.credit), 0) as sum_c')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.is_posted', true);

        if ($startDate !== null) {
            $query->whereDate('journal_entries.entry_date', '>=', $startDate);
        }
        if ($endDate !== null) {
            $query->whereDate('journal_entries.entry_date', '<=', $endDate);
        }

        $totalsMap = [];
        foreach ($query->groupBy('journal_lines.account_id')->get() as $row) {
            $totalsMap[$row->account_id] = [Money::normalize($row->sum_d), Money::normalize($row->sum_c)];
        }

        $rows = [];
        foreach ($accounts as $acct) {
            [$d, $c] = $totalsMap[$acct->id] ?? [Money::ZERO, Money::ZERO];
            $opening = $includeOpening ? Money::normalize($acct->opening_balance) : Money::ZERO;
            $balance = $acct->normal_balance === NormalBalance::DEBIT
                ? Money::sub(Money::add($opening, $d), $c)
                : Money::sub(Money::add($opening, $c), $d);

            $rows[] = [
                'account_code' => $acct->code,
                'account_name' => $acct->name,
                'account_type' => $acct->account_type->value,
                'normal_balance' => $acct->normal_balance->value,
                'total_debit' => $d,
                'total_credit' => $c,
                'balance' => $balance,
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getGrossMarginReport(?string $startDate = null, ?string $endDate = null): array
    {
        $rows = $this->computeAccountBalances($startDate, $endDate);
        $byCode = [];
        $totalCogs = Money::ZERO;

        foreach ($rows as $r) {
            $byCode[$r['account_code']] = $r['balance'];
            if ($r['account_type'] === AccountType::COGS->value) {
                $totalCogs = Money::add($totalCogs, $r['balance']);
            }
        }

        $serviceRev = $byCode['4-101'] ?? Money::ZERO;
        $partsRev = $byCode['4-102'] ?? Money::ZERO;
        $checkRev = $byCode['4-103'] ?? Money::ZERO;
        $salesReturn = $byCode['4-104'] ?? Money::ZERO;
        $totalRev = Money::sub(Money::add(Money::add($serviceRev, $partsRev), $checkRev), $salesReturn);

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'service_revenue' => $serviceRev,
            'sparepart_revenue' => $partsRev,
            'check_fee_revenue' => $checkRev,
            'sales_return' => $salesReturn,
            'total_revenue' => $totalRev,
            'total_cogs' => $totalCogs,
            'gross_profit' => Money::sub($totalRev, $totalCogs),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getIncomeStatement(?string $startDate = null, ?string $endDate = null): array
    {
        $rows = $this->computeAccountBalances($startDate, $endDate);
        $breakdown = [];
        $totalRev = Money::ZERO;
        $totalCogs = Money::ZERO;
        $totalExp = Money::ZERO;

        foreach ($rows as $r) {
            if (in_array($r['account_type'], [AccountType::REVENUE->value, AccountType::COGS->value, AccountType::EXPENSE->value], true)) {
                $breakdown[] = $r;
                if ($r['account_type'] === AccountType::REVENUE->value) {
                    $totalRev = ($r['normal_balance'] === NormalBalance::DEBIT->value)
                        ? Money::sub($totalRev, $r['balance'])
                        : Money::add($totalRev, $r['balance']);
                } elseif ($r['account_type'] === AccountType::COGS->value) {
                    $totalCogs = ($r['normal_balance'] === NormalBalance::CREDIT->value)
                        ? Money::sub($totalCogs, $r['balance'])
                        : Money::add($totalCogs, $r['balance']);
                } else {
                    $totalExp = ($r['normal_balance'] === NormalBalance::CREDIT->value)
                        ? Money::sub($totalExp, $r['balance'])
                        : Money::add($totalExp, $r['balance']);
                }
            }
        }

        $gross = Money::sub($totalRev, $totalCogs);

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_revenue' => $totalRev,
            'total_cogs' => $totalCogs,
            'gross_profit' => $gross,
            'total_operating_expense' => $totalExp,
            'net_profit' => Money::sub($gross, $totalExp),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getCashFlowReport(?string $startDate = null, ?string $endDate = null): array
    {
        $cashCodes = $this->listCashBankAccounts()->pluck('code')->all();
        $rows = array_values(array_filter(
            $this->computeAccountBalances($startDate, $endDate),
            fn (array $r) => in_array($r['account_code'], $cashCodes, true)
        ));

        $cashIn = Money::ZERO;
        $cashOut = Money::ZERO;
        foreach ($rows as $r) {
            $cashIn = Money::add($cashIn, $r['total_debit']);
            $cashOut = Money::add($cashOut, $r['total_credit']);
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'net_cash_flow' => Money::sub($cashIn, $cashOut),
            'accounts' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getBalanceSheet(?string $asOfDate = null): array
    {
        $cutoff = $asOfDate ?? now()->toDateString();
        $rows = $this->computeAccountBalances(endDate: $cutoff, includeOpening: true);

        $totalAssets = Money::ZERO;
        $totalLiabilities = Money::ZERO;
        $totalEquity = Money::ZERO;
        $rev = Money::ZERO;
        $cogs = Money::ZERO;
        $exp = Money::ZERO;
        $bsRows = [];

        foreach ($rows as $r) {
            switch ($r['account_type']) {
                case AccountType::ASSET->value:
                    $totalAssets = ($r['normal_balance'] === NormalBalance::CREDIT->value)
                        ? Money::sub($totalAssets, $r['balance'])
                        : Money::add($totalAssets, $r['balance']);
                    $bsRows[] = $r;
                    break;
                case AccountType::LIABILITY->value:
                    $totalLiabilities = ($r['normal_balance'] === NormalBalance::DEBIT->value)
                        ? Money::sub($totalLiabilities, $r['balance'])
                        : Money::add($totalLiabilities, $r['balance']);
                    $bsRows[] = $r;
                    break;
                case AccountType::EQUITY->value:
                    $totalEquity = ($r['normal_balance'] === NormalBalance::DEBIT->value)
                        ? Money::sub($totalEquity, $r['balance'])
                        : Money::add($totalEquity, $r['balance']);
                    $bsRows[] = $r;
                    break;
                case AccountType::REVENUE->value:
                    $rev = ($r['normal_balance'] === NormalBalance::DEBIT->value)
                        ? Money::sub($rev, $r['balance'])
                        : Money::add($rev, $r['balance']);
                    break;
                case AccountType::COGS->value:
                    $cogs = ($r['normal_balance'] === NormalBalance::CREDIT->value)
                        ? Money::sub($cogs, $r['balance'])
                        : Money::add($cogs, $r['balance']);
                    break;
                case AccountType::EXPENSE->value:
                    $exp = ($r['normal_balance'] === NormalBalance::CREDIT->value)
                        ? Money::sub($exp, $r['balance'])
                        : Money::add($exp, $r['balance']);
                    break;
            }
        }

        $netProfit = Money::sub(Money::sub($rev, $cogs), $exp);
        $rightSide = Money::add(Money::add($totalLiabilities, $totalEquity), $netProfit);

        return [
            'as_of_date' => $cutoff,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'current_period_net_profit' => $netProfit,
            'is_balanced' => Money::compare($totalAssets, $rightSide) === 0,
            'rows' => $bsRows,
        ];
    }

    public function assertPeriodOpen(string $entryDate): void
    {
        $ym = substr($entryDate, 0, 7);
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return;
        }
        $isClosed = AccountingPeriod::query()
            ->where('period_ym', $ym)
            ->where('is_closed', true)
            ->exists();
        if ($isClosed) {
            throw new DomainException("Periode akuntansi {$ym} sudah ditutup buku (terkunci). Buka kembali periode terlebih dahulu untuk memposting transaksi.");
        }
    }

    public function closeAccountingPeriod(string $periodYm, User $actor, ?string $notes = null): AccountingPeriod
    {
        if (! in_array($actor->role, [UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER], true)) {
            throw new ForbiddenDomainException('Hanya Manager atau Owner yang boleh menutup buku bulanan.');
        }
        $ym = trim($periodYm);
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            throw new DomainException('Format periode wajib YYYY-MM (contoh: 2026-12).');
        }

        $period = AccountingPeriod::query()->updateOrCreate(
            ['period_ym' => $ym],
            [
                'is_closed' => true,
                'closed_by_id' => $actor->id,
                'closed_at' => now(),
                'notes' => $notes ? trim($notes) : null,
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]
        );

        $this->audit->log(
            actor: $actor,
            action: 'ACCOUNTING_PERIOD_CLOSED',
            entityType: 'accounting_periods',
            entityId: $period->id,
            reason: $notes,
            afterData: ['period_ym' => $ym, 'is_closed' => true],
        );

        return $period->fresh(['closedBy', 'reopenedBy']);
    }

    public function reopenAccountingPeriod(string $periodId, User $actor, string $reason): AccountingPeriod
    {
        if (! in_array($actor->role, [UserRole::MANAGER, UserRole::OWNER, UserRole::DEVELOPER], true)) {
            throw new ForbiddenDomainException('Hanya Manager atau Owner yang boleh membuka kembali periode tutup buku.');
        }
        if (trim($reason) === '') {
            throw new DomainException('Alasan membuka kembali periode wajib diisi.');
        }
        $period = AccountingPeriod::query()->find($periodId);
        if (! $period) {
            throw new NotFoundDomainException('Periode akuntansi tidak ditemukan.');
        }

        $period->update([
            'is_closed' => false,
            'reopened_by_id' => $actor->id,
            'reopened_at' => now(),
            'notes' => trim($reason),
            'sync_status' => SyncStatus::PENDING->value,
        ]);

        $this->audit->log(
            actor: $actor,
            action: 'ACCOUNTING_PERIOD_REOPENED',
            entityType: 'accounting_periods',
            entityId: $period->id,
            reason: $reason,
            afterData: ['period_ym' => $period->period_ym, 'is_closed' => false],
        );

        return $period->fresh(['closedBy', 'reopenedBy']);
    }

    public function generateDailyClosing(?CarbonInterface $date = null): DailyClosingLog
    {
        $target = ($date ? Carbon::instance($date) : now())->toDateString();
        $inc = $this->getIncomeStatement($target, $target);
        $cf = $this->getCashFlowReport($target, $target);

        $dpReceived = Money::normalize(
            DownPaymentNote::query()->whereDate('created_at', $target)->sum('amount')
        );
        $dpRefunded = Money::normalize(
            DownPaymentNote::query()->whereDate('settled_at', $target)->sum('refund_amount')
        );
        $closedCount = ServiceTicket::query()
            ->where('status', TicketStatus::LUNAS->value)
            ->whereDate('updated_at', $target)
            ->count();

        return DailyClosingLog::query()->updateOrCreate(
            ['closing_date' => $target],
            [
                'total_revenue' => $inc['total_revenue'],
                'total_cogs' => $inc['total_cogs'],
                'total_operating_expense' => $inc['total_operating_expense'],
                'net_profit' => $inc['net_profit'],
                'total_dp_received' => $dpReceived,
                'total_dp_refunded' => $dpRefunded,
                'tickets_closed_count' => $closedCount,
                'summary_payload' => [
                    'cash_in' => $cf['cash_in'],
                    'cash_out' => $cf['cash_out'],
                    'net_cash_flow' => $cf['net_cash_flow'],
                ],
                'node_origin' => config('synchtech.node_origin', 'PC'),
                'sync_status' => SyncStatus::PENDING->value,
            ]
        );
    }
}
