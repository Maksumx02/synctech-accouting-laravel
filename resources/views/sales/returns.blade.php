@extends('layouts.app')

@section('title', 'Retur Penjualan & Klaim Garansi (RMA)')
@section('subtitle', 'Buat tiket klaim garansi (jasa Rp 0 jika masa garansi masih aktif) dan riwayat faktur di-void')

@section('content')
    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
        <h2 class="text-sm font-bold text-slate-900 mb-3">Buat Klaim Garansi (RMA) Baru</h2>
        <form method="POST" action="{{ route('sales.rma.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @csrf
            <select name="parent_sales_invoice_id" required class="rounded-lg border border-slate-300 px-3 py-2">
                <option value="">-- Pilih Faktur Jual Asal --</option>
                @foreach ($invoices as $inv)
                    <option value="{{ $inv->id }}">{{ $inv->invoice_number }} — {{ $inv->customer?->full_name }}</option>
                @endforeach
            </select>
            <input type="text" name="complaint" required placeholder="Keluhan ulang / klaim garansi..." class="rounded-lg border border-slate-300 px-3 py-2">
            <button type="submit" class="cursor-pointer rounded-lg bg-purple-600 px-4 py-2 font-semibold text-white hover:bg-purple-700">Terbitkan Tiket RMA</button>
        </form>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Daftar Tiket Garansi (RMA)</div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2">No. Tiket</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2">Garansi</th><th class="px-4 py-2">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rmaTickets as $r)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold"><a href="{{ route('servis.show', $r->id) }}" class="text-blue-600 hover:underline">{{ $r->ticket_number }}</a></td>
                            <td class="px-4 py-2">{{ $r->customer?->full_name }}</td>
                            <td class="px-4 py-2">{{ $r->is_under_warranty ? 'Aktif (Jasa Rp 0)' : 'Berakhir' }}</td>
                            <td class="px-4 py-2">{{ $r->status->portalLabel() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada klaim garansi RMA.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Arsip Retur / Faktur Di-Void</div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2">No. Faktur</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2">Alasan Void</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($voidedInvoices as $v)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold text-rose-700">{{ $v->invoice_number }}</td>
                            <td class="px-4 py-2">{{ $v->customer?->full_name }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $v->void_reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada faktur yang di-void.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Retur Penjualan Parsial (Nota Kredit)</div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2">No. Retur</th><th class="px-4 py-2">Faktur Asal</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2 text-right">Total</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($salesReturns ?? [] as $sr)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold text-emerald-700">{{ $sr->return_number }}</td>
                            <td class="px-4 py-2 font-mono">{{ $sr->salesInvoice?->invoice_number ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $sr->customer?->full_name ?? '-' }}</td>
                            <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($sr->total_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada retur penjualan parsial.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Retur Pembelian Parsial (Nota Debit)</div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2">No. Retur</th><th class="px-4 py-2">Faktur Asal</th><th class="px-4 py-2">Pemasok</th><th class="px-4 py-2 text-right">Total</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($purchaseReturns ?? [] as $pr)
                        <tr>
                            <td class="px-4 py-2 font-mono font-semibold text-purple-700">{{ $pr->return_number }}</td>
                            <td class="px-4 py-2 font-mono">{{ $pr->purchaseInvoice?->invoice_number ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $pr->supplier?->name ?? '-' }}</td>
                            <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($pr->total_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada retur pembelian parsial.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
