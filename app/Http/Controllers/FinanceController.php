<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccount;
use App\Services\AccountingLedgerService;
use App\Services\RbacPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function accounts(Request $request, AccountingLedgerService $ledger): View
    {
        $role = $request->user()->role;
        $canViewBankBalances = RbacPolicy::canViewBankBalances($role);
        $canTransfer = RbacPolicy::canTransferCashBank($role);

        $cashAccounts = $ledger->listCashBankAccounts();
        $balances = $canViewBankBalances ? $ledger->getCashBankBalances() : [];

        return view('finance.accounts', compact('balances', 'cashAccounts', 'canViewBankBalances', 'canTransfer'));
    }

    public function transfer(Request $request, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canTransferCashBank($request->user()->role), 403, 'Transfer antar kas/bank khusus Manager ke atas.');

        $data = $request->validate([
            'from_account_id' => ['required', 'uuid'],
            'to_account_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = $ledger->transferCashBank(
            fromAccountId: $data['from_account_id'],
            toAccountId: $data['to_account_id'],
            amount: $data['amount'],
            actor: $request->user(),
            notes: $data['notes'] ?? null,
        );

        return back()->with('status', "Transfer kas/bank berhasil ({$entry->journal_number}).");
    }

    public function payroll(Request $request, AccountingLedgerService $ledger): View
    {
        $user = $request->user();
        $payments = $ledger->listPayrollPayments($user);
        $cashAccounts = $ledger->listCashBankAccounts();
        $canRecordSalary = in_array($user->role->value, ['MANAGER', 'OWNER', 'DEVELOPER'], true);
        $employees = $canRecordSalary
            ? \App\Models\User::query()->where('is_active', true)->orderBy('full_name')->get()
            : collect();
        $techDeductions = $canRecordSalary
            ? \App\Models\TicketPartUsage::query()
                ->with(['ticket.technician', 'item', 'deductedPayrollRecord'])
                ->where('cost_bearer', \App\Enums\PartCostBearer::TECHNICIAN_DEDUCTION->value)
                ->latest('reserved_at')
                ->get()
            : collect();

        return view('finance.payroll', compact('payments', 'cashAccounts', 'canRecordSalary', 'techDeductions', 'employees'));
    }

    public function storePayroll(Request $request, AccountingLedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', 'in:GAJI,HONOR,UANG_MAKAN'],
            'user_id' => ['nullable', 'uuid'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'account_id' => ['required', 'uuid'],
            'period_ym' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'period_label' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
            'deduction_usage_ids' => ['nullable', 'array'],
            'deduction_usage_ids.*' => ['uuid'],
        ]);

        $res = $ledger->recordPayrollPayment(
            category: $data['category'],
            recipientName: $data['recipient_name'],
            amount: $data['amount'],
            actor: $request->user(),
            accountId: $data['account_id'],
            periodLabel: $data['period_label'] ?? null,
            notes: $data['notes'] ?? null,
            userId: $data['user_id'] ?? null,
            periodYm: $data['period_ym'] ?? null,
            deductionUsageIds: $data['deduction_usage_ids'] ?? [],
        );

        return back()->with('status', "Pembayaran {$res['category']} untuk {$res['recipient_name']} tercatat ({$res['payroll_number']} / {$res['journal_number']}).");
    }

    public function coa(AccountingLedgerService $ledger): View
    {
        $accounts = $ledger->listCoa();
        $balanceMap = collect($ledger->computeAccountBalances(includeOpening: true))
            ->keyBy('account_code');

        return view('coa-preview', compact('accounts', 'balanceMap'));
    }

    public function storeCoa(Request $request, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageCoaOrUsers($request->user()->role), 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:120'],
            'account_type' => ['required', 'in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE,COGS'],
            'normal_balance' => ['required', 'in:DEBIT,CREDIT'],
            'is_cash_or_bank' => ['nullable', 'boolean'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
        ]);
        $data['is_cash_or_bank'] = $request->boolean('is_cash_or_bank');

        $acct = $ledger->createCoa($data, $request->user());

        return back()->with('status', "Akun {$acct->code} ({$acct->name}) berhasil dibuat.");
    }

    public function updateOpening(Request $request, ChartOfAccount $account, AccountingLedgerService $ledger): RedirectResponse
    {
        abort_unless(RbacPolicy::canManageCoaOrUsers($request->user()->role), 403);

        $data = $request->validate([
            'opening_balance' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $ledger->updateOpeningBalance($account->id, $data['opening_balance'], $data['reason'], $request->user());

        return back()->with('status', "Saldo awal akun {$account->code} diperbarui.");
    }
}
