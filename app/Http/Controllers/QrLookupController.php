<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Item;
use App\Models\SalesInvoice;
use App\Models\ServiceTicket;
use App\Models\SparepartUnitQR;
use App\Services\QRCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class QrLookupController extends Controller
{
    public function svg(Request $request, QRCodeService $qr): Response
    {
        $code = trim((string) $request->query('code', ''));
        abort_if($code === '', 400, 'Parameter code wajib diisi.');

        $svg = $qr->generateSvg($code, 1);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['results' => []]);
        }

        // Jika hasil scan berupa URL portal publik (/track/{kode}), ambil kode akhirnya saja
        if (str_contains($q, '/track/')) {
            $parts = explode('/track/', $q);
            $q = trim(explode('?', end($parts))[0], "/ \t\n\r\0\x0B");
        }

        $like = "%{$q}%";
        $results = [];

        foreach (ServiceTicket::query()
            ->where('ticket_number', 'like', $like)
            ->orWhere('unit_qr_code', 'like', $like)
            ->orWhere('receipt_qr_code', 'like', $like)
            ->limit(5)->get() as $t) {
            $results[] = [
                'type' => 'Tanda Terima',
                'code' => $t->ticket_number,
                'title' => $t->device_model.' ('.$t->status->portalLabel().')',
                'url' => route('servis.show', $t->id),
            ];
        }

        foreach (CustomerDevice::query()
            ->with('customer')
            ->where('device_code', 'like', $like)
            ->orWhere('serial_number', 'like', $like)
            ->limit(5)->get() as $d) {
            $results[] = [
                'type' => 'Perangkat',
                'code' => $d->device_code,
                'title' => $d->device_model.' — '.($d->customer?->full_name ?? '-'),
                'url' => route('contacts.index', ['tab' => 'devices', 'q' => $d->device_code]),
            ];
        }

        foreach (SparepartUnitQR::query()
            ->with('item')
            ->where('qr_code', 'like', $like)
            ->limit(5)->get() as $p) {
            $results[] = [
                'type' => 'QR Sparepart',
                'code' => $p->qr_code,
                'title' => ($p->item?->standardized_name ?? '-')." [{$p->status->value}]",
                'url' => route('purchases.po'),
            ];
        }

        foreach (SalesInvoice::query()
            ->where('invoice_number', 'like', $like)
            ->orWhere('warranty_qr_code', 'like', $like)
            ->limit(5)->get() as $inv) {
            $results[] = [
                'type' => 'Faktur Jual / Garansi',
                'code' => $inv->invoice_number,
                'title' => 'Garansi: '.$inv->warranty_qr_code,
                'url' => route('sales.index', ['q' => $inv->invoice_number]),
            ];
        }

        foreach (Customer::query()
            ->where('customer_code', 'like', $like)
            ->orWhere('full_name', 'like', $like)
            ->limit(5)->get() as $c) {
            $results[] = [
                'type' => 'Pelanggan',
                'code' => $c->customer_code,
                'title' => $c->full_name.' ('.$c->phone.')',
                'url' => route('contacts.index', ['tab' => 'customers', 'q' => $c->customer_code]),
            ];
        }

        foreach (Item::query()
            ->where('sku', 'like', $like)
            ->orWhere('standardized_name', 'like', $like)
            ->limit(5)->get() as $item) {
            $results[] = [
                'type' => 'Barang / Jasa',
                'code' => $item->sku,
                'title' => $item->standardized_name,
                'url' => route('catalog.index', ['q' => $item->sku]),
            ];
        }

        return response()->json(['results' => $results]);
    }
}
