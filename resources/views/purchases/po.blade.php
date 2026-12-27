@extends('layouts.app')

@section('title', 'Purchase Order & QR Barang')
@section('subtitle', 'Alur Request Part → Konfirmasi Pelanggan → ACC SPV (Auto-PO & QR PART-...) → Terima Barang')

@section('content')
    <div class="space-y-6 text-xs">
        {{-- Request Part --}}
        <div class="no-print rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Antrean Request Sparepart</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">Tiket</th><th class="px-4 py-2.5">Nama Part Baku</th><th class="px-4 py-2.5">Qty</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($partRequests as $req)
                            <tr>
                                <td class="px-4 py-2">
                                    <div class="flex items-center gap-2">
                                        @if ($req->ticket)
                                            <img src="{{ route('qr.svg', ['code' => $req->ticket->receipt_qr_code ?: $req->ticket->ticket_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                        @endif
                                        <span class="font-mono font-bold">{{ $req->ticket?->ticket_number }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-2 font-semibold">{{ $req->standardized_part_name }}</td>
                                <td class="px-4 py-2">{{ $req->quantity }}</td>
                                <td class="px-4 py-2"><span class="rounded bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-800">{{ $req->status->value }}</span></td>
                                <td class="px-4 py-2 text-right space-x-1 whitespace-nowrap">
                                    @if ($req->status->value === 'REQUESTED')
                                        <form method="POST" action="{{ route('purchases.part-requests.confirm', $req->id) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="cursor-pointer rounded bg-brand-600 px-2.5 py-1 font-semibold text-white">Konfirmasi Pelanggan</button>
                                        </form>
                                    @endif
                                    @if (in_array($req->status->value, ['REQUESTED','CUSTOMER_CONFIRMED']) && \App\Services\RbacPolicy::canApprovePartRequest(auth()->user()->role))
                                        <form method="POST" action="{{ route('purchases.part-requests.approve', $req->id) }}" class="inline">
                                            @csrf
                                            <input type="number" name="estimated_unit_cost" value="" placeholder="Est HPP" min="0" class="w-20 rounded border border-slate-300 px-1.5 py-0.5">
                                            <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white">ACC SPV (PO+QR)</button>
                                        </form>
                                        <form method="POST" action="{{ route('purchases.part-requests.reject', $req->id) }}" class="inline" onsubmit="const r = prompt('Alasan tolak request part:'); if (!r) return false; this.reason.value = r;">
                                            @csrf
                                            <input type="hidden" name="reason" value="">
                                            <button type="submit" class="cursor-pointer rounded bg-rose-600 px-2.5 py-1 font-semibold text-white">Tolak</button>
                                        </form>
                                    @endif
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
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">No. PO</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $po)
                        <tr>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <img src="{{ route('qr.svg', ['code' => $po->po_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <span class="font-mono font-bold">{{ $po->po_number }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-2">{{ $po->supplier?->name ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $po->status->value }}</td>
                            <td class="px-4 py-2 text-right">
                                @if ($po->status->value !== 'RECEIVED')
                                    <a href="{{ route('purchases.index', ['new' => 1, 'po_id' => $po->id]) }}" class="rounded bg-slate-900 px-2.5 py-1 font-semibold text-white">Terima Barang → Faktur Beli</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada Purchase Order.</td></tr>
                    @endforelse
                </tbody>
            </table>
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
