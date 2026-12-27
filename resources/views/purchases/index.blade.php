@extends('layouts.app')

@section('title', 'Daftar Pembelian (Purchase Invoice)')
@section('subtitle', 'Pembelian multi-item dengan alokasi ongkir proporsional otomatis ke HPP')

@section('content')
<div x-data="{
    showNew: {{ ($openNew || $preselectedPo !== '') ? 'true' : 'false' }},
    apModal: false,
    apInvoiceId: '',
    apInvoiceNo: '',
    apSupplierId: '',
    apAmount: '',
    apMethod: '',
    apAccountId: '',
    apReference: '',
    apNotes: '',
    openApModal(supplierId, amount, invNo, invId) {
        this.apInvoiceId = invId || '';
        this.apInvoiceNo = invNo || '';
        this.apSupplierId = supplierId || '';
        this.apAmount = amount > 0 ? Math.round(Number(amount)) : '';
        this.apMethod = '';
        this.apAccountId = '';
        this.apReference = '';
        this.apNotes = invNo ? 'Pembayaran faktur ' + invNo : '';
        this.apModal = true;
    },
    retModal: false,
    retInvoiceId: '',
    retInvoiceNo: '',
    retRefundMethod: 'REDUCE_AP',
    retAccountId: '',
    retReason: '',
    retItems: [],
    openRetModal(invId, invNo, items, hasPayable) {
        this.retInvoiceId = invId;
        this.retInvoiceNo = invNo;
        this.retRefundMethod = hasPayable ? 'REDUCE_AP' : 'CASH';
        this.retAccountId = '';
        this.retReason = '';
        this.retItems = items.map(i => ({ id: i.id, name: i.name, max: i.qty, qty: 0 }));
        this.retModal = true;
    },
    histModal: false,
    histInvoiceNo: '',
    histPayments: [],
    openHistModal(invNo, payments) {
        this.histInvoiceNo = invNo;
        this.histPayments = payments || [];
        this.histModal = true;
    },
    invoiceType: '',
    invoiceDate: '',
    paymentMethod: '',
    paymentTermsDays: '',
    dueDate: '',
    discountAmount: '',
    isPkp: false,
    paidNowAmount: '',
    paidNowMethod: '',
    paidNowAccountId: '',
    suppliers: @js($suppliers->map(fn($s) => [
        'id' => $s->id,
        'supplier_code' => $s->supplier_code,
        'name' => $s->name,
        'default_payment_method' => $s->default_payment_method ?? 'CREDIT_AP',
        'default_payment_terms_days' => (int) ($s->default_payment_terms_days ?? 14),
    ])->values()),
    supplierId: '',
    onSupplierChange() {
        const s = this.suppliers.find(x => x.id === this.supplierId);
        if (!s) return;
        this.paymentMethod = s.default_payment_method || 'CREDIT_AP';
        this.paymentTermsDays = s.default_payment_terms_days ?? 14;
        this.recalcDueDate();
    },
    recalcDueDate() {
        if (this.paymentMethod !== 'CREDIT_AP') {
            this.dueDate = '';
            return;
        }
        const days = Number(this.paymentTermsDays || 0);
        const baseStr = this.invoiceDate || new Date().toISOString().slice(0, 10);
        const d = new Date(baseStr + 'T00:00:00');
        if (isNaN(d.getTime())) return;
        d.setDate(d.getDate() + days);
        this.dueDate = d.toISOString().slice(0, 10);
    },
    quickSupOpen: false,
    quickSupSaving: false,
    quickSupError: '',
    quickSup: { name: '', phone: '', address: '', bank_account: '', default_payment_method: 'CREDIT_AP', default_payment_terms_days: 14 },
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
                    default_payment_method: this.quickSup.default_payment_method || 'CREDIT_AP',
                    default_payment_terms_days: Number(this.quickSup.default_payment_terms_days || 0),
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                this.quickSupError = firstErr || data.message || 'Gagal menyimpan pemasok.';
                return;
            }
            this.suppliers.push(data);
            this.$nextTick(() => { this.supplierId = data.id; this.onSupplierChange(); });
            this.quickSup = { name: '', phone: '', address: '', bank_account: '', default_payment_method: 'CREDIT_AP', default_payment_terms_days: 14 };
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
    get netSubtotal() { return Math.max(0, this.subtotal - Number(this.discountAmount || 0)); },
    get taxAmount() { return this.isPkp ? Math.round(this.netSubtotal * 0.11 * 100) / 100 : 0; },
    get total() { return this.netSubtotal + Number(this.shippingCost || 0) + this.taxAmount; },
    get remainingAp() {
        if (this.paymentMethod !== 'CREDIT_AP') return 0;
        return Math.max(0, this.total - Number(this.paidNowAmount || 0));
    },
    allocField(idx, amount) {
        const amt = Number(amount || 0);
        if (amt <= 0 || this.subtotal <= 0) return 0;
        const sub = Number(this.rows[idx].quantity || 0) * Number(this.rows[idx].unit_price || 0);
        if (idx === this.rows.length - 1) {
            let prev = 0;
            for (let i = 0; i < idx; i++) {
                const s = Number(this.rows[i].quantity || 0) * Number(this.rows[i].unit_price || 0);
                prev += Math.round((amt * s / this.subtotal) * 100) / 100;
            }
            return Math.max(0, amt - prev);
        }
        return Math.round((amt * sub / this.subtotal) * 100) / 100;
    },
    allocShipping(idx) { return this.allocField(idx, this.shippingCost); },
    allocDiscount(idx) { return this.allocField(idx, this.discountAmount); },
    effHpp(idx) {
        const r = this.rows[idx];
        const qty = Math.max(1, Number(r.quantity || 1));
        return ((qty * Number(r.unit_price || 0)) - this.allocDiscount(idx) + this.allocShipping(idx)) / qty;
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
        <button type="button" @click="openApModal('', 0, '', '')" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white">Bayar Utang</button>
        <a href="{{ route('purchases.po') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700">Purchase Order &amp; QR</a>
    </x-list-toolbar>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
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
                        <td class="px-4 py-2.5 text-right">
                            <div class="font-bold">{{ \App\Support\Money::formatRp($inv->total_amount) }}</div>
                            @if ($inv->is_pkp)
                                <div class="text-[9px] text-blue-700 font-semibold">PKP +PPN {{ \App\Support\Money::formatRp($inv->tax_amount) }}</div>
                            @endif
                            @if ((float) $inv->payable_amount > 0 && $inv->status->value !== 'VOIDED')
                                <div class="text-[10px] text-amber-700 font-semibold">Sisa: {{ \App\Support\Money::formatRp($inv->payable_amount) }}</div>
                            @endif
                            @if ($inv->payments->count() > 0)
                                <div>
                                    <button type="button"
                                            @click="openHistModal(@js($inv->invoice_number), @js($inv->payments->map(fn($pm) => [
                                                'paid_at' => $pm->paid_at?->format('d M Y H:i') ?? '-',
                                                'method' => $pm->payment_method?->value ?? '-',
                                                'account' => trim(($pm->account?->code ?? '').' '.($pm->account?->name ?? '')),
                                                'ref' => $pm->reference_number ?? '-',
                                                'notes' => $pm->notes ?? '-',
                                                'amount' => (float) $pm->amount,
                                            ])->values()))"
                                            class="mt-0.5 cursor-pointer text-[9px] text-emerald-700 font-semibold hover:underline">
                                        {{ $inv->payments->count() }}x cicilan/bayar (Lihat)
                                    </button>
                                </div>
                            @endif
                            @if ($inv->returns->count() > 0)
                                <div class="text-[9px] text-purple-700 font-medium">{{ $inv->returns->count() }}x retur parsial</div>
                            @endif
                        </td>
                        <td class="px-4 py-2.5">
                            @php
                                $ps = $inv->status->value === 'VOIDED' ? 'VOIDED' : ($inv->payment_status ?? ($inv->payment_method?->value === 'CREDIT_AP' ? 'UNPAID' : 'PAID'));
                                $poStatusLabel = match ($ps) {
                                    'VOIDED' => 'Batal (Void)',
                                    'PAID' => 'Lunas',
                                    'PARTIAL' => 'Sebagian',
                                    default => 'Belum Lunas',
                                };
                                $poBadgeClass = match ($ps) {
                                    'VOIDED' => 'bg-rose-100 text-rose-800',
                                    'PAID' => 'bg-emerald-100 text-emerald-800',
                                    'PARTIAL' => 'bg-blue-100 text-blue-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                                $isOverdue = $ps !== 'PAID' && $ps !== 'VOIDED' && $inv->due_date && $inv->due_date->isPast() && ! $inv->due_date->isToday();
                                $isDueSoon = $ps !== 'PAID' && $ps !== 'VOIDED' && $inv->due_date && ! $isOverdue && $inv->due_date->lte(now()->addDays(3));
                            @endphp
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $poBadgeClass }}">{{ $poStatusLabel }}</span>
                            @if ($inv->due_date && ! in_array($ps, ['PAID', 'VOIDED'], true))
                                <div class="mt-0.5 text-[9px] font-semibold {{ $isOverdue ? 'text-rose-700' : ($isDueSoon ? 'text-amber-700' : 'text-slate-500') }}">
                                    JT: {{ $inv->due_date->format('d M Y') }}{{ $isOverdue ? ' (Lewat)' : ($isDueSoon ? ' (Segera)' : '') }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                            @if ($inv->status->value === 'POSTED' && (float) $inv->payable_amount > 0)
                                <button type="button"
                                        @click="openApModal(@js($inv->supplier_id), {{ (float) $inv->payable_amount }}, @js($inv->invoice_number), @js($inv->id))"
                                        class="cursor-pointer rounded-md bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white">
                                    Bayar
                                </button>
                            @endif
                            @if ($inv->status->value === 'POSTED')
                                <button type="button"
                                        @click="openRetModal(@js($inv->id), @js($inv->invoice_number), @js($inv->items->map(fn($it) => ['id' => $it->id, 'name' => $it->description, 'qty' => (int) $it->quantity])->values()), {{ (float) $inv->payable_amount > 0 ? 'true' : 'false' }})"
                                        class="cursor-pointer rounded-md border border-purple-300 bg-purple-50 hover:bg-purple-100 px-2 py-1 text-[11px] font-semibold text-purple-700">
                                    Retur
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
        </div>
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
                            <img x-show="selectedSupplierCode" :src="selectedSupplierCode ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedSupplierCode) : null" alt="QR Supplier" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                            <select name="supplier_id" x-model="supplierId" @change="onSupplierChange()" class="flex-1 min-w-0 rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="">-- Pilih Supplier --</option>
                                <template x-for="s in suppliers" :key="s.id">
                                    <option :value="s.id" :selected="s.id === supplierId" x-text="s.name + ' (' + s.supplier_code + ')'"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-5">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">No. Faktur Supplier</label>
                        <input type="text" name="supplier_invoice_ref" placeholder="Ref. nota pemasok" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tanggal Faktur</label>
                        <input type="date" name="invoice_date" x-model="invoiceDate" @change="recalcDueDate()" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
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
                        <label class="mb-1 block font-semibold text-slate-700">Diskon Beli (Rp)</label>
                        <input type="number" name="discount_amount" x-model.number="discountAmount" placeholder="0" min="0" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Total Ongkir (Rp)</label>
                        <input type="number" name="shipping_cost" x-model.number="shippingCost" placeholder="0" min="0" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Metode Bayar *</label>
                        <select name="payment_method" x-model="paymentMethod" @change="recalcDueDate()" required class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Metode --</option>
                            <option value="CASH">Tunai</option>
                            <option value="BANK_TRANSFER">Transfer Bank</option>
                            <option value="QRIS">QRIS</option>
                            <option value="CREDIT_AP">Tempo (Utang Supplier)</option>
                        </select>
                    </div>
                    <div x-show="paymentMethod !== 'CREDIT_AP'">
                        <label class="mb-1 block font-semibold text-slate-700">Akun Kas / Bank</label>
                        <select name="account_id" class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Akun --</option>
                            @foreach ($cashAccounts as $acct)
                                <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="paymentMethod === 'CREDIT_AP'" style="display:none;">
                        <label class="mb-1 block font-semibold text-slate-700">Lama Tempo (Hari)</label>
                        <input type="number" name="payment_terms_days" x-model.number="paymentTermsDays" @input="recalcDueDate()" min="0" max="365" placeholder="14" class="w-full rounded border border-amber-300 bg-amber-50 px-2.5 py-1.5">
                    </div>
                    <div x-show="paymentMethod === 'CREDIT_AP'" style="display:none;">
                        <label class="mb-1 block font-semibold text-slate-700">Tgl Jatuh Tempo</label>
                        <input type="date" name="due_date" x-model="dueDate" class="w-full rounded border border-amber-300 bg-amber-50 px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Status Pajak</label>
                        <select @change="isPkp = ($event.target.value === '1')" class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="0">Non-PKP (0%)</option>
                            <option value="1">PKP (PPN Masukan 11%)</option>
                        </select>
                        <input type="hidden" name="is_pkp" :value="isPkp ? 1 : 0">
                    </div>
                </div>

                {{-- Bayar Awal / DP ke Supplier (opsional saat Tempo) --}}
                <div x-show="paymentMethod === 'CREDIT_AP'" style="display:none;" class="grid grid-cols-1 gap-3 sm:grid-cols-3 rounded-lg border border-amber-200 bg-amber-50 p-3">
                    <div>
                        <label class="mb-1 block font-semibold text-amber-950">Bayar Awal / DP Supplier (Opsional)</label>
                        <input type="number" name="paid_now_amount" x-model.number="paidNowAmount" placeholder="0" min="0" class="w-full rounded border border-amber-300 bg-white px-2.5 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-amber-950">Metode DP</label>
                        <select name="paid_now_method" x-model="paidNowMethod" class="w-full rounded border border-amber-300 bg-white px-2 py-1.5">
                            <option value="">-- Pilih Metode --</option>
                            <option value="CASH">Tunai</option>
                            <option value="BANK_TRANSFER">Transfer Bank</option>
                            <option value="QRIS">QRIS</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-amber-950">Akun Pembayar DP</label>
                        <select name="paid_now_account_id" x-model="paidNowAccountId" class="w-full rounded border border-amber-300 bg-white px-2 py-1.5">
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

                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-100 p-3 font-bold">
                    <span class="text-[11px]">
                        Subtotal: <span x-text="fmt(subtotal)"></span>
                        • Diskon: -<span x-text="fmt(discountAmount)"></span>
                        • Ongkir: <span x-text="fmt(shippingCost)"></span>
                        <span x-show="isPkp">• PPN 11%: <span x-text="fmt(taxAmount)"></span></span>
                    </span>
                    <div class="text-right">
                        <span class="text-base text-slate-900">Total: <span x-text="fmt(total)"></span></span>
                        <div x-show="paymentMethod === 'CREDIT_AP'" class="text-[11px] text-amber-800">Sisa Utang: <span x-text="fmt(remainingAp)"></span></div>
                    </div>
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
                <h2 class="text-sm font-bold text-slate-900" x-text="apInvoiceNo ? 'Bayar Utang Faktur ' + apInvoiceNo : 'Pembayaran Utang Supplier (AP)'"></h2>
                <button @click="apModal = false" type="button" class="cursor-pointer text-slate-500 hover:text-slate-800">✕</button>
            </div>
            <form method="POST" :action="apInvoiceId ? '{{ url('/pembelian') }}/' + apInvoiceId + '/ap-payment' : '{{ route('purchases.ap-payment') }}'" class="space-y-3">
                @csrf
                <div x-show="!apInvoiceId">
                    <label class="mb-1 block font-semibold text-slate-700">Supplier *</label>
                    <select name="supplier_id" x-model="apSupplierId" :required="!apInvoiceId" class="w-full rounded-lg border border-slate-300 px-3 py-2">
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
                    <label class="mb-1 block font-semibold text-slate-700">No. Referensi Transfer / Bukti (Opsional)</label>
                    <input type="text" name="reference_number" x-model="apReference" placeholder="Mis. TRF-BCA-12345" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Catatan (Opsional)</label>
                    <input type="text" name="notes" x-model="apNotes" placeholder="Keterangan tambahan..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <button type="button" @click="apModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 font-semibold text-white">Konfirmasi Bayar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Retur Pembelian Parsial --}}
    <div x-show="retModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="retModal = false" class="my-auto w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Retur Pembelian Parsial — <span class="font-mono" x-text="retInvoiceNo"></span></h3>
                <button type="button" @click="retModal = false" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <form method="POST" :action="'{{ url('/pembelian') }}/' + retInvoiceId + '/return'" class="space-y-3">
                @csrf
                <div class="space-y-2 rounded-lg border border-slate-200 p-3">
                    <div class="font-semibold text-slate-700">Pilih Qty Barang yang Diretur</div>
                    <template x-for="(it, idx) in retItems" :key="it.id">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex-1 truncate" x-text="it.name + ' (maks ' + it.max + ')'"></div>
                            <input type="hidden" :name="`items[${idx}][purchase_invoice_item_id]`" :value="it.id">
                            <input type="number" :name="`items[${idx}][quantity]`" x-model.number="it.qty" min="0" :max="it.max" class="w-20 rounded border border-slate-300 px-2 py-1 text-right">
                        </div>
                    </template>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Penyelesaian</label>
                        <select name="refund_method" x-model="retRefundMethod" class="w-full rounded-lg border border-slate-300 px-2 py-2">
                            <option value="REDUCE_AP">Potong Hutang (AP)</option>
                            <option value="CASH">Refund Tunai</option>
                            <option value="BANK_TRANSFER">Refund Transfer</option>
                            <option value="QRIS">Refund QRIS</option>
                        </select>
                    </div>
                    <div x-show="retRefundMethod !== 'REDUCE_AP'">
                        <label class="mb-1 block font-semibold text-slate-700">Akun Penerima Refund</label>
                        <select name="refund_account_id" x-model="retAccountId" class="w-full rounded-lg border border-slate-300 px-2 py-2">
                            <option value="">-- Default --</option>
                            @foreach ($cashAccounts as $acct)
                                <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Alasan Retur *</label>
                    <input type="text" name="reason" x-model="retReason" required placeholder="Mis. 1 unit SSD cacat pabrik..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <button type="button" @click="retModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="cursor-pointer rounded-lg bg-purple-600 hover:bg-purple-700 px-4 py-2 font-semibold text-white">Simpan Retur</button>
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
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Syarat Bayar</label>
                        <select x-model="quickSup.default_payment_method" class="w-full rounded-lg border border-slate-300 px-2 py-2">
                            <option value="CREDIT_AP">Tempo (Utang)</option>
                            <option value="CASH">Tunai</option>
                            <option value="BANK_TRANSFER">Transfer</option>
                            <option value="QRIS">QRIS</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tempo (Hari)</label>
                        <input type="number" x-model.number="quickSup.default_payment_terms_days" min="0" max="365" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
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

    {{-- Modal Riwayat Cicilan / Pembayaran Hutang AP --}}
    <div x-show="histModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="histModal = false" class="my-auto w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Riwayat Pembayaran Hutang — <span class="font-mono" x-text="histInvoiceNo"></span></h3>
                <button type="button" @click="histModal = false" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <div class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr>
                            <th class="px-3 py-2">Waktu</th>
                            <th class="px-3 py-2">Metode &amp; Akun</th>
                            <th class="px-3 py-2">No. Ref</th>
                            <th class="px-3 py-2">Catatan</th>
                            <th class="px-3 py-2 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(pm, idx) in histPayments" :key="idx">
                            <tr>
                                <td class="px-3 py-2 whitespace-nowrap" x-text="pm.paid_at"></td>
                                <td class="px-3 py-2"><div class="font-semibold" x-text="pm.method"></div><div class="text-[10px] text-slate-500" x-text="pm.account"></div></td>
                                <td class="px-3 py-2 font-mono text-[11px]" x-text="pm.ref"></td>
                                <td class="px-3 py-2 text-slate-600" x-text="pm.notes"></td>
                                <td class="px-3 py-2 text-right font-bold text-emerald-700 whitespace-nowrap" x-text="fmt(pm.amount)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end pt-2 border-t border-slate-200">
                <button type="button" @click="histModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection
