@extends('layouts.app')

@section('title', 'Daftar Penjualan (Sales Invoice)')
@section('subtitle', 'Faktur penjualan multi-item, auto-potong DP servis, split payment & QR garansi')

@section('content')
<div x-data="{
    showNew: {{ ($openNew || $preselectedTicket !== '') ? 'true' : 'false' }},
    payModal: false,
    payUrl: '',
    payInvoiceNo: '',
    payAmount: 0,
    payMethod: '',
    payAccountId: '',
    payNotes: '',
    openPayModal(url, invNo, amount) {
        this.payUrl = url;
        this.payInvoiceNo = invNo;
        this.payAmount = Math.round(Number(amount || 0));
        this.payMethod = '';
        this.payAccountId = '';
        this.payNotes = '';
        this.payModal = true;
    },
    retModal: false,
    retInvoiceId: '',
    retInvoiceNo: '',
    retRefundMethod: 'CASH',
    retAccountId: '',
    retReason: '',
    retItems: [],
    openRetModal(invId, invNo, items, hasAr) {
        this.retInvoiceId = invId;
        this.retInvoiceNo = invNo;
        this.retRefundMethod = hasAr ? 'REDUCE_AR' : 'CASH';
        this.retAccountId = '';
        this.retReason = '';
        this.retItems = items.map(i => ({ id: i.id, name: i.name, max: i.qty, qty: 0 }));
        this.retModal = true;
    },
    ticketId: '{{ $preselectedTicket }}',
    customers: @js($customers->map(fn($c) => [
        'id' => $c->id,
        'customer_code' => $c->customer_code,
        'full_name' => $c->full_name,
        'phone' => $c->phone,
        'is_corporate' => (bool) $c->is_corporate,
        'default_payment_terms_days' => (int) ($c->default_payment_terms_days ?? 0),
    ])->values()),
    customerId: '',
    salesTermsDays: '',
    salesDueDate: '',
    get hasArSplit() {
        return this.splits.some(s => s.payment_method === 'RECEIVABLE_AR');
    },
    recalcSalesDue() {
        const cust = this.customers.find(c => c.id === this.customerId);
        const days = this.salesTermsDays !== '' && this.salesTermsDays !== null
            ? Number(this.salesTermsDays)
            : Number(cust?.default_payment_terms_days || 0);
        if (this.salesTermsDays === '' && cust && Number(cust.default_payment_terms_days || 0) > 0) {
            this.salesTermsDays = Number(cust.default_payment_terms_days);
        }
        if (days > 0) {
            const d = new Date();
            d.setDate(d.getDate() + days);
            this.salesDueDate = d.toISOString().slice(0, 10);
        } else {
            this.salesDueDate = '';
        }
    },
    quickCustOpen: false,
    quickCustSaving: false,
    quickCustError: '',
    quickCust: { full_name: '', phone: '', address: '', is_corporate: false },
    get selectedCustomerCode() {
        const found = this.customers.find(c => c.id === this.customerId);
        return found ? found.customer_code : '';
    },
    async saveQuickCustomer() {
        this.quickCustError = '';
        if (!this.quickCust.full_name.trim() || !this.quickCust.phone.trim()) {
            this.quickCustError = 'Nama lengkap dan No. HP wajib diisi.';
            return;
        }
        this.quickCustSaving = true;
        try {
            const res = await fetch('{{ route('contacts.customers.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify({
                    full_name: this.quickCust.full_name.trim(),
                    phone: this.quickCust.phone.trim(),
                    address: this.quickCust.address.trim() || null,
                    is_corporate: this.quickCust.is_corporate ? 1 : 0,
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                this.quickCustError = firstErr || data.message || 'Gagal menyimpan pelanggan.';
                return;
            }
            this.customers.push(data);
            this.$nextTick(() => { this.customerId = data.id; });
            this.quickCust = { full_name: '', phone: '', address: '', is_corporate: false };
            this.quickCustOpen = false;
        } catch (e) {
            this.quickCustError = 'Terjadi kesalahan jaringan saat menyimpan pelanggan.';
        } finally {
            this.quickCustSaving = false;
        }
    },
    serviceFee: '',
    serviceDesc: '',
    discount: '',
    isPkp: false,
    handoverConfirmed: false,
    extraItems: [],
    splits: [{ payment_method: '', account_id: '', amount: '' }],
    presets: @js($ticketPresets),
    catalog: @js($catalogItems->map(fn($i) => ['id' => $i->id, 'name' => $i->standardized_name, 'price' => (float)$i->default_sell_price, 'type' => $i->entity_type->value === 'BARANG_SERVIS' ? 'SERVICE_FEE' : 'SPAREPART', 'warranty' => (int)$i->default_warranty_days])->values()),
    init() {
        if (this.ticketId) this.applyTicketPreset();
    },
    get selectedTicketPreset() {
        return this.presets[this.ticketId] || null;
    },
    applyTicketPreset() {
        const p = this.presets[this.ticketId];
        if (p) {
            this.customerId = p.customer_id;
            this.serviceFee = p.service_fee;
            if (!this.serviceDesc || this.serviceDesc.startsWith('Perbaikan ')) {
                this.serviceDesc = p.suggested_service_desc || '';
            }
            this.handoverConfirmed = false;
        }
        this.syncFirstSplit();
    },
    get dpTotal() {
        const p = this.presets[this.ticketId];
        return p ? Number(p.dp_total || 0) : 0;
    },
    get ticketPartsTotal() {
        const p = this.presets[this.ticketId];
        return p ? Number(p.parts_total || 0) : 0;
    },
    get ticketParts() {
        const p = this.presets[this.ticketId];
        return p ? (p.parts || []) : [];
    },
    get extraTotal() {
        return this.extraItems.reduce((sum, r) => sum + (Number(r.quantity || 0) * Number(r.unit_price || 0)), 0);
    },
    get netBeforeTax() {
        return Math.max(0, Number(this.serviceFee || 0) + this.ticketPartsTotal + this.extraTotal - Number(this.discount || 0));
    },
    get salesTaxAmount() {
        return this.isPkp ? Math.round(this.netBeforeTax * 0.11 * 100) / 100 : 0;
    },
    get grandTotal() {
        return this.netBeforeTax + this.salesTaxAmount;
    },
    get netPayable() {
        return Math.max(0, this.grandTotal - this.dpTotal);
    },
    get splitsTotal() {
        return this.splits.reduce((s, r) => s + Number(r.amount || 0), 0);
    },
    addExtra() {
        this.extraItems.push({ item_type: 'SPAREPART', item_id: '', description: '', quantity: 1, unit_price: 0, warranty_days: 30 });
    },
    pickCatalog(idx) {
        const row = this.extraItems[idx];
        const found = this.catalog.find(c => c.id === row.item_id);
        if (found) {
            row.item_type = found.type;
            row.description = found.name;
            row.unit_price = found.price;
            row.warranty_days = found.warranty;
            this.syncFirstSplit();
        }
    },
    addSplit() {
        this.splits.push({ payment_method: '', account_id: '', amount: '' });
    },
    syncFirstSplit() {
        if (this.splits.length === 1) {
            this.splits[0].amount = this.netPayable;
        }
    },
    fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v || 0))); }
}">
    <x-list-toolbar
        new-label="Penjualan Baru"
        new-click="showNew = true; syncFirstSplit()"
        :show-design="true"
        :search-value="$q"
        search-placeholder="Cari no. faktur, pelanggan, QR garansi..."
        :action-url="route('sales.index')"
    >
        <a href="{{ route('sales.returns') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700">Retur &amp; Garansi</a>
    </x-list-toolbar>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr>
                        <th class="px-4 py-3">No. Faktur &amp; Garansi</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3 text-right">Total / DP</th>
                        <th class="px-4 py-3 text-right">Piutang</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($invoices as $inv)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-2">
                                    <img src="{{ route('qr.svg', ['code' => $inv->warranty_qr_code ?: $inv->invoice_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <div>
                                        <div class="font-mono font-bold text-slate-900">{{ $inv->invoice_number }}</div>
                                        <div class="font-mono text-[10px] text-slate-500">{{ $inv->warranty_qr_code }} ({{ $inv->items->count() }} baris)</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-semibold">{{ $inv->customer?->full_name }}</div>
                                <div class="text-[10px] text-slate-500">{{ $inv->created_at?->format('d M Y H:i') }}</div>
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <div class="font-bold">{{ \App\Support\Money::formatRp($inv->grand_total) }}</div>
                                @if ($inv->is_pkp)
                                    <div class="text-[9px] text-blue-700 font-semibold">PKP +PPN {{ \App\Support\Money::formatRp($inv->tax_amount) }}</div>
                                @endif
                                @if ((float)$inv->dp_deducted_amount > 0)
                                    <div class="text-[10px] text-emerald-700">DP: -{{ \App\Support\Money::formatRp($inv->dp_deducted_amount) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right font-semibold {{ (float)$inv->receivable_amount > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                                {{ \App\Support\Money::formatRp($inv->receivable_amount) }}
                            </td>
                            <td class="px-4 py-2.5">
                                @php
                                    $invLabel = match ($inv->status->value) {
                                        'PAID' => 'Lunas',
                                        'UNPAID' => 'Belum Lunas',
                                        'PARTIAL' => 'Sebagian',
                                        'VOIDED' => 'Batal (Void)',
                                        default => $inv->status->value,
                                    };
                                @endphp
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $inv->status->value === 'PAID' ? 'bg-emerald-100 text-emerald-800' : ($inv->status->value === 'VOIDED' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                    {{ $invLabel }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                                @if (in_array($inv->status->value, ['UNPAID','PARTIAL']))
                                    <button type="button"
                                            @click="openPayModal(@js(route('sales.ar-payment', $inv->id)), @js($inv->invoice_number), {{ (float) $inv->receivable_amount }})"
                                            class="cursor-pointer rounded-md bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white">
                                        Bayar
                                    </button>
                                @endif
                                @if ($inv->customer?->phone)
                                    @php
                                        $waPhone = preg_replace('/[^0-9]/', '', $inv->customer->phone);
                                        if (str_starts_with($waPhone, '0')) { $waPhone = '62'.substr($waPhone, 1); }
                                        $waText = "Halo {$inv->customer->full_name}, berikut info faktur {$inv->invoice_number}\nTotal: ".\App\Support\Money::formatRp($inv->grand_total)."\nStatus: {$invLabel}\nKode Garansi: {$inv->warranty_qr_code}";
                                    @endphp
                                    <a href="https://wa.me/{{ $waPhone }}?text={{ urlencode($waText) }}" target="_blank" class="font-semibold text-emerald-700 hover:underline">WA</a>
                                @endif
                                <a href="{{ route('sales.pdf', $inv->id) }}" target="_blank" class="font-semibold text-blue-600 hover:underline">PDF A5</a>
                                @if ($inv->status->value !== 'VOIDED' && $inv->items->count() > 0)
                                    <button type="button"
                                            @click="openRetModal(@js($inv->id), @js($inv->invoice_number), @js($inv->items->map(fn($it) => ['id' => $it->id, 'name' => $it->description, 'qty' => (int) $it->quantity])->values()), {{ (float) $inv->receivable_amount > 0 ? 'true' : 'false' }})"
                                            class="cursor-pointer rounded-md border border-purple-300 bg-purple-50 hover:bg-purple-100 px-2 py-1 text-[11px] font-semibold text-purple-700">
                                        Retur
                                    </button>
                                @endif
                                @if ($inv->status->value !== 'VOIDED' && \App\Services\RbacPolicy::canVoidDocument(auth()->user()->role))
                                    <form method="POST" action="{{ route('sales.void', $inv->id) }}" class="inline" onsubmit="const r = prompt('Alasan Void Faktur:'); if (!r) return false; this.reason.value = r;">
                                        @csrf
                                        <input type="hidden" name="reason" value="">
                                        <button type="submit" class="cursor-pointer font-semibold text-rose-600 hover:underline">Void</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada faktur penjualan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-2">{{ $invoices->links() }}</div>
    </div>

    {{-- Modal Penjualan Baru Multi-Item --}}
    <div x-show="showNew" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="if (!quickCustOpen) showNew = false" class="my-auto w-full max-w-4xl rounded-2xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-base font-bold text-slate-900">Penjualan Baru (Multi-Item &amp; Auto-Potong DP)</h2>
                <button @click="showNew = false" type="button" class="cursor-pointer text-slate-500">✕</button>
            </div>

            <form method="POST" action="{{ route('sales.store') }}" class="space-y-4 text-xs">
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
                        <label class="mb-1 block font-semibold text-slate-700">Checkout Dari Tanda Terima (Opsional)</label>
                        <select name="ticket_id" x-model="ticketId" @change="applyTicketPreset()" class="w-full rounded border border-slate-300 bg-white px-2 py-1.5">
                            <option value="">-- Penjualan Langsung Tanpa Tiket --</option>
                            @foreach ($checkoutTickets as $ct)
                                <option value="{{ $ct->id }}">{{ $ct->ticket_number }} — {{ $ct->customer?->full_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="font-semibold text-slate-700">Pelanggan</label>
                            <button type="button" @click="quickCustOpen = true; quickCustError = ''"
                                    class="cursor-pointer rounded bg-brand-50 hover:bg-brand-100 px-2 py-0.5 text-[10px] font-semibold text-brand-700 border border-brand-200 transition">
                                + Baru
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <img x-show="selectedCustomerCode" :src="selectedCustomerCode ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedCustomerCode) : null" alt="QR Pelanggan" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                            <select name="customer_id" x-model="customerId" @change="salesTermsDays = ''; recalcSalesDue()" :required="ticketId === ''" class="flex-1 min-w-0 rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="">-- Pilih Pelanggan --</option>
                                <template x-for="c in customers" :key="c.id">
                                    <option :value="c.id" :selected="c.id === customerId" x-text="c.full_name + (c.is_corporate ? ' [Korporat]' : '')"></option>
                                </template>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Pengambilan Unit & Kelengkapan yang Ditinggal (Wajib Cek saat Checkout Tiket) --}}
                <template x-if="selectedTicketPreset">
                    <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 space-y-2">
                        <div class="flex items-start gap-3">
                            <img x-show="selectedTicketPreset.device_code"
                                 :src="selectedTicketPreset.device_code ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedTicketPreset.device_code) : null"
                                 alt="QR Unit" class="h-12 w-12 rounded border border-emerald-200 bg-white p-0.5 shrink-0">
                            <div class="flex-1 min-w-0 space-y-0.5 text-emerald-950">
                                <div class="font-bold text-xs">Pengambilan Unit &amp; Kelengkapan yang Ditinggal</div>
                                <div>
                                    <strong>Unit:</strong>
                                    <span x-text="selectedTicketPreset.device_type + ' ' + selectedTicketPreset.brand + ' ' + selectedTicketPreset.device_model"></span>
                                    <span x-show="selectedTicketPreset.device_code" class="font-mono text-[11px]" x-text="'(' + selectedTicketPreset.device_code + (selectedTicketPreset.serial_number ? ' • SN: ' + selectedTicketPreset.serial_number : '') + ')'"></span>
                                </div>
                                <div>
                                    <strong>Kelengkapan Ditinggal:</strong>
                                    <span x-text="selectedTicketPreset.accessories_included || 'Tidak ada kelengkapan tambahan'"></span>
                                </div>
                                <div x-show="selectedTicketPreset.is_qc_interrupted" class="rounded bg-amber-100 border border-amber-300 px-2 py-1 text-[11px] text-amber-900 mt-1">
                                    <strong>Peringatan Interupsi QC:</strong> <span x-text="selectedTicketPreset.qc_interruption_reason"></span>
                                </div>
                            </div>
                        </div>
                        <label class="flex items-center gap-2 border-t border-emerald-200 pt-2 font-semibold text-emerald-900 cursor-pointer">
                            <input type="checkbox" x-model="handoverConfirmed" :required="ticketId !== ''" class="rounded border-emerald-400">
                            <span>Saya pastikan unit &amp; seluruh kelengkapan yang ditinggal sudah diserahkan kembali ke pelanggan.</span>
                        </label>
                    </div>
                </template>

                {{-- Jasa Servis Utama --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Deskripsi Jasa Servis</label>
                        <input type="text" name="service_description" x-model="serviceDesc" placeholder="Contoh: Jasa Servis Laptop" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Biaya Jasa Servis (Rp)</label>
                        <input type="number" name="service_fee" x-model.number="serviceFee" @input="syncFirstSplit()" placeholder="0" min="0" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Garansi Jasa</label>
                        <select name="service_warranty_days" class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Garansi --</option>
                            <option value="0">Tanpa Garansi</option>
                            <option value="7">7 Hari</option>
                            <option value="30">30 Hari</option>
                            <option value="90">90 Hari</option>
                        </select>
                    </div>
                </div>

                {{-- Sparepart dari tiket (auto-load) --}}
                <template x-if="ticketParts.length > 0">
                    <div class="rounded-lg border border-blue-200 bg-blue-50 p-3">
                        <div class="font-semibold text-blue-900 mb-1">Sparepart Terpasang pada Tiket (otomatis masuk faktur):</div>
                        <template x-for="tp in ticketParts">
                            <div class="flex justify-between text-blue-900">
                                <span x-text="tp.name + ' (x' + tp.qty + ')'"></span>
                                <span class="font-semibold" x-text="fmt(tp.qty * tp.price)"></span>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Dynamic Multi-Item Rows --}}
                <div class="rounded-lg border border-slate-200 p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Daftar Barang / Aksesoris / Jasa Tambahan</span>
                        <button type="button" @click="addExtra()" class="cursor-pointer rounded bg-blue-600 px-2.5 py-1 text-[11px] font-semibold text-white">+ Tambah Baris</button>
                    </div>
                    <template x-for="(row, idx) in extraItems" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-end bg-slate-50 p-2 rounded">
                            <div class="col-span-4">
                                <label class="text-[10px] text-slate-500">Pilih Katalog</label>
                                <select :name="`extra_items[${idx}][item_id]`" x-model="row.item_id" @change="pickCatalog(idx)" class="w-full rounded border border-slate-300 bg-white px-2 py-1">
                                    <option value="">-- Pilih Barang/Jasa --</option>
                                    <template x-for="c in catalog" :key="c.id">
                                        <option :value="c.id" x-text="c.name"></option>
                                    </template>
                                </select>
                                <input type="hidden" :name="`extra_items[${idx}][item_type]`" x-model="row.item_type">
                                <input type="hidden" :name="`extra_items[${idx}][description]`" x-model="row.description">
                            </div>
                            <div class="col-span-2">
                                <label class="text-[10px] text-slate-500">Qty</label>
                                <input type="number" :name="`extra_items[${idx}][quantity]`" x-model.number="row.quantity" @input="syncFirstSplit()" min="1" class="w-full rounded border border-slate-300 px-2 py-1">
                            </div>
                            <div class="col-span-3">
                                <label class="text-[10px] text-slate-500">Harga Satuan</label>
                                <input type="number" :name="`extra_items[${idx}][unit_price]`" x-model.number="row.unit_price" @input="syncFirstSplit()" min="0" class="w-full rounded border border-slate-300 px-2 py-1">
                            </div>
                            <div class="col-span-2">
                                <label class="text-[10px] text-slate-500">Garansi</label>
                                <select :name="`extra_items[${idx}][warranty_days]`" x-model.number="row.warranty_days" class="w-full rounded border border-slate-300 px-1 py-1">
                                    <option value="0">0 hr</option><option value="7">7 hr</option><option value="30">30 hr</option><option value="90">90 hr</option>
                                </select>
                            </div>
                            <div class="col-span-1 text-right">
                                <button type="button" @click="extraItems.splice(idx, 1); syncFirstSplit()" class="cursor-pointer text-rose-600 font-bold px-1 py-1">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Ringkasan & Live Auto-Potong DP --}}
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                    <div class="space-y-1.5">
                        <label class="block font-semibold text-emerald-950">Diskon (Rp)</label>
                        <input type="number" name="discount_amount" x-model.number="discount" @input="syncFirstSplit()" min="0" class="w-full rounded border border-emerald-300 bg-white px-3 py-1.5">
                        <label class="inline-flex items-center gap-2 pt-1 text-[11px] font-semibold text-emerald-950 cursor-pointer">
                            <input type="checkbox" name="is_pkp" value="1" x-model="isPkp" @change="syncFirstSplit()" class="rounded border-emerald-400">
                            PKP — PPN Keluaran 11%
                        </label>
                    </div>
                    <div class="space-y-1 text-right">
                        <div x-show="isPkp" style="display:none;" class="text-blue-700">PPN 11%: <strong x-text="fmt(salesTaxAmount)"></strong></div>
                        <div>Grand Total: <strong x-text="fmt(grandTotal)"></strong></div>
                        <div class="text-emerald-700">Auto-Potong DP: <strong x-text="'- ' + fmt(dpTotal)"></strong></div>
                        <div class="text-base font-extrabold text-slate-900">Sisa Tagihan: <span x-text="fmt(netPayable)"></span></div>
                    </div>
                </div>

                {{-- Split Payment --}}
                <div class="rounded-lg border border-slate-200 p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-slate-800">Pembayaran (Split Payment / Piutang Korporat)</span>
                        <button type="button" @click="addSplit()" class="cursor-pointer rounded bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-white">+ Tambah Split</button>
                    </div>
                    <div x-show="hasArSplit" style="display:none;" class="grid grid-cols-1 sm:grid-cols-2 gap-2 rounded border border-amber-200 bg-amber-50 p-2">
                        <div>
                            <label class="mb-0.5 block text-[10px] font-semibold text-amber-900">Tempo Piutang (Hari)</label>
                            <input type="number" name="payment_terms_days" x-model="salesTermsDays" @input="recalcSalesDue()" min="0" max="365" placeholder="Mis. 14" class="w-full rounded border border-amber-300 bg-white px-2 py-1">
                        </div>
                        <div>
                            <label class="mb-0.5 block text-[10px] font-semibold text-amber-900">Tgl Jatuh Tempo</label>
                            <input type="date" name="due_date" x-model="salesDueDate" class="w-full rounded border border-amber-300 bg-white px-2 py-1">
                        </div>
                    </div>
                    <template x-for="(sp, idx) in splits" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <select :name="`payment_splits[${idx}][payment_method]`" x-model="sp.payment_method" required class="col-span-3 rounded border border-slate-300 px-2 py-1.5">
                                <option value="">-- Pilih Metode --</option>
                                <option value="CASH">Tunai</option>
                                <option value="BANK_TRANSFER">Transfer Bank</option>
                                <option value="QRIS">QRIS</option>
                                <option value="RECEIVABLE_AR">Tempo / Piutang (Korporat)</option>
                            </select>
                            <select :name="`payment_splits[${idx}][account_id]`" x-model="sp.account_id" class="col-span-4 rounded border border-slate-300 px-2 py-1.5">
                                <option value="">-- Pilih Akun --</option>
                                @foreach ($cashAccounts as $acct)
                                    <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                                @endforeach
                            </select>
                            <input type="number" :name="`payment_splits[${idx}][amount]`" x-model.number="sp.amount" placeholder="0" min="0" class="col-span-4 rounded border border-slate-300 px-2.5 py-1.5">
                            <button type="button" x-show="splits.length > 1" @click="splits.splice(idx, 1)" class="col-span-1 cursor-pointer text-rose-600 font-bold">✕</button>
                        </div>
                    </template>
                    <div class="text-[11px]" :class="Math.round(splitsTotal) === Math.round(netPayable) ? 'text-emerald-700 font-semibold' : 'text-rose-600 font-semibold'">
                        Total Split: <span x-text="fmt(splitsTotal)"></span> / Sisa Tagihan: <span x-text="fmt(netPayable)"></span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" @click="showNew = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" name="submit_action" value="save_new" class="cursor-pointer rounded-lg bg-slate-800 px-4 py-2 font-semibold text-white">Simpan &amp; Baru</button>
                    <button type="submit" name="submit_action" value="save" class="cursor-pointer rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Simpan Faktur</button>
                </div>
            </form>
        </div>
    </div>
    {{-- Modal Pembayaran Piutang (AR) --}}
    <div x-show="payModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.outside="payModal = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl text-xs">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-sm font-bold text-slate-900">Pembayaran Piutang <span class="font-mono text-brand-700" x-text="payInvoiceNo"></span></h2>
                <button @click="payModal = false" type="button" class="cursor-pointer text-slate-500 hover:text-slate-800">✕</button>
            </div>
            <form method="POST" :action="payUrl" class="space-y-3">
                @csrf
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Nominal Bayar (Rp) *</label>
                    <input type="number" name="amount" x-model.number="payAmount" min="1" required class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono font-bold">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Metode Pembayaran *</label>
                    <select name="payment_method" x-model="payMethod" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Metode --</option>
                        <option value="CASH">Tunai</option>
                        <option value="BANK_TRANSFER">Transfer Bank</option>
                        <option value="QRIS">QRIS</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Akun Penerima *</label>
                    <select name="account_id" x-model="payAccountId" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        <option value="">-- Pilih Akun --</option>
                        @foreach ($cashAccounts as $acct)
                            <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Catatan (Opsional)</label>
                    <input type="text" name="notes" x-model="payNotes" placeholder="No. referensi transfer / keterangan..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <button type="button" @click="payModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 font-semibold text-white">Konfirmasi Bayar</button>
                </div>
            </form>
        </div>
    </div>
    {{-- Modal Terpisah: Tambah Pelanggan Baru --}}
    <div x-show="quickCustOpen" style="display:none;" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/70 p-4 overflow-y-auto"
         @keydown.escape.window.stop="quickCustOpen = false">
        <div @click.outside="quickCustOpen = false" class="my-auto w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Pelanggan Baru</h3>
                <button type="button" @click="quickCustOpen = false; quickCustError = ''" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Nama Lengkap / PT *</label>
                    <input type="text" x-model="quickCust.full_name" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">No. HP / WA *</label>
                    <input type="text" x-model="quickCust.phone" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Alamat (opsional)</label>
                    <input type="text" x-model="quickCust.address" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" x-model="quickCust.is_corporate" class="rounded border-slate-300">
                    <span>Akun Korporat (boleh tempo/AR)</span>
                </label>
            </div>
            <div x-show="quickCustError" style="display:none;" x-text="quickCustError" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700"></div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                <button type="button" @click="quickCustOpen = false; quickCustError = ''" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="button" @click="saveQuickCustomer()" :disabled="quickCustSaving"
                        class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 font-semibold text-white disabled:opacity-50"
                        x-text="quickCustSaving ? 'Menyimpan...' : 'Simpan Pelanggan'"></button>
            </div>
        </div>
    </div>

    {{-- Modal Retur Penjualan Parsial --}}
    <div x-show="retModal" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="retModal = false" class="my-auto w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Retur Penjualan Parsial — <span class="font-mono" x-text="retInvoiceNo"></span></h3>
                <button type="button" @click="retModal = false" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <form method="POST" :action="'{{ url('/penjualan') }}/' + retInvoiceId + '/return'" class="space-y-3">
                @csrf
                <div class="space-y-2 rounded-lg border border-slate-200 p-3">
                    <div class="font-semibold text-slate-700">Pilih Qty Barang / Jasa yang Diretur</div>
                    <template x-for="(it, idx) in retItems" :key="it.id">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex-1 truncate" x-text="it.name + ' (maks ' + it.max + ')'"></div>
                            <input type="hidden" :name="`items[${idx}][sales_invoice_item_id]`" :value="it.id">
                            <input type="number" :name="`items[${idx}][quantity]`" x-model.number="it.qty" min="0" :max="it.max" class="w-20 rounded border border-slate-300 px-2 py-1 text-right">
                        </div>
                    </template>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Metode Pengembalian</label>
                        <select name="refund_method" x-model="retRefundMethod" class="w-full rounded-lg border border-slate-300 px-2 py-2">
                            <option value="CASH">Refund Tunai</option>
                            <option value="BANK_TRANSFER">Refund Transfer</option>
                            <option value="QRIS">Refund QRIS</option>
                            <option value="REDUCE_AR">Potong Piutang (AR)</option>
                        </select>
                    </div>
                    <div x-show="retRefundMethod !== 'REDUCE_AR'">
                        <label class="mb-1 block font-semibold text-slate-700">Akun Kas / Bank Refund</label>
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
                    <input type="text" name="reason" x-model="retReason" required placeholder="Mis. Tukar ukuran / barang cacat..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                    <button type="button" @click="retModal = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Batal</button>
                    <button type="submit" class="cursor-pointer rounded-lg bg-purple-600 hover:bg-purple-700 px-4 py-2 font-semibold text-white">Simpan Retur</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
