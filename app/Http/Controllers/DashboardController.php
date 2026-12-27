<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\ItemEntityType;
use App\Enums\PaymentMethod;
use App\Enums\SalesInvoiceStatus;
use App\Enums\TicketStatus;
use App\Models\AppSetting;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Models\Supplier;
use App\Services\AccountingLedgerService;
use App\Services\RbacPolicy;
use App\Services\ServiceReminderManager;
use App\Services\TransactionService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        ServiceReminderManager $reminders,
        TransactionService $tx,
        AccountingLedgerService $ledger,
    ): View|RedirectResponse {
        $user = $request->user();
        $role = $user->role;

        if ($role === \App\Enums\UserRole::TEKNISI) {
            return redirect()->route('technician.index');
        }
        $isOwner = RbacPolicy::canViewNetProfit($role);
        $isManagerUp = RbacPolicy::canViewGrossMargin($role);

        $reminderSummary = $reminders->getSummary($user);
        $dueRecurring = $tx->listDueRecurringExpenses();

        $activeTicketsCount = ServiceTicket::query()
            ->whereNotIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
            ->count();

        $readyToBillCount = ServiceTicket::query()
            ->where('status', TicketStatus::SELESAI->value)
            ->count();

        $unassignedTicketsCount = ServiceTicket::query()
            ->where('status', TicketStatus::MASUK->value)
            ->count();

        $payableQuery = PurchaseInvoice::query()
            ->where('status', DocumentStatus::POSTED->value)
            ->whereIn('payment_status', ['UNPAID', 'PARTIAL'])
            ->where('payable_amount', '>', 0);

        $payableCount = (clone $payableQuery)->count();
        $totalPayable = Money::normalize((clone $payableQuery)->sum('payable_amount'));

        $lowStockCount = Item::query()
            ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
            ->where('min_stock_alert', '>', 0)
            ->whereRaw('(stock_on_hand - stock_reserved) <= min_stock_alert')
            ->count();

        $bankBalances = $isManagerUp ? $ledger->getCashBankBalances() : [];
        $totalCashBank = Money::ZERO;
        foreach ($bankBalances as $b) {
            $totalCashBank = Money::add($totalCashBank, $b['current_balance']);
        }

        $income = $isOwner ? $ledger->getIncomeStatement() : null;
        $balanceSheet = $isOwner ? $ledger->getBalanceSheet() : null;

        $stats = [
            'active_tickets' => $activeTicketsCount,
            'ready_to_bill' => $readyToBillCount,
            'unassigned_tickets' => $unassignedTicketsCount,
            'payable_count' => $payableCount,
            'total_payable' => $totalPayable,
            'low_stock_count' => $lowStockCount,
            'total_cash_bank' => $totalCashBank,
            'sales_count' => SalesInvoice::query()->count(),
            'purchases_count' => PurchaseInvoice::query()->count(),
            'customers' => Customer::query()->where('is_active', true)->count(),
            'suppliers' => Supplier::query()->where('is_active', true)->count(),
            'items' => Item::query()->where('is_active', true)->count(),
            'coa_accounts' => ChartOfAccount::query()->where('is_active', true)->count(),
            'open_receivables' => Money::normalize(
                SalesInvoice::query()
                    ->whereIn('status', [SalesInvoiceStatus::UNPAID->value, SalesInvoiceStatus::PARTIAL->value])
                    ->sum('receivable_amount')
            ),
        ];

        $recentTickets = ServiceTicket::query()
            ->with(['customer', 'brand', 'device'])
            ->whereNotIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
            ->latest()
            ->limit(8)
            ->get();

        $company = AppSetting::getValue('company_profile', [
            'name' => 'SynchTech Solution',
            'address' => 'Jl Arif Rahman Hakim No122B, Gresik',
        ]);

        return view('dashboard', compact(
            'stats', 'company', 'reminderSummary', 'dueRecurring', 'recentTickets',
            'bankBalances', 'income', 'balanceSheet', 'isOwner', 'isManagerUp'
        ));
    }
}
