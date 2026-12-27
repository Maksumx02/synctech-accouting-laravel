<?php

namespace App\Http\Controllers;

use App\Enums\DPStatus;
use App\Enums\ItemEntityType;
use App\Enums\PartUsageStatus;
use App\Enums\PaymentMethod;
use App\Enums\SalesInvoiceStatus;
use App\Enums\TicketStatus;
use App\Models\AppSetting;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Item;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\ServiceTicket;
use App\Services\DocumentCodeGenerator;
use App\Services\FormTemplateService;
use App\Services\QRCodeService;
use App\Services\RbacPolicy;
use App\Services\ServiceTicketManager;
use App\Services\TransactionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SalesController extends Controller
{
    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $q = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $query = SalesInvoice::query()
            ->with(['customer', 'ticket', 'items', 'paymentSplits'])
            ->latest();

        if ($q !== '') {
            $like = "%{$q}%";
            $query->where(function ($sub) use ($like) {
                $sub->where('invoice_number', 'like', $like)
                    ->orWhere('warranty_qr_code', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $like));
            });
        }
        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        $invoices = $query->paginate(20)->withQueryString();
        $customers = Customer::query()->where('is_active', true)->orderBy('full_name')->get();
        $catalogItems = Item::query()
            ->whereIn('entity_type', [ItemEntityType::BARANG_DAGANG->value, ItemEntityType::BARANG_SERVIS->value])
            ->where('is_active', true)
            ->orderBy('standardized_name')
            ->get();
        $cashAccounts = ChartOfAccount::query()->where('is_cash_or_bank', true)->where('is_active', true)->orderBy('code')->get();

        $checkoutTickets = ServiceTicket::query()
            ->with([
                'customer', 'brand', 'device', 'deviceType',
                'partUsages' => fn ($u) => $u->whereIn('usage_status', [PartUsageStatus::RESERVED->value, PartUsageStatus::INSTALLED->value])->with('item'),
                'downPaymentNotes' => fn ($d) => $d->where('status', DPStatus::ACTIVE->value),
            ])
            ->where('status', TicketStatus::SELESAI->value)
            ->latest()
            ->get();

        $ticketPresets = $checkoutTickets->mapWithKeys(function (ServiceTicket $t) {
            $deviceType = $t->deviceType?->name ?? 'Perangkat';
            $brand = $t->brand?->name ?? '';
            $unitName = trim("{$deviceType} {$brand} {$t->device_model}");
            $diag = trim((string) ($t->diagnosis_action ?: $t->diagnosis_damage));
            $suggested = "Perbaikan {$unitName}".($diag !== '' ? " — {$diag}" : '');

            return [
                $t->id => [
                    'ticket_number' => $t->ticket_number,
                    'customer_id' => $t->customer_id,
                    'label' => "{$t->ticket_number} — {$t->customer?->full_name} ({$t->device_model})",
                    'device_code' => $t->device?->device_code ?? $t->unit_qr_code ?? '',
                    'device_type' => $deviceType,
                    'brand' => $brand,
                    'device_model' => $t->device_model,
                    'serial_number' => $t->serial_number ?? '',
                    'accessories_included' => $t->accessories_included ?? '',
                    'is_qc_interrupted' => (bool) $t->is_qc_interrupted,
                    'qc_interruption_reason' => $t->qc_interruption_reason ?? '',
                    'suggested_service_desc' => $suggested,
                    'service_fee' => (float) $t->estimated_service_fee,
                    'dp_total' => (float) $t->downPaymentNotes->sum('amount'),
                    'parts_total' => (float) $t->partUsages->sum(fn ($u) => $u->quantity * $u->unit_sell_price),
                    'parts' => $t->partUsages->map(fn ($u) => [
                        'name' => $u->item?->standardized_name ?? '-',
                        'qty' => (int) $u->quantity,
                        'price' => (float) $u->unit_sell_price,
                    ])->values()->all(),
                ],
            ];
        });

        $previewInvoiceNo = $codes->salesInvoiceNumber();
        $openNew = $request->boolean('new');
        $preselectedTicket = (string) $request->query('ticket_id', '');

        return view('sales.index', compact(
            'invoices', 'q', 'statusFilter', 'customers', 'catalogItems', 'cashAccounts',
            'checkoutTickets', 'ticketPresets', 'previewInvoiceNo', 'openNew', 'preselectedTicket'
        ));
    }

    public function store(Request $request, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'invoice_number' => ['nullable', 'string', 'max:48'],
            'ticket_id' => ['nullable', 'uuid'],
            'customer_id' => ['nullable', 'uuid'],
            'service_fee' => ['nullable', 'numeric', 'min:0'],
            'service_description' => ['nullable', 'string', 'max:255'],
            'service_warranty_days' => ['nullable', 'integer', 'in:0,7,30,90'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'is_pkp' => ['nullable', 'boolean'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'due_date' => ['nullable', 'date'],
            'extra_items' => ['nullable', 'array'],
            'extra_items.*.item_type' => ['required', 'in:SERVICE_FEE,SPAREPART,CHECK_FEE'],
            'extra_items.*.item_id' => ['nullable', 'uuid'],
            'extra_items.*.description' => ['required', 'string', 'max:255'],
            'extra_items.*.quantity' => ['required', 'integer', 'min:1'],
            'extra_items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'extra_items.*.warranty_days' => ['nullable', 'integer', 'in:0,7,30,90'],
            'payment_splits' => ['required', 'array', 'min:1'],
            'payment_splits.*.payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS,RECEIVABLE_AR'],
            'payment_splits.*.account_id' => ['nullable', 'uuid'],
            'payment_splits.*.amount' => ['required', 'numeric', 'min:0'],
            'payment_splits.*.reference_number' => ['nullable', 'string', 'max:80'],
            'submit_action' => ['nullable', 'in:save,save_close,save_new'],
        ]);

        if (! empty($data['ticket_id'])) {
            $ticket = ServiceTicket::query()->findOrFail($data['ticket_id']);
            if ($ticket->status !== TicketStatus::SELESAI) {
                return back()->with('error', 'Tagihan hanya dapat diterbitkan setelah servis berstatus SELESAI.');
            }
        }

        $invoice = $tx->checkoutSalesInvoice([
            'invoice_number' => $data['invoice_number'] ?? null,
            'ticket_id' => $data['ticket_id'] ?? null,
            'customer_id' => $data['customer_id'] ?? null,
            'service_fee' => $data['service_fee'] ?? 0,
            'service_description' => $data['service_description'] ?? 'Jasa Servis',
            'service_warranty_days' => $data['service_warranty_days'] ?? 30,
            'discount_amount' => $data['discount_amount'] ?? 0,
            'is_pkp' => $request->boolean('is_pkp'),
            'payment_terms_days' => $data['payment_terms_days'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'extra_items' => $data['extra_items'] ?? [],
            'payment_splits' => array_values(array_filter(
                $data['payment_splits'],
                fn ($s) => (float) ($s['amount'] ?? 0) > 0 || count($data['payment_splits']) === 1
            )),
        ], $request->user());

        $msg = "Faktur Penjualan {$invoice->invoice_number} berhasil diterbitkan.";
        if (($data['submit_action'] ?? 'save') === 'save_new') {
            return redirect()->route('sales.index', ['new' => 1])->with('status', $msg);
        }

        return redirect()->route('sales.index')->with('status', $msg);
    }

    public function void(Request $request, SalesInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        abort_unless(RbacPolicy::canVoidDocument($request->user()->role), 403, 'Hanya SPV ke atas yang boleh melakukan Void Faktur.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $tx->voidSalesInvoice($invoice->id, $data['reason'], $request->user());

        return back()->with('status', "Faktur {$invoice->invoice_number} telah di-void dan jurnal pembalik diterbitkan.");
    }

    public function arPayment(Request $request, SalesInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS'],
            'account_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $tx->recordArPayment(
            salesInvoiceId: $invoice->id,
            amount: $data['amount'],
            method: PaymentMethod::from($data['payment_method']),
            actor: $request->user(),
            accountId: $data['account_id'] ?? null,
            notes: $data['notes'] ?? null,
        );

        return back()->with('status', "Pembayaran piutang faktur {$invoice->invoice_number} tercatat.");
    }

    public function returnsAndWarranty(): View
    {
        $invoices = SalesInvoice::query()
            ->with(['customer', 'items'])
            ->where('status', '!=', SalesInvoiceStatus::VOIDED->value)
            ->latest()
            ->limit(50)
            ->get();

        $rmaTickets = ServiceTicket::query()
            ->with(['customer', 'brand'])
            ->where('ticket_type', 'GARANSI_RMA')
            ->latest()
            ->get();

        $voidedInvoices = SalesInvoice::query()
            ->with(['customer'])
            ->where('status', SalesInvoiceStatus::VOIDED->value)
            ->latest('voided_at')
            ->get();

        $salesReturns = SalesReturn::query()
            ->with(['customer', 'salesInvoice', 'items'])
            ->latest()
            ->limit(50)
            ->get();

        $purchaseReturns = PurchaseReturn::query()
            ->with(['supplier', 'purchaseInvoice', 'items'])
            ->latest()
            ->limit(50)
            ->get();

        $cashAccounts = ChartOfAccount::query()
            ->where('is_cash_or_bank', true)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        return view('sales.returns', compact('invoices', 'rmaTickets', 'voidedInvoices', 'salesReturns', 'purchaseReturns', 'cashAccounts'));
    }

    public function storeReturn(Request $request, SalesInvoice $invoice, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'return_date' => ['nullable', 'date'],
            'refund_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS,REDUCE_AR'],
            'refund_account_id' => ['nullable', 'uuid'],
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_invoice_item_id' => ['required', 'uuid'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        $ret = $tx->createSalesReturn($invoice->id, $data, $request->user());

        return back()->with('status', "Retur Penjualan {$ret->return_number} berhasil diposting.");
    }

    public function storeRma(Request $request, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'parent_sales_invoice_id' => ['required', 'uuid'],
            'complaint' => ['required', 'string', 'max:500'],
            'physical_condition_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $rma = $tickets->createWarrantyRma(
            $data['parent_sales_invoice_id'],
            $data['complaint'],
            $request->user(),
            $data['physical_condition_notes'] ?? null,
        );

        return redirect()->route('servis.show', $rma->id)
            ->with('status', "Tiket Klaim Garansi (RMA) {$rma->ticket_number} berhasil dibuat.");
    }

    public function pdf(Request $request, SalesInvoice $invoice, QRCodeService $qr, FormTemplateService $forms): Response
    {
        $invoice->load(['customer', 'ticket.brand', 'ticket.device', 'ticket.deviceType', 'items.item', 'paymentSplits.account', 'creator']);
        $company = $forms->getCompanyProfile();
        $template = $forms->getActiveTemplate('sales_invoice', $request->query('template_id'));
        $logoBase64 = $forms->imageToBase64($company['logo_path'] ?? null);
        $qrisBase64 = $forms->imageToBase64($company['qris_image_path'] ?? null);
        $terbilang = $forms->terbilang($invoice->grand_total);

        $invoiceQr = $qr->generatePngBase64(route('public.track', $invoice->invoice_number), 4, 1);
        $customerQr = $invoice->customer?->customer_code
            ? $qr->generatePngBase64($invoice->customer->customer_code, 4, 1)
            : null;
        $unitCode = $invoice->ticket?->device?->device_code ?? $invoice->ticket?->unit_qr_code;
        $unitQr = $unitCode ? $qr->generatePngBase64($unitCode, 3, 1) : null;
        $warrantyQr = $qr->generatePngBase64($invoice->warranty_qr_code ?: $invoice->invoice_number, 5, 1);
        $itemQrs = [];
        foreach ($invoice->items as $line) {
            if ($line->item?->sku) {
                $itemQrs[$line->id] = $qr->generatePngBase64($line->item->sku, 3, 1);
            }
        }
        [$paper, $orientation] = $forms->domPdfPaper($template);

        $pdf = Pdf::loadView('pdf.sales-invoice', compact(
            'invoice', 'company', 'template', 'logoBase64', 'qrisBase64',
            'invoiceQr', 'customerQr', 'unitQr', 'warrantyQr', 'itemQrs', 'terbilang'
        ))->setPaper($paper, $orientation);

        return $pdf->stream("Faktur-{$invoice->invoice_number}.pdf");
    }
}
