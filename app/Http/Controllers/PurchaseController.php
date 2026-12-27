<?php

namespace App\Http\Controllers;

use App\Enums\ItemEntityType;
use App\Enums\PaymentMethod;
use App\Models\ChartOfAccount;
use App\Models\Item;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\SparepartUnitQR;
use App\Models\Supplier;
use App\Models\TicketPartRequest;
use App\Services\DocumentCodeGenerator;
use App\Services\RbacPolicy;
use App\Services\ServiceTicketManager;
use App\Services\TransactionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $q = trim((string) $request->query('q', ''));
        $typeFilter = trim((string) $request->query('type', ''));

        $query = PurchaseInvoice::query()
            ->with(['supplier', 'items.item', 'creditAccount', 'purchaseOrder', 'payments.account', 'returns.items'])
            ->latest();

        if ($q !== '') {
            $like = "%{$q}%";
            $query->where(function ($sub) use ($like) {
                $sub->where('invoice_number', 'like', $like)
                    ->orWhere('supplier_invoice_ref', 'like', $like)
                    ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like));
            });
        }
        if ($typeFilter !== '') {
            $query->where('invoice_type', $typeFilter);
        }

        $invoices = $query->paginate(20)->withQueryString();
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get();
        $cashAccounts = ChartOfAccount::query()->where('is_cash_or_bank', true)->where('is_active', true)->orderBy('code')->get();
        $expenseAccounts = ChartOfAccount::query()->where('account_type', 'EXPENSE')->where('is_active', true)->orderBy('code')->get();
        $tradeItems = Item::query()->where('entity_type', ItemEntityType::BARANG_DAGANG->value)->where('is_active', true)->orderBy('standardized_name')->get();
        $operationalItems = Item::query()->where('entity_type', ItemEntityType::BARANG_OPERASIONAL->value)->where('is_active', true)->orderBy('standardized_name')->get();
        $openOrders = PurchaseOrder::query()->with('items')->where('status', '!=', 'RECEIVED')->latest()->get();

        $previewInvoiceNo = $codes->purchaseInvoiceNumber();
        $openNew = $request->boolean('new');
        $preselectedPo = (string) $request->query('po_id', '');

        return view('purchases.index', compact(
            'invoices', 'q', 'typeFilter', 'suppliers', 'cashAccounts', 'expenseAccounts',
            'tradeItems', 'operationalItems', 'openOrders', 'previewInvoiceNo', 'openNew', 'preselectedPo'
        ));
    }

    public function store(Request $request, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:48'],
            'supplier_invoice_ref' => ['nullable', 'string', 'max:64'],
            'invoice_type' => ['required', 'in:SPAREPART_INVENTORY,OPERATIONAL_EXPENSE'],
            'supplier_id' => ['nullable', 'uuid'],
            'purchase_order_id' => ['nullable', 'uuid'],
            'invoice_date' => ['nullable', 'date'],
            'payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS,CREDIT_AP'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'due_date' => ['nullable', 'date'],
            'account_id' => ['nullable', 'uuid'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'is_pkp' => ['nullable', 'boolean'],
            'paid_now_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_now_method' => ['nullable', 'in:CASH,BANK_TRANSFER,QRIS'],
            'paid_now_account_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.expense_account_id' => ['nullable', 'uuid'],
            'submit_action' => ['nullable', 'in:save,save_close,save_new'],
        ]);

        $inv = $tx->createPurchaseInvoice($data, $request->user());
        $msg = "Faktur Pembelian {$inv->invoice_number} berhasil diposting.";

        if (($data['submit_action'] ?? 'save') === 'save_new') {
            return redirect()->route('purchases.index', ['new' => 1])->with('status', $msg);
        }

        return redirect()->route('purchases.index')->with('status', $msg);
    }

    public function void(Request $request, PurchaseInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        abort_unless(RbacPolicy::canVoidDocument($request->user()->role), 403, 'Hanya SPV ke atas yang boleh melakukan Void Faktur Beli.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $tx->voidPurchaseInvoice($invoice->id, $data['reason'], $request->user());

        return back()->with('status', "Faktur Beli {$invoice->invoice_number} berhasil di-void.");
    }

    public function apPayment(Request $request, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS'],
            'account_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $tx->recordApPayment(
            supplierId: $data['supplier_id'],
            amount: $data['amount'],
            method: PaymentMethod::from($data['payment_method']),
            actor: $request->user(),
            accountId: $data['account_id'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return back()->with('status', 'Pembayaran hutang supplier berhasil dicatat.');
    }

    public function payInvoice(Request $request, PurchaseInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS'],
            'account_id' => ['nullable', 'uuid'],
            'reference_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $tx->payPurchaseInvoice($invoice->id, $data, $request->user());
        $label = match ($updated->payment_status) {
            'PAID' => 'Lunas',
            'PARTIAL' => 'Sebagian',
            default => 'Belum Lunas',
        };

        return back()->with('status', "Pembayaran hutang {$updated->invoice_number} tercatat. Status: {$label}.");
    }

    public function storeReturn(Request $request, PurchaseInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'return_date' => ['nullable', 'date'],
            'refund_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS,REDUCE_AP'],
            'refund_account_id' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_invoice_item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        $ret = $tx->createPurchaseReturn($invoice->id, $data, $request->user());

        return back()->with('status', "Retur Pembelian {$ret->return_number} berhasil diposting.");
    }

    public function returns(): View
    {
        $invoices = PurchaseInvoice::query()
            ->with(['supplier', 'items'])
            ->where('status', 'POSTED')
            ->latest()
            ->limit(50)
            ->get();

        $purchaseReturns = PurchaseReturn::query()
            ->with(['supplier', 'purchaseInvoice', 'items'])
            ->latest()
            ->limit(50)
            ->get();

        $voidedInvoices = PurchaseInvoice::query()
            ->with(['supplier'])
            ->where('status', 'VOIDED')
            ->latest('voided_at')
            ->get();

        $cashAccounts = ChartOfAccount::query()
            ->where('is_cash_or_bank', true)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return view('purchases.returns', compact('invoices', 'purchaseReturns', 'voidedInvoices', 'cashAccounts'));
    }

    public function purchaseOrders(): View
    {
        $partRequests = TicketPartRequest::query()
            ->with(['ticket', 'requestedBy', 'approvedBy', 'purchaseOrder', 'supplier'])
            ->latest()
            ->get();

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'items', 'approvedBy', 'partRequest.ticket'])
            ->latest()
            ->get();

        $unitQrs = SparepartUnitQR::query()
            ->with(['item', 'purchaseOrder'])
            ->latest()
            ->limit(40)
            ->get();

        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get();

        return view('purchases.po', compact('partRequests', 'orders', 'unitQrs', 'suppliers'));
    }

    public function confirmPartRequest(Request $request, TicketPartRequest $partRequest, ServiceTicketManager $tickets): RedirectResponse
    {
        $tickets->confirmPartCustomer($partRequest->id, $request->user());

        return back()->with('status', 'Konfirmasi pelanggan untuk request part tercatat.');
    }

    public function approvePartRequest(Request $request, TicketPartRequest $partRequest, ServiceTicketManager $tickets): RedirectResponse
    {
        abort_unless(RbacPolicy::canApprovePartRequest($request->user()->role), 403, 'Akses ACC request part ditolak.');

        $data = $request->validate([
            'supplier_id' => ['nullable', 'uuid'],
            'estimated_unit_cost' => ['required', 'numeric', 'min:0'],
            'estimated_sell_price' => ['nullable', 'numeric', 'min:0'],
            'cost_bearer' => ['nullable', 'in:CUSTOMER,WARRANTY_SHOP,SHOP_INTERNAL,TECHNICIAN_DEDUCTION'],
            'expected_arrival_date' => ['nullable', 'date'],
            'tracking_ref' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $res = $tickets->approvePartRequestSpv($partRequest->id, $data, $request->user());

        return back()->with('status', "Order part di-ACC! PO {$res['po']->po_number} (ORDERED) & ".count($res['qr_codes']).' QR barang diterbitkan.');
    }

    public function rejectPartRequest(Request $request, TicketPartRequest $partRequest, ServiceTicketManager $tickets): RedirectResponse
    {
        abort_unless(RbacPolicy::canApprovePartRequest($request->user()->role), 403, 'Akses tolak request part ditolak.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $tickets->rejectPartRequest($partRequest->id, $data['reason'], $request->user());

        return back()->with('status', 'Request part ditolak.');
    }
}
