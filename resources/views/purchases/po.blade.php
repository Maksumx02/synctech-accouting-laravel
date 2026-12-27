@extends('layouts.app')

@section('title', 'Purchase Order & QR Barang')
@section('subtitle', 'Alur Request Part → Konfirmasi Pelanggan → ACC Admin/SPV (Auto-PO ORDERED & QR PART-...) → Terima Barang')

@section('content')
    <div class="space-y-6 text-xs">
        {{-- Request Part --}}
        <div class="no-print rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Antrean Request Sparepart</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">Tiket</th><th class="px-4 py-2.5">Nama Part Baku</th><th class="px-4 py-2.5">Pembebanan</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">ACC &amp; Buat PO</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($partRequests as $req)
                            <tr class="align-top">
                                <td class="px-4 py-2.5">
                                    <div class="flex items-center gap-2">
                                        @if ($req->ticket)
                                            <img src="{{ route('qr.svg', ['code' => $req->ticket->receipt_qr_code ?: $req->ticket->ticket_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                        @endif
                                        <span class="font-mono font-bold">{{ $req->ticket?->ticket_number }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="font-semibold">{{ $req->standardized_part_name }}</div>
                                    <div class="text-[10px] text-slate-500">Qty: {{ $req->quantity }}</div>
                                </td>
                                <td class="px-4 py-2.5">
                                    @if ($req->cost_bearer)
                                        <span class="rounded border px-1.5 py-0.5 text-[10px] font-bold {{ $req->cost_bearer->badgeClass() }}">{{ $req->cost_bearer->shortLabel() }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5"><span class="rounded bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-800">{{ $req->status->value }}</span></td>
                                <td class="px-4 py-2.5 text-right">
                                    <div class="flex flex-col items-end gap-1.5">
                                        @if ($req->status->value === 'REQUESTED')
                                            <form method="POST" action="{{ route('purchases.part-requests.confirm', $req->id) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="cursor-pointer rounded bg-brand-600 px-2.5 py-1 font-semibold text-white">Konfirmasi Pelanggan</button>
                                            </form>
                                        @endif
                                        @if (in_array($req->status->value, ['REQUESTED','CUSTOMER_CONFIRMED']) && \App\Services\RbacPolicy::canApprovePartRequest(auth()->user()->role))
                                            <form method="POST" action="{{ route('purchases.part-requests.approve', $req->id) }}" class="grid grid-cols-2 sm:grid-cols-6 gap-1.5 items-center text-left bg-slate-50 border border-slate-200 rounded-lg p-2">
                                                @csrf
                                                <select name="supplier_id" class="col-span-2 sm:col-span-2 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                    <option value="">-- Supplier --</option>
                                                    @foreach ($suppliers as $sup)
                                                        <option value="{{ $sup->id }}" @selected($req->supplier_id === $sup->id)>{{ $sup->name }}</option>
                                                    @endforeach
                                                </select>
                                                <select name="cost_bearer" class="col-span-2 sm:col-span-2 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                    @foreach (\App\Enums\PartCostBearer::cases() as $cb)
                                                        <option value="{{ $cb->value }}" @selected(($req->cost_bearer?->value ?? 'CUSTOMER') === $cb->value)>{{ $cb->shortLabel() }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" name="estimated_unit_cost" value="" placeholder="Est. HPP *" min="0" required class="col-span-1 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                <input type="number" name="estimated_sell_price" value="" placeholder="Harga Jual" min="0" class="col-span-1 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                <input type="date" name="expected_arrival_date" title="Estimasi Tiba (ETA)" class="col-span-1 sm:col-span-2 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                <input type="text" name="tracking_ref" placeholder="No. Resi / Link Order" class="col-span-1 sm:col-span-2 rounded border border-slate-300 bg-white px-1.5 py-1 text-[11px]">
                                                <button type="submit" class="col-span-1 sm:col-span-1 cursor-pointer rounded bg-emerald-600 hover:bg-emerald-700 px-2 py-1 font-semibold text-white text-[11px]">ACC &amp; PO</button>
                                                <button type="button" onclick="const r = prompt('Alasan tolak request part:'); if (r) { const f = this.closest('tr').querySelector('.reject-form'); f.reason.value = r; f.submit(); }" class="col-span-1 sm:col-span-1 cursor-pointer rounded bg-rose-600 hover:bg-rose-700 px-2 py-1 font-semibold text-white text-[11px]">Tolak</button>
                                            </form>
                                            <form method="POST" action="{{ route('purchases.part-requests.reject', $req->id) }}" class="reject-form hidden">
                                                @csrf
                                                <input type="hidden" name="reason" value="">
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada request sparepart.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Daftar Purchase Order --}}
        <div class="no-print rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Daftar Purchase Order (PO)</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">No. PO</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5">Pembebanan</th><th class="px-4 py-2.5">ETA / Resi</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($orders as $po)
                            <tr>
                                <td class="px-4 py-2">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ route('qr.svg', ['code' => $po->po_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                        <div>
                                            <div class="font-mono font-bold">{{ $po->po_number }}</div>
                                            @if ($po->partRequest?->ticket)
                                                <div class="text-[10px] text-slate-500">Tiket: {{ $po->partRequest->ticket->ticket_number }}</div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-2">{{ $po->supplier?->name ?? '-' }}</td>
                                <td class="px-4 py-2">
                                    @if ($po->cost_bearer)
                                        <span class="rounded border px-1.5 py-0.5 text-[10px] font-bold {{ $po->cost_bearer->badgeClass() }}">{{ $po->cost_bearer->shortLabel() }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-[11px] text-slate-600">
                                    <div>ETA: {{ $po->expected_arrival_date?->format('d M Y') ?? '-' }}</div>
                                    @if ($po->tracking_ref)
                                        <div class="font-mono text-[10px]">{{ $po->tracking_ref }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-2"><span class="rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-800">{{ $po->status->value }}</span></td>
                                <td class="px-4 py-2 text-right">
                                    @if ($po->status->value !== 'RECEIVED')
                                        <a href="{{ route('purchases.index', ['new' => 1, 'po_id' => $po->id]) }}" class="rounded bg-slate-900 px-2.5 py-1 font-semibold text-white">Terima Barang → Faktur Beli</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada Purchase Order.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Daftar QR Unit Barang --}}
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-slate-900">Label QR Unit Sparepart (PART-...)</h2>
                <button type="button" onclick="window.print()" class="no-print cursor-pointer rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700">Cetak Label QR</button>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3">
                @forelse ($unitQrs as $uq)
                    <div class="rounded border border-slate-200 p-2 text-center">
                        <img src="{{ route('qr.svg', ['code' => $uq->qr_code]) }}" alt="QR" class="mx-auto h-16 w-16">
                        <div class="font-mono text-[10px] font-bold mt-1">{{ $uq->qr_code }}</div>
                        <div class="text-[9px] text-slate-500 truncate">{{ $uq->item?->standardized_name }}</div>
                        <div class="text-[9px] font-semibold text-blue-700">{{ $uq->status->value }}</div>
                    </div>
                @empty
                    <p class="col-span-full text-slate-400">Belum ada QR unit barang yang diterbitkan.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
