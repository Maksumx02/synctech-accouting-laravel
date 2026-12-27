<?php

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Models\AppSetting;
use App\Models\CustomerDevice;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Services\ServiceTicketManager;
use Illuminate\View\View;

class PublicTrackingController extends Controller
{
    public function show(string $token, ServiceTicketManager $tickets): View
    {
        $code = trim($token);
        $tracking = null;
        $invoice = null;
        $device = null;

        // 1. Cek langsung sebagai Tiket (public_qr_token / ticket_number / receipt_qr_code)
        $ticket = ServiceTicket::query()
            ->where('public_qr_token', $code)
            ->orWhere('ticket_number', $code)
            ->orWhere('receipt_qr_code', $code)
            ->first();

        // 2. Cek sebagai Kode Stiker Barang (DEV-...)
        if (! $ticket) {
            $device = CustomerDevice::query()->where('device_code', $code)->first();
            if ($device) {
                $ticket = ServiceTicket::query()
                    ->where('device_id', $device->id)
                    ->latest()
                    ->first();
            }
        }

        // 3. Cek sebagai Faktur Jual / Kode Garansi
        if (! $ticket) {
            $invoice = SalesInvoice::query()
                ->with(['customer', 'items', 'ticket'])
                ->where(fn ($q) => $q->where('invoice_number', $code)->orWhere('warranty_qr_code', $code))
                ->first();

            if ($invoice?->ticket) {
                $ticket = $invoice->ticket;
            }
        }

        abort_if(! $ticket && ! $invoice, 404, 'Kode QR servis atau faktur tidak ditemukan.');

        if ($ticket) {
            $tracking = $tickets->getPublicTracking($ticket->public_qr_token);
            if (! $invoice) {
                $invoice = SalesInvoice::query()
                    ->with(['customer', 'items'])
                    ->where('ticket_id', $ticket->id)
                    ->where('status', '!=', SalesInvoiceStatus::VOIDED->value)
                    ->latest()
                    ->first();
            }
        }

        $company = AppSetting::getValue('company_profile', [
            'name' => 'Synctech Solution',
            'address' => 'Jl Arif Rahman Hakim No122B, Gresik',
            'cp1' => '089528053990',
            'cp2' => '089699810815',
        ]);

        return view('public.tracking', compact('tracking', 'invoice', 'device', 'company'));
    }
}
