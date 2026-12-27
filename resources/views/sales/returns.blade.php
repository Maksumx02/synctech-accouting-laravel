@extends('layouts.app')

@section('title', 'Retur Penjualan & Klaim Garansi (RMA)')
@section('subtitle', 'Buat klaim garansi (jasa Rp 0 jika masa garansi aktif), retur penjualan parsial (Nota Kredit), dan arsip faktur di-void')

@php
    $salesInvoiceOptions = $invoices->map(fn ($inv) => [
        'id' => $inv->id,
        'label' => $inv->invoice_number . ' — ' . ($inv->customer?->full_name ?? '-'),
        'has_ar' => (float) $inv->receivable_amount > 0,
        'receivable_amount' => (float) $inv->receivable_amount,
        'items' => $inv->items->map(fn ($it) => [
            'id' => $it->id,
            'name' => $it->description,
            'qty' => (int) $it->quantity,
        ])->values()->all(),
    ])->values()->all();
@endphp

@section('content')
    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Klaim Garansi RMA --}}
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Buat Klaim Garansi (RMA) Baru</h2>
            <form method="POST" action="{{ route('sales.rma.store') }}" class="space-y-3">
                @csrf
                <select name="parent_sales_invoice_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    <option value="">-- Pilih Faktur Jual Asal --</option>
                    @foreach ($invoices as $inv)
                        <option value="{{ $inv->id }}">{{ $inv->invoice_number }} — {{ $inv->customer?->full_name }}</option>
                    @endforeach
                </select>
                <input type="text" name="complaint" required placeholder="Keluhan ulang / klaim garansi..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                <button type="submit" class="w-full cursor-pointer rounded-lg bg-purple-600 px-4 py-2 font-semibold text-white hover:bg-purple-700">Terbitkan Tiket RMA</button>
            </form>
        </div>

        {{-- Retur Penjualan Parsial (Nota Kredit) --}}
        <div x-data="{
            invoiceId: '',
            refundMethod: 'CASH',
            accountId: '',
            reason: '',
            options: @js($salesInvoiceOptions),
            items: [],
            onSelectInvoice() {
                const found = this.options.find(o => o.id === this.invoiceId);
                if (!found) {
                    this.items = [];
                    return;
                }
                this.refundMethod = found.has_ar ? 'REDUCE_AR' : 'CASH';
                this.items = found.items.map(i => ({ id: i.id, name: i.name, max: i.qty, qty: 0 }));
            },
            get selectedInfo() {
                return this.options.find(o => o.id === this.invoiceId) || null;
            },
            fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v || 0))); }
        }" class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Buat Retur Penjualan Parsial (Nota Kredit)</h2>
            <form method="POST" :action="invoiceId ? '{{ url('/penjualan') }}/' + invoiceId + '/return' : '#'"
                  @submit="if (!invoiceId) { $event.preventDefault(); alert('Pilih faktur penjualan asal terlebih dahulu.'); }"
                  class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <select x-model="invoiceId" @change="onSelectInvoice()" required class="rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Faktur Jual Asal --</option>
                        @foreach ($invoices as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->invoice_number }} — {{ $inv->customer?->full_name }}</option>
                        @endforeach
                    </select>
                    <select name="refund_method" x-model="refundMethod" required class="rounded-lg border border-slate-300 px-3 py-2">
                        <option value="CASH">Refund Tunai</option>
                        <option value="BANK_TRANSFER">Refund Transfer Bank</option>
                        <option value="QRIS">Refund QRIS</option>
                        <option value="REDUCE_AR">Potong Piutang (AR)</option>
                    </select>
                </div>
                <select name="refund_account_id" x-model="accountId" x-show="refundMethod !== 'REDUCE_AR'" style="display:none;" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    <option value="">-- Akun Kas/Bank Refund --</option>
                    @foreach ($cashAccounts as $acct)
                        <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                    @endforeach
                </select>
                <div x-show="selectedInfo" style="display:none;" class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-2.5 space-y-1.5">
                    <div class="flex justify-between text-[11px] font-semibold text-emerald-900">
                        <span>Pilih Qty Diretur:</span>
                        <span x-show="selectedInfo?.has_ar" x-text="'Sisa Piutang: ' + fmt(selectedInfo?.receivable_amount || 0)"></span>
                    </div>
                    <template x-for="(it, idx) in items" :key="it.id">
                        <div class="flex items-center justify-between gap-2 rounded bg-white border border-emerald-100 px-2.5 py-1">
                            <span class="flex-1 truncate" x-text="it.name + ' (maks ' + it.max + ')'"></span>
                            <input type="hidden" :name="`items[${idx}][sales_invoice_item_id]`" :value="it.id">
                            <input type="number" :name="`items[${idx}][quantity]`" x-model.number="it.qty" min="0" :max="it.max" class="w-16 rounded border border-slate-300 px-2 py-0.5 text-right">
                        </div>
                    </template>
                </div>
                <input type="text" name="reason" x-model="reason" required placeholder="Alasan retur penjualan..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                <button type="submit" class="w-full cursor-pointer rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Simpan Retur Penjualan</button>
            </form>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Daftar Tiket Garansi (RMA)</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2">No. Tiket</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2">Garansi</th><th class="px-4 py-2">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rmaTickets as $r)
                            <tr>
                                <td class="px-4 py-2 font-mono font-semibold whitespace-nowrap"><a href="{{ route('servis.show', $r->id) }}" class="text-blue-600 hover:underline">{{ $r->ticket_number }}</a></td>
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
        </div>

        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Retur Penjualan Parsial (Nota Kredit)</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2">No. Retur</th><th class="px-4 py-2">Faktur Asal</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2 text-right">Total</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($salesReturns ?? [] as $sr)
                            <tr>
                                <td class="px-4 py-2 font-mono font-semibold text-emerald-700 whitespace-nowrap">{{ $sr->return_number }}</td>
                                <td class="px-4 py-2 font-mono whitespace-nowrap">{{ $sr->salesInvoice?->invoice_number ?? '-' }}</td>
                                <td class="px-4 py-2">{{ $sr->customer?->full_name ?? '-' }}</td>
                                <td class="px-4 py-2 text-right font-bold whitespace-nowrap">{{ \App\Support\Money::formatRp($sr->total_amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada retur penjualan parsial.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-6 rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
        <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Arsip Faktur Penjualan Di-Void</div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2">No. Faktur</th><th class="px-4 py-2">Pelanggan</th><th class="px-4 py-2">Alasan Void</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($voidedInvoices as $v)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold text-rose-700 whitespace-nowrap">{{ $v->invoice_number }}</td>
                            <td class="px-4 py-2">{{ $v->customer?->full_name }}</td>
                            <td class="px-4 py-2 text-slate-600">{{ $v->void_reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada faktur penjualan yang di-void.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
