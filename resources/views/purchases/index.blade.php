@extends('layouts.app')

@section('title', 'Daftar Pembelian (Purchase Invoice)')
@section('subtitle', 'Pembelian multi-item dengan alokasi ongkir proporsional otomatis ke HPP')

@section('content')
<div x-data="{
    showNew: {{ ($openNew || $preselectedPo !== '') ? 'true' : 'false' }},
    apModal: false,
    apSupplierId: '',
    apAmount: '',
    apMethod: '',
    apAccountId: '',
    apNotes: '',
    openApModal(supplierId, amount, invNo) {
        this.apSupplierId = supplierId || '';
        this.apAmount = amount > 0 ? Math.round(Number(amount)) : '';
        this.apMethod = '';
        this.apAccountId = '';
        this.apNotes = invNo ? 'Pembayaran faktur ' + invNo : '';
        this.apModal = true;
    },
    invoiceType: '',
    suppliers: @js($suppliers->map(fn($s) => ['id' => $s->id, 'supplier_code' => $s->supplier_code, 'name' => $s->name])->values()),
    supplierId: '',
    quickSupOpen: false,
    quickSupSaving: false,
    quickSupError: '',
    quickSup: { name: '', phone: '', address: '', bank_account: '' },
    get selectedSupplierCode() {
        const found = this.suppliers.find(s => s.id === this.supplierId);
        return found ? found.supplier_code : '';
    },
    async saveQuickSupplier() {
        this.quickSupError = '';
        if (!this.quickSup.name.trim()) {
            this.quickSupError = 'Nama pemasok wajib diisi.';
            return;
        }
        this.quickSupSaving = true;
        try {
            const res = await fetch('{{ route('contacts.suppliers.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify({
                    name: this.quickSup.name.trim(),
                    phone: this.quickSup.phone.trim() || null,
                    address: this.quickSup.address.trim() || null,
                    bank_account: this.quickSup.bank_account.trim() || null,
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                this.quickSupError = firstErr || data.message || 'Gagal menyimpan pemasok.';
                return;
            }
            this.suppliers.push(data);
            this.$nextTick(() => { this.supplierId = data.id; });
            this.quickSup = { name: '', phone: '', address: '', bank_account: '' };
            this.quickSupOpen = false;
        } catch (e) {
            this.quickSupError = 'Terjadi kesalahan jaringan saat menyimpan pemasok.';
        } finally {
            this.quickSupSaving = false;
        }
    },
    shippingCost: '',
    rows: [{ item_id: '', quantity: '', unit_price: '', expense_account_id: '' }],
    addRow() { this.rows.push({ item_id: '', quantity: '', unit_price: '', expense_account_id: '' }); },
    get subtotal() { return this.rows.reduce((s, r) => s + (Number(r.quantity || 0) * Number(r.unit_price || 0)), 0); },
    get total() { return this.subtotal + Number(this.shippingCost || 0); },
    allocShipping(idx) {
        const ship = Number(this.shippingCost || 0);
        if (ship <= 0) return 0;
        const sub = Number(this.rows[idx].quantity || 0) * Number(this.rows[idx].unit_price || 0);
        if (this.subtotal <= 0) return 0;
        if (idx === this.rows.length - 1) {
            let prev = 0;
            for (let i = 0; i < idx; i++) {
                const s = Number(this.rows[i].quantity || 0) * Number(this.rows[i].unit_price || 0);
                prev += Math.round((ship * s / this.subtotal) * 100) / 100;
            }
            return Math.max(0, ship - prev);
        }
        return Math.round((ship * sub / this.subtotal) * 100) / 100;
    },
    effHpp(idx) {
        const r = this.rows[idx];
        const qty = Math.max(1, Number(r.quantity || 1));
        return ((qty * Number(r.unit_price || 0)) + this.allocShipping(idx)) / qty;
    },
    fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v || 0))); }
}">
    <x-list-toolbar
        new-label="Pembelian Baru"
        new-click="showNew = true"
        :show-design="true"
        :search-value="$q"
        search-placeholder="Cari no. faktur atau supplier..."
        :action-url="route('purchases.index')"
    >
        <button type="button" @click="openApModal('', 0, '')" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Bayar Utang</button>
        <a href="{{ route('purchases.po') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700">Purchase Order &amp; QR</a>
    </x-list-toolbar>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr>
                    <th class="px-4 py-3">No. Faktur Beli</th>
                    <th class="px-4 py-3">Supplier</th>
                    <th class="px-4 py-3">Tipe</th>
                    <th class="px-4 py-3 text-right">Subtotal / Ongkir</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($invoices as $inv)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $inv->invoice_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <div>
                                    <div class="font-mono font-bold">{{ $inv->invoice_number }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $inv->invoice_date?->format('d M Y') }} • {{ $inv->items->count() }} item</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-2.5">{{ $inv->supplier?->name ?? '-' }}</td>
                        <td class="px-4 py-2.5"><span class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-semibold">{{ $inv->invoice_type->value === 'SPAREPART_INVENTORY' ? 'Persediaan' : 'Beban Op.' }}</span></td>
                        <td class="px-4 py-2.5 text-right">{{ \App\Support\Money::formatRp($inv->subtotal) }} / {{ \App\Support\Money::formatRp($inv->shipping_cost) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold">{{ \App\Support\Money::formatRp($inv->total_amount) }}</td>
                        <td class="px-4 py-2.5">
                            @php
                                $poStatusLabel = $inv->status->value === 'VOIDED'
                                    ? 'Batal (Void)'
                                    : ($inv->payment_method?->value === 'CREDIT_AP' ? 'Tempo (Utang)' : 'Lunas');
                                $poBadgeClass = $inv->status->value === 'VOIDED'
                                    ? 'bg-rose-100 text-rose-800'
                                    : ($inv->payment_method?->value === 'CREDIT_AP' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800');
                            @endphp
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $poBadgeClass }}">{{ $poStatusLabel }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                            @if ($inv->status->value === 'POSTED' && $inv->payment_method?->value === 'CREDIT_AP' && $inv->supplier_id)
                                <button type="button"
                                        @click="openApModal(@js($inv->supplier_id), {{ (float) $inv->total_amount }}, @js($inv->invoice_number))"
                                        class="cursor-pointer rounded-md bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white">
                                    Bayar
                                </button>
                            @endif
                            @if ($inv->status->value === 'POSTED' && \App\Services\RbacPolicy::canVoidDocument(auth()->user()->role))
                                <form method="POST" action="{{ route('purchases.void', $inv->id) }}" class="inline" onsubmit="const r = prompt('Alasan Void Faktur Beli:'); if (!r) return false; this.reason.value = r;">
                                    @csrf
                                    <input type="hidden" name="reason" value="">
                                    <button type="submit" class="cursor-pointer font-semibold text-rose-600 hover:underline">Void</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada faktur pembelian.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="border-t border-slate-100 px-4 py-2">{{ $invoices->links() }}</div>
    </div>

    {{-- Modal Pembelian Baru Multi-Item --}}
    <div x-show="showNew" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="if (!quickSupOpen) showNew = false" class="my-auto w-full max-w-4xl rounded-2xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-base font-bold text-slate-900">Pembelian Baru (Multi-Item + Ongkir Proporsional HPP)</h2>
                <button @click="showNew = false" type="button" class="cursor-pointer text-slate-500">✕</button>
            </div>

            <form method="POST" action="{{ route('purchases.store') }}" class="space-y-4 text-xs">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="flex items-center gap-2.5">
                        <img src="{{ route('qr.svg', ['code' => $previewInvoiceNo]) }}" alt="QR" class="h-11 w-11 rounded border bg-white p-0.5 shrink-0">
                        <div class="flex-1">
                            <label class="block text-[10px] font-semibold uppercase text-slate-500">No. Faktur (Terkunci)</label>
                            <input type="text" name="invoice_number" value="{{ $previewInvoiceNo }}" readonly class="w-full rounded border border-slate-300 bg-slate-100 px-2 py-1 font-mono font-bold">
                        </div>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tipe Pembelian *</label>
                        <select name="invoice_type" x-model="invoiceType" required class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                            <option value="">-- Pilih Tipe Pembelian --</option>
                            <option value="SPAREPART_INVENTORY">Persediaan Sparepart / Aksesoris</option>
                            <option value="OPERATIONAL_EXPENSE">Operasional / Consumables / Beban</option>
                        </select>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="font-semibold text-slate-700">Supplier</label>
                            <button type="button" @click="quickSupOpen = true; quickSupError = ''"
                                    class="cursor-pointer rounded bg-brand-50 hover:bg-brand-100 px-2 py-0.5 text-[10px] font-semibold text-brand-700 border border-brand-200 transition">
                                + Baru
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <img x-show="selectedSupplierCode" :src="'{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedSupplierCode)" alt="QR Supplier" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                            <select name="supplier_id" x-model="supplierId" class="flex-1 min-w-0 rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="">-- Pilih Supplier --</option>
                                <template x-for="s in suppliers" :key="s.id">
                                    <option :value="s.id" :selected="s.id === supplierId" x-text="s.name + ' (' + s.supplier_code + ')'"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">No. Faktur Supplier</label>
                        <input type="text" name="supplier_invoice_ref" placeholder="Ref. nota pemasok (opsional)" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tanggal Faktur</label>
                        <input type="date" name="invoice_date" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Dari PO (Opsional)</label>
                        <select name="purchase_order_id" class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pembelian Langsung --</option>
                            @foreach ($openOrders as $po)
                                <option value="{{ $po->id }}" @selected($preselectedPo === $po->id)>{{ $po->po_number }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Total Ongkir (Rp)</label>
                        <input type="number" name="shipping_cost" x-model.number="shippingCost" placeholder="0" min="0" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Metode Bayar *</label>
                        <select name="payment_method" required class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Metode --</option>
                            <option value="CASH">Tunai</option>
                            <option value="BANK_TRANSFER">Transfer Bank</option>
                            <option value="QRIS">QRIS</option>
                            <option value="CREDIT_AP">Kredit / Hutang Supplier</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Akun Kas / Bank</label>
                        <select name="account_id" class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Akun --</option>
                            @foreach ($cashAccounts as $acct)
                                <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Multi-Item Rows dengan Live Preview Alokasi Ongkir --}}
                <div class="rounded-lg border border-slate-200 p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Rincian Barang (Alokasi Ongkir Live)</span>
                        <button type="button" @click="addRow()" class="cursor-pointer rounded bg-blue-600 px-2.5 py-1 text-[11px] font-semibold text-white">+ Tambah Barang</button>
                    </div>
                    <template x-for="(row, idx) in rows" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-end bg-slate-50 p-2 rounded">
                            <div class="col-span-4">
                                <label class="text-[10px] text-slate-500">Barang</label>
                                <select :name="`items[${idx}][item_id]`" x-model="row.item_id" required class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value="" x-text="invoiceType ? '-- Pilih Item --' : '-- Pilih Tipe Pembelian dulu --'"></option>
                                    <template x-if="invoiceType === 'SPAREPART_INVENTORY'">
                                        <optgroup label="Barang Dagang">
                                            @foreach ($tradeItems as $ti)
                                                <option value="{{ $ti->id }}">{{ $ti->standardized_name }}</option>
                                            @endforeach
                                        </optgroup>
                                    </template>
                                    <template x-if="invoiceType === 'OPERATIONAL_EXPENSE'">
                                        <optgroup label="Operasional & Consumables">
                                            @foreach ($operationalItems as $oi)
                                                <option value="{{ $oi->id }}">{{ $oi->standardized_name }}</option>
                                            @endforeach
                                        </optgroup>
                                    </template>
                                </select>
                            </div>
                            <div class="col-span-2">
                                <label class="text-[10px] text-slate-500">Qty</label>
                                <input type="number" :name="`items[${idx}][quantity]`" x-model.number="row.quantity" placeholder="1" min="1" required class="w-full rounded border border-slate-300 px-2 py-1">
                            </div>
                            <div class="col-span-2">
                                <label class="text-[10px] text-slate-500">Harga Beli</label>
                                <input type="number" :name="`items[${idx}][unit_price]`" x-model.number="row.unit_price" placeholder="0" min="0" required class="w-full rounded border border-slate-300 px-2 py-1">
                            </div>
                            <div class="col-span-3 text-[10px] text-slate-600 leading-tight">
                                <div>Ongkir: <strong x-text="fmt(allocShipping(idx))"></strong></div>
                                <div>HPP/unit: <strong class="text-blue-700" x-text="fmt(effHpp(idx))"></strong></div>
                            </div>
                            <div class="col-span-1 text-right">
                                <button type="button" x-show="rows.length > 1" @click="rows.splice(idx, 1)" class="cursor-pointer text-rose-600 font-bold">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-between rounded-lg bg-slate-100 p-3 font-bold">
                    <span>Subtotal: <span x-text="fmt(subtotal)"></span> • Ongkir: <span x-text="fmt(shippingCost)"></span></span>
                    <span class="text-base text-slate-900">Total: <span x-text="fmt(total)"></span></span>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" @click="showNew = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" name="submit_action" value="save_new" class="cursor-pointer rounded-lg bg-slate-800 px-4 py-2 font-semibold text-white">Simpan &amp; Baru</button>
                    <button type="submit" name="submit_action" value="save" class="cursor-pointer rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white">Simpan Pembelian</button>
                </div>
            </form>
        </div>
    </div>
    {{-- Modal Bayar Utang Supplier (AP) --}}
    <div x-show="apModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.outside="apModal = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl text-xs">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Pembayaran Utang Supplier (AP)</h2>
                <button @click="apModal = false" type="button" class="cursor-pointer text-slate-500 hover:text-slate-800">✕</button>
            </div>
            <form method="POST" action="{{ route('purchases.ap-payment') }}" class="space-y-3">
                @csrf
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Supplier *</label>
                    <select name="supplier_id" x-model="apSupplierId" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Supplier --</option>
                        @foreach ($suppliers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->supplier_code }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Nominal Bayar (Rp) *</label>
                    <input type="number" name="amount" x-model.number="apAmount" placeholder="0" min="1" required class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono font-bold">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Metode Pembayaran *</label>
                    <select name="payment_method" x-model="apMethod" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Metode --</option>
                        <option value="CASH">Tunai</option>
                        <option value="BANK_TRANSFER">Transfer Bank</option>
                        <option value="QRIS">QRIS</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Akun Kas / Bank *</label>
                    <select name="account_id" x-model="apAccountId" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Akun --</option>
                        @foreach ($cashAccounts as $acct)
                            <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Catatan (Opsional)</label>
                    <input type="text" name="notes" x-model="apNotes" placeholder="No. referensi / keterangan..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <button type="button" @click="apModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 font-semibold text-white">Konfirmasi Bayar</button>
                </div>
            </form>
        </div>
    </div>
    {{-- Modal Terpisah: Tambah Pemasok Baru --}}
    <div x-show="quickSupOpen" style="display:none;" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/70 p-4 overflow-y-auto"
         @keydown.escape.window.stop="quickSupOpen = false">
        <div @click.outside="quickSupOpen = false" class="my-auto w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Pemasok Baru</h3>
                <button type="button" @click="quickSupOpen = false; quickSupError = ''" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Nama Pemasok *</label>
                    <input type="text" x-model="quickSup.name" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Telepon</label>
                    <input type="text" x-model="quickSup.phone" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Alamat</label>
                    <input type="text" x-model="quickSup.address" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">No. Rekening Bank</label>
                    <input type="text" x-model="quickSup.bank_account" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
            </div>
            <div x-show="quickSupError" style="display:none;" x-text="quickSupError" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700"></div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                <button type="button" @click="quickSupOpen = false; quickSupError = ''" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="button" @click="saveQuickSupplier()" :disabled="quickSupSaving"
                        class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 font-semibold text-white disabled:opacity-50"
                        x-text="quickSupSaving ? 'Menyimpan...' : 'Simpan Pemasok'"></button>
            </div>
        </div>
    </div>
</div>
@endsection
