<?php

namespace App\Http\Controllers;

use App\Enums\ItemEntityType;
use App\Enums\PaymentMethod;
use App\Enums\TicketStatus;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
use App\Models\MasterBrand;
use App\Models\MasterDeviceType;
use App\Models\ServiceTicket;
use App\Services\DocumentCodeGenerator;
use App\Services\FormTemplateService;
use App\Services\QRCodeService;
use App\Services\RbacPolicy;
use App\Services\ServiceTicketManager;
use App\Services\TransactionService;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ServiceTicketController extends Controller
{
    public function index(Request $request, DocumentCodeGenerator $codes): View
    {
        $q = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $query = ServiceTicket::query()
            ->with(['customer', 'brand', 'device', 'deviceType', 'technician', 'downPaymentNotes'])
            ->whereNotIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
            ->latest();

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $like = "%{$q}%";
                $sub->where('ticket_number', 'like', $like)
                    ->orWhere('device_model', 'like', $like)
                    ->orWhere('serial_number', 'like', $like)
                    ->orWhere('receipt_qr_code', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $like)->orWhere('phone', 'like', $like));
            });
        }

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        $tickets = $query->paginate(20)->withQueryString();
        $customers = Customer::query()->where('is_active', true)->orderBy('full_name')->get();
        $devices = CustomerDevice::query()->with(['customer', 'brand', 'deviceType'])->where('is_active', true)->orderBy('device_code')->get();
        $brands = MasterBrand::query()->where('is_active', true)->orderBy('name')->get();
        $deviceTypes = MasterDeviceType::query()->where('is_active', true)->orderBy('name')->get();
        $cashAccounts = ChartOfAccount::query()->where('is_cash_or_bank', true)->where('is_active', true)->orderBy('code')->get();
        $spareparts = Item::query()
            ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
            ->where('is_active', true)
            ->orderBy('standardized_name')
            ->get();

        $previewTicketNo = $codes->ticketNumber();
        $previewDeviceCode = $codes->deviceCode();
        $openNew = $request->boolean('new');

        return view('servis.index', compact(
            'tickets', 'q', 'statusFilter', 'customers', 'devices', 'brands', 'deviceTypes',
            'cashAccounts', 'spareparts', 'previewTicketNo', 'previewDeviceCode', 'openNew'
        ));
    }

    public function history(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $query = ServiceTicket::query()
            ->with(['customer', 'brand', 'device', 'technician'])
            ->whereIn('status', [TicketStatus::LUNAS->value, TicketStatus::BATAL->value])
            ->latest('updated_at');

        if ($q !== '') {
            $like = "%{$q}%";
            $query->where(function ($sub) use ($like) {
                $sub->where('ticket_number', 'like', $like)
                    ->orWhere('device_model', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $like));
            });
        }

        $tickets = $query->paginate(25)->withQueryString();

        return view('servis.history', compact('tickets', 'q'));
    }

    public function store(Request $request, ServiceTicketManager $tickets, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'ticket_number' => ['nullable', 'string', 'max:48'],
            'device_code' => ['nullable', 'string', 'max:48'],
            'customer_id' => ['required', 'uuid'],
            'device_id' => ['nullable', 'uuid'],
            'device_type_id' => ['nullable', 'uuid'],
            'brand_id' => ['required_without:device_id', 'nullable', 'uuid'],
            'device_model' => ['required_without:device_id', 'nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'asset_label' => ['nullable', 'string', 'max:120'],
            'accessories_checklist' => ['nullable', 'array'],
            'accessories_manual' => ['nullable', 'string', 'max:255'],
            'initial_complaint' => ['required', 'string'],
            'physical_condition_notes' => ['nullable', 'string'],
            'unit_left_at_shop' => ['required', 'boolean'],
            'direct_part_order' => ['nullable', 'boolean'],
            'indent_part_item_id' => ['nullable', 'uuid'],
            'indent_part_name' => ['nullable', 'string', 'max:160'],
            'indent_part_qty' => ['nullable', 'integer', 'min:1'],
            'cost_bearer' => ['nullable', 'in:CUSTOMER,WARRANTY_SHOP,SHOP_INTERNAL,TECHNICIAN_DEDUCTION'],
            'duration_value' => ['nullable', 'integer', 'min:1'],
            'duration_unit' => ['nullable', 'in:Jam,Hari,Minggu,Bulan'],
            'estimated_service_fee' => ['nullable', 'numeric', 'min:0'],
            'estimated_part_cost' => ['nullable', 'numeric', 'min:0'],
            'initial_dp_amount' => ['nullable', 'numeric', 'min:0'],
            'initial_dp_method' => ['nullable', 'string'],
            'initial_dp_account_id' => ['nullable', 'uuid'],
            'submit_action' => ['nullable', 'in:save,save_close,save_new'],
        ]);

        $accessories = collect($data['accessories_checklist'] ?? [])
            ->filter(fn ($v) => trim((string) $v) !== '')
            ->values();
        if (! empty($data['accessories_manual'])) {
            $accessories->push(trim($data['accessories_manual']));
        }

        $estDuration = null;
        if (! empty($data['duration_value']) && ! empty($data['duration_unit'])) {
            $val = (int) $data['duration_value'];
            $unit = $data['duration_unit'];
            if ($unit === 'Hari' && $val % 7 === 0) {
                $estDuration = ($val / 7).' Minggu';
            } elseif ($unit === 'Minggu' && $val % 4 === 0) {
                $estDuration = ($val / 4).' Bulan';
            } else {
                $estDuration = "{$val} {$unit}";
            }
        }

        $selectedDevice = ! empty($data['device_id'])
            ? CustomerDevice::query()->findOrFail($data['device_id'])
            : null;

        $ticket = $tickets->createTicket([
            'ticket_number' => $data['ticket_number'] ?? null,
            'device_code' => $data['device_code'] ?? $selectedDevice?->device_code,
            'customer_id' => $data['customer_id'],
            'device_id' => $data['device_id'] ?? null,
            'device_type_id' => $data['device_type_id'] ?? $selectedDevice?->device_type_id,
            'brand_id' => $data['brand_id'] ?? $selectedDevice?->brand_id,
            'device_model' => $data['device_model'] ?? $selectedDevice?->device_model,
            'serial_number' => $data['serial_number'] ?? $selectedDevice?->serial_number,
            'asset_label' => $data['asset_label'] ?? $selectedDevice?->asset_label,
            'accessories_included' => $accessories->isNotEmpty() ? $accessories->implode(', ') : null,
            'initial_complaint' => $data['initial_complaint'],
            'physical_condition_notes' => $data['physical_condition_notes'] ?? null,
            'unit_left_at_shop' => (bool) $data['unit_left_at_shop'],
            'direct_part_order' => (bool) ($data['direct_part_order'] ?? false),
            'indent_part_item_id' => $data['indent_part_item_id'] ?? null,
            'indent_part_name' => $data['indent_part_name'] ?? null,
            'indent_part_qty' => $data['indent_part_qty'] ?? 1,
            'cost_bearer' => $data['cost_bearer'] ?? null,
            'estimated_duration' => $estDuration,
            'estimated_service_fee' => $data['estimated_service_fee'] ?? 0,
            'estimated_part_cost' => $data['estimated_part_cost'] ?? 0,
        ], $request->user());

        $dpAmount = Money::normalize($data['initial_dp_amount'] ?? 0);
        if (Money::isPositive($dpAmount)) {
            $method = PaymentMethod::tryFrom((string) ($data['initial_dp_method'] ?? 'CASH')) ?? PaymentMethod::CASH;
            $tx->createDownPayment([
                'ticket_id' => $ticket->id,
                'amount' => $dpAmount,
                'payment_method' => $method,
                'account_id' => $data['initial_dp_account_id'] ?? null,
            ], $request->user());
        }

        $action = $data['submit_action'] ?? 'save';
        $msg = "Tanda terima {$ticket->ticket_number} berhasil disimpan.";

        if ($action === 'save_new') {
            return redirect()->route('servis.index', ['new' => 1])->with('status', $msg);
        }
        if ($action === 'save_close') {
            return redirect()->route('servis.index')->with('status', $msg);
        }

        return redirect()->route('servis.show', $ticket->id)->with('status', $msg);
    }

    public function show(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets, QRCodeService $qr): View
    {
        $ticket->load([
            'customer', 'brand', 'device', 'deviceType', 'receivedBy', 'technician',
            'partRequests.purchaseOrder', 'partUsages.item', 'downPaymentNotes', 'salesInvoices',
        ]);

        $history = $tickets->listStatusHistory($ticket->id);
        $whatsapp = $tickets->buildWhatsAppLink($ticket->id);
        $publicUrl = $qr->buildPublicTrackingUrl($ticket->public_qr_token);
        $cashAccounts = ChartOfAccount::query()->where('is_cash_or_bank', true)->where('is_active', true)->orderBy('code')->get();
        $spareparts = Item::query()
            ->where('entity_type', ItemEntityType::BARANG_DAGANG->value)
            ->where('is_active', true)
            ->orderBy('standardized_name')
            ->get();

        $deviceHistory = $ticket->device_id
            ? ServiceTicket::query()
                ->where('device_id', $ticket->device_id)
                ->where('id', '!=', $ticket->id)
                ->latest()
                ->get()
            : collect();

        $canViewAuditLog = RbacPolicy::canViewAuditLog($request->user()->role);
        if ($canViewAuditLog) {
            $relatedIds = collect([$ticket->id])
                ->merge($ticket->downPaymentNotes->pluck('id'))
                ->merge($ticket->partRequests->pluck('id'))
                ->merge($ticket->salesInvoices->pluck('id'))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $auditLogs = AuditLog::query()
                ->with('actor')
                ->whereIn('entity_id', $relatedIds)
                ->latest('created_at')
                ->limit(60)
                ->get();
        } else {
            $auditLogs = collect();
        }

        return view('servis.show', compact(
            'ticket', 'history', 'whatsapp', 'publicUrl', 'cashAccounts', 'spareparts', 'deviceHistory', 'canViewAuditLog', 'auditLogs'
        ));
    }

    public function storePartOrder(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['nullable', 'uuid'],
            'part_name' => ['nullable', 'string', 'max:160'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'estimated_sell_price' => ['nullable', 'numeric', 'min:0'],
            'cost_bearer' => ['nullable', 'in:CUSTOMER,WARRANTY_SHOP,SHOP_INTERNAL,TECHNICIAN_DEDUCTION'],
        ]);

        $req = $tickets->createDirectPartOrder($ticket->id, $data, $request->user());

        return back()->with('status', "Order part '{$req->standardized_part_name}' (Qty {$req->quantity}) berhasil diajukan ke antrean Pembelian / PO.");
    }

    public function markUnitArrived(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $tickets->markUnitArrived($ticket->id, $request->user());

        return back()->with('status', 'Unit ditandai telah tiba di toko dan masuk antrean teknisi.');
    }

    public function storeDp(Request $request, ServiceTicket $ticket, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS'],
            'account_id' => ['nullable', 'uuid'],
        ]);

        $dp = $tx->createDownPayment([
            'ticket_id' => $ticket->id,
            'amount' => $data['amount'],
            'payment_method' => $data['payment_method'],
            'account_id' => $data['account_id'] ?? null,
        ], $request->user());

        return back()->with('status', "Nota DP {$dp->dp_number} sebesar ".Money::formatRp($dp->amount).' berhasil dicatat.');
    }

    public function cancel(Request $request, ServiceTicket $ticket, ServiceTicketManager $tickets): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $res = $tickets->cancelTicket($ticket->id, $data['reason'], $request->user());
        $msg = "Tanda terima dibatalkan. {$res['unreserved_part_count']} part dikembalikan ke stok.";
        if (Money::isPositive($res['active_dp_total'])) {
            $msg .= ' Terdapat saldo DP aktif '.Money::formatRp($res['active_dp_total']).' — silakan selesaikan Refund/Biaya Cek.';
        }

        return back()->with('status', $msg);
    }

    public function settleDp(Request $request, ServiceTicket $ticket, string $dp, TransactionService $tx): RedirectResponse
    {
        $data = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0'],
            'check_fee_amount' => ['required', 'numeric', 'min:0'],
            'refund_method' => ['required', 'in:CASH,BANK_TRANSFER,QRIS'],
            'account_id' => ['nullable', 'uuid'],
            'settlement_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $settled = $tx->settleCancelledDp($dp, $data, $request->user());

        return back()->with('status', "Penyelesaian DP {$settled->dp_number} berhasil ({$settled->status->value}).");
    }

    public function pdf(Request $request, ServiceTicket $ticket, QRCodeService $qr, FormTemplateService $forms): Response
    {
        $ticket->load(['customer', 'brand', 'device', 'deviceType', 'receivedBy', 'downPaymentNotes', 'partRequests']);
        $company = $forms->getCompanyProfile();
        $template = $forms->getActiveTemplate('service_receipt', $request->query('template_id'));
        $logoBase64 = $forms->imageToBase64($company['logo_path'] ?? null);
        $qrisBase64 = $forms->imageToBase64($company['qris_image_path'] ?? null);

        $publicUrl = $qr->buildPublicTrackingUrl($ticket->public_qr_token);
        $trackingQr = $qr->generatePngBase64($publicUrl, 5, 1);
        $receiptQr = $qr->generatePngBase64($publicUrl, 4, 1);
        $customerQr = $ticket->customer?->customer_code
            ? $qr->generatePngBase64($ticket->customer->customer_code, 4, 1)
            : null;
        $unitCode = $ticket->device?->device_code ?? $ticket->unit_qr_code;
        $unitQr = $unitCode ? $qr->generatePngBase64($unitCode, 4, 1) : null;
        [$paper, $orientation] = $forms->domPdfPaper($template);

        $pdf = Pdf::loadView('pdf.tanda-terima', compact(
            'ticket', 'company', 'template', 'logoBase64', 'qrisBase64',
            'publicUrl', 'trackingQr', 'receiptQr', 'customerQr', 'unitQr'
        ))->setPaper($paper, $orientation);

        return $pdf->stream("Tanda-Terima-{$ticket->ticket_number}.pdf");
    }

    public function sticker(ServiceTicket $ticket, QRCodeService $qr): View
    {
        $ticket->load(['customer', 'brand', 'device']);
        $deviceCode = $ticket->device?->device_code ?? $ticket->unit_qr_code;
        $qrSvg = $qr->generateSvg(route('public.track', $deviceCode), 1);
        $company = AppSetting::getValue('company_profile', ['name' => 'Synctech Solution']);

        return view('servis.sticker', compact('ticket', 'deviceCode', 'qrSvg', 'company'));
    }
}
