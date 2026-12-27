@extends('layouts.app')

@section('title', 'Retur Pembelian (Nota Debit)')
@section('subtitle', 'Pengembalian barang/sparepart ke pemasok (potong hutang AP atau refund) dan arsip faktur pembelian di-void')

@php
    $invoiceOptions = $invoices->map(fn ($inv) => [
        'id' => $inv->id,
        'label' => $inv->invoice_number . ' — ' . ($inv->supplier?->name ?? 'Tanpa Pemasok'),
        'has_payable' => (float) $inv->payable_amount > 0,
        'payable_amount' => (float) $inv->payable_amount,
        'items' => $inv->items->map(fn ($it) => [
            'id' => $it->id,
            'name' => $it->description,
            'qty' => (int) $it->quantity,
        ])->values()->all(),
    ])->values()->all();
@endphp

@section('content')
    <div x-data="{
        invoiceId: '',
        refundMethod: 'REDUCE_AP',
        accountId: '',
        reason: '',
        options: @js($invoiceOptions),
        items: [],
        onSelectInvoice() {
            const found = this.options.find(o => o.id === this.invoiceId);
            if (!found) {
                this.items = [];
                return;
            }
            this.refundMethod = found.has_payable ? 'REDUCE_AP' : 'CASH';
            this.items = found.items.map(i => ({ id: i.id, name: i.name, max: i.qty, qty: 0 }));
        },
        get selectedInfo() {
            return this.options.find(o => o.id === this.invoiceId) || null;
        },
        fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v || 0))); }
    }" class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-900">Buat Retur Pembelian Parsial (Nota Debit)</h2>
            <a href="{{ route('purchases.index') }}" class="text-brand-600 font-semibold hover:underline">Lihat Daftar Pembelian &rarr;</a>
        </div>
        <form method="POST" :action="invoiceId ? '{{ url('/pembelian') }}/' + invoiceId + '/return' : '#'"
              @submit="if (!invoiceId) { $event.preventDefault(); alert('Pilih faktur pembelian asal terlebih dahulu.'); }"
              class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <select x-model="invoiceId" @change="onSelectInvoice()" required class="rounded-lg border border-slate-300 px-3 py-2">
                    <option value="">-- Pilih Faktur Beli Asal --</option>
                    @foreach ($invoices as $inv)
                        <option value="{{ $inv->id }}">{{ $inv->invoice_number }} — {{ $inv->supplier?->name ?? 'Tanpa Pemasok' }}</option>
                    @endforeach
                </select>
                <select name="refund_method" x-model="refundMethod" required class="rounded-lg border border-slate-300 px-3 py-2">
                    <option value="REDUCE_AP">Potong Hutang Supplier (AP)</option>
                    <option value="CASH">Refund Tunai</option>
                    <option value="BANK_TRANSFER">Refund Transfer Bank</option>
                    <option value="QRIS">Refund QRIS</option>
                </select>
                <select name="refund_account_id" x-model="accountId" x-show="refundMethod !== 'REDUCE_AP'" style="display:none;" class="rounded-lg border border-slate-300 px-3 py-2">
                    <option value="">-- Akun Kas/Bank Penerima --</option>
                    @foreach ($cashAccounts as $acct)
                        <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                    @endforeach
                </select>
            </div>

            <div x-show="selectedInfo" style="display:none;" class="rounded-lg border border-purple-200 bg-purple-50/60 p-3 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-purple-900">
                    <span>Pilih Qty Barang yang Diretur ke Pemasok:</span>
                    <span x-show="selectedInfo?.has_payable" x-text="'Sisa Utang Faktur: ' + fmt(selectedInfo?.payable_amount || 0)"></span>
                </div>
                <template x-for="(it, idx) in items" :key="it.id">
                    <div class="flex items-center justify-between gap-3 rounded bg-white border border-purple-100 px-3 py-1.5">
                        <span class="flex-1 truncate" x-text="it.name + ' (maks ' + it.max + ')'"></span>
                        <input type="hidden" :name="`items[${idx}][purchase_invoice_item_id]`" :value="it.id">
                        <input type="number" :name="`items[${idx}][quantity]`" x-model.number="it.qty" min="0" :max="it.max" class="w-20 rounded border border-slate-300 px-2 py-1 text-right">
                    </div>
                </template>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <input type="text" name="reason" x-model="reason" required placeholder="Alasan retur (mis. 1 unit cacat pabrik / salah tipe)..." class="sm:col-span-2 rounded-lg border border-slate-300 px-3 py-2">
                <button type="submit" class="cursor-pointer rounded-lg bg-purple-600 px-4 py-2 font-semibold text-white hover:bg-purple-700">Simpan Retur Pembelian</button>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Daftar Retur Pembelian Parsial (Nota Debit)</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr>
                            <th class="px-4 py-2">No. Retur</th>
                            <th class="px-4 py-2">Faktur Asal</th>
                            <th class="px-4 py-2">Pemasok</th>
                            <th class="px-4 py-2">Penyelesaian</th>
                            <th class="px-4 py-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($purchaseReturns as $pr)
                            <tr>
                                <td class="px-4 py-2 font-mono font-semibold text-purple-700 whitespace-nowrap">{{ $pr->return_number }}</td>
                                <td class="px-4 py-2 font-mono whitespace-nowrap">{{ $pr->purchaseInvoice?->invoice_number ?? '-' }}</td>
                                <td class="px-4 py-2">{{ $pr->supplier?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-[10px] font-semibold">
                                    {{ match ($pr->refund_method) {
                                        'REDUCE_AP' => 'Potong Hutang',
                                        'CASH' => 'Refund Tunai',
                                        'BANK_TRANSFER' => 'Refund Transfer',
                                        'QRIS' => 'Refund QRIS',
                                        default => $pr->refund_method,
                                    } }}
                                </td>
                                <td class="px-4 py-2 text-right font-bold whitespace-nowrap">{{ \App\Support\Money::formatRp($pr->total_amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada retur pembelian parsial.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Arsip Faktur Pembelian Di-Void</div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2">No. Faktur</th><th class="px-4 py-2">Pemasok</th><th class="px-4 py-2">Alasan Void</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($voidedInvoices as $v)
                            <tr>
                                <td class="px-4 py-2 font-mono font-bold text-rose-700 whitespace-nowrap">{{ $v->invoice_number }}</td>
                                <td class="px-4 py-2">{{ $v->supplier?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $v->void_reason }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada faktur pembelian yang di-void.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
