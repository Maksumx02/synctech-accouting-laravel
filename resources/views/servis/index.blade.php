@extends('layouts.app')

@section('title', 'Daftar Tanda Terima (Servis)')
@section('subtitle', 'Daftar unit servis aktif beserta pengecekan awal, estimasi & QR pelacakan')

@section('content')
<div x-data="{
    showNew: {{ $openNew ? 'true' : 'false' }},
    unitLeft: null,
    directOrder: false,
    orderItemId: '',
    orderPartName: '',
    orderPartQty: 1,
    spareparts: @js($spareparts->map(fn($s) => [
        'id' => $s->id,
        'name' => $s->standardized_name,
        'stock' => (int) $s->stock_available,
        'price' => (float) $s->default_sell_price,
    ])->values()),
    onOrderItemChange() {
        const found = this.spareparts.find(s => s.id === this.orderItemId);
        if (found) {
            this.orderPartName = found.name;
        }
    },
    durValue: '',
    durUnit: '',
    estMode: 'global',
    estGlobal: '',
    estServiceFee: '',
    estPartCost: '',
    deviceId: '',
    nextDeviceCode: @js($previewDeviceCode),
    customers: @js($customers->map(fn($c) => ['id' => $c->id, 'customer_code' => $c->customer_code, 'full_name' => $c->full_name, 'phone' => $c->phone, 'is_corporate' => (bool) $c->is_corporate])->values()),
    customerId: '',
    quickCustOpen: false,
    quickCustSaving: false,
    quickCustError: '',
    quickCust: { full_name: '', phone: '', address: '', is_corporate: false },
    quickDevOpen: false,
    quickDevSaving: false,
    quickDevError: '',
    quickDevNotice: '',
    quickDev: { device_type_id: '', brand_id: '', device_model: '', serial_number: '', asset_label: '' },
    devices: @js($devices->map(fn($d) => [
        'id' => $d->id,
        'device_code' => $d->device_code,
        'customer_id' => $d->customer_id,
        'brand_id' => $d->brand_id,
        'brand_name' => $d->brand?->name ?? '',
        'device_type_id' => $d->device_type_id,
        'device_type_name' => $d->deviceType?->name ?? '',
        'device_model' => $d->device_model,
        'serial_number' => $d->serial_number ?? '',
        'asset_label' => $d->asset_label ?? '',
        'label' => $d->device_code . ' — ' . ($d->brand?->name ?? '') . ' ' . $d->device_model . ($d->asset_label ? ' (' . $d->asset_label . ')' : ''),
    ])->values()),
    get selectedCustomer() {
        return this.customers.find(c => c.id === this.customerId) || null;
    },
    get selectedCustomerCode() {
        return this.selectedCustomer ? this.selectedCustomer.customer_code : '';
    },
    get filteredDevices() {
        if (!this.customerId) return [];
        return this.devices.filter(d => d.customer_id === this.customerId);
    },
    get selectedDevice() {
        return this.devices.find(d => d.id === this.deviceId) || null;
    },
    get selectedDeviceCode() {
        return this.selectedDevice ? this.selectedDevice.device_code : '';
    },
    onCustomerChange() {
        this.quickDevNotice = '';
        if (this.deviceId && !this.filteredDevices.some(d => d.id === this.deviceId)) {
            this.deviceId = '';
        }
    },
    openQuickDevice() {
        this.quickDevError = '';
        if (!this.customerId) {
            this.quickDevNotice = 'Pilih atau tambah Pelanggan terlebih dahulu sebelum mendaftarkan barang baru.';
            return;
        }
        this.quickDevNotice = '';
        this.quickDev = { device_type_id: '', brand_id: '', device_model: '', serial_number: '', asset_label: '' };
        this.quickDevOpen = true;
    },
    get durPreview() {
        const v = Number(this.durValue || 0);
        if (v <= 0 || !this.durUnit) return '-';
        if (this.durUnit === 'Hari' && v % 7 === 0) return (v / 7) + ' Minggu';
        if (this.durUnit === 'Minggu' && v % 4 === 0) return (v / 4) + ' Bulan';
        return v + ' ' + this.durUnit;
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
            this.$nextTick(() => {
                this.customerId = data.id;
                this.deviceId = '';
                this.quickDevNotice = '';
            });
            this.quickCust = { full_name: '', phone: '', address: '', is_corporate: false };
            this.quickCustOpen = false;
        } catch (e) {
            this.quickCustError = 'Terjadi kesalahan jaringan saat menyimpan pelanggan.';
        } finally {
            this.quickCustSaving = false;
        }
    },
    async saveQuickDevice() {
        this.quickDevError = '';
        if (!this.customerId) {
            this.quickDevError = 'Pelanggan belum dipilih.';
            return;
        }
        if (!this.quickDev.device_type_id || !this.quickDev.brand_id || !this.quickDev.device_model.trim()) {
            this.quickDevError = 'Jenis Perangkat, Merk, dan Model / Seri wajib diisi.';
            return;
        }
        this.quickDevSaving = true;
        try {
            const res = await fetch('{{ route('contacts.devices.store') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify({
                    customer_id: this.customerId,
                    device_code: this.nextDeviceCode,
                    device_type_id: this.quickDev.device_type_id,
                    brand_id: this.quickDev.brand_id,
                    device_model: this.quickDev.device_model.trim(),
                    serial_number: this.quickDev.serial_number.trim() || null,
                    asset_label: this.quickDev.asset_label.trim() || null,
                }),
            });
            const data = await res.json();
            if (!res.ok) {
                const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                this.quickDevError = firstErr || data.message || 'Gagal menyimpan barang baru.';
                return;
            }
            this.devices.push(data);
            this.$nextTick(() => { this.deviceId = data.id; });
            if (data.next_device_code) this.nextDeviceCode = data.next_device_code;
            this.quickDev = { device_type_id: '', brand_id: '', device_model: '', serial_number: '', asset_label: '' };
            this.quickDevOpen = false;
        } catch (e) {
            this.quickDevError = 'Terjadi kesalahan jaringan saat menyimpan barang.';
        } finally {
            this.quickDevSaving = false;
        }
    }
}">
    <x-list-toolbar
        new-label="Tanda Terima Baru"
        new-click="showNew = true"
        :show-design="true"
        :search-value="$q"
        search-placeholder="Cari no. tiket, pelanggan, model, QR..."
        :action-url="route('servis.index')"
    >
        <a href="{{ route('servis.history') }}" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700">History</a>
    </x-list-toolbar>

    {{-- Tabel Daftar Servis Aktif --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr>
                        <th class="px-4 py-3">No. Tanda Terima</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3">Unit / Perangkat</th>
                        <th class="px-4 py-3">Keluhan / Estimasi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($tickets as $t)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-2">
                                    <img src="{{ route('qr.svg', ['code' => $t->receipt_qr_code ?: $t->ticket_number]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <div>
                                        <div class="font-mono font-bold text-slate-900">{{ $t->ticket_number }}</div>
                                        <div class="text-[10px] font-mono text-slate-500">{{ $t->device?->device_code }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-semibold text-slate-900">{{ $t->customer?->full_name }}</div>
                                <div class="text-slate-500">{{ $t->customer?->phone }}</div>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-medium text-slate-900">{{ $t->brand?->name }} {{ $t->device_model }}</div>
                                <div class="text-[10px] text-slate-500">
                                    {{ $t->deviceType?->name ?? 'Perangkat' }}
                                    @if (!$t->unit_left_at_shop)
                                        <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 font-semibold text-amber-800">Indent Part</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-2.5 max-w-xs">
                                <div class="truncate text-slate-800">{{ $t->initial_complaint }}</div>
                                <div class="text-[10px] text-slate-500">
                                    {{ $t->estimated_duration ?? '-' }} • Est: {{ \App\Support\Money::formatRp((float)$t->estimated_service_fee + (float)$t->estimated_part_cost) }}
                                </div>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="rounded-full px-2.5 py-0.5 font-semibold {{ $t->status->badgeClass() }}">{{ $t->status->adminLabel() }}</span>
                                @if ($t->technician)
                                    <div class="text-[10px] text-slate-500 mt-0.5">{{ $t->technician->full_name }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap space-x-2">
                                @if ($t->status->value === 'SELESAI' && \App\Services\RbacPolicy::canCreateInvoice(auth()->user()->role))
                                    <a href="{{ route('sales.index', ['new' => 1, 'ticket_id' => $t->id]) }}" class="inline-flex items-center rounded-md bg-emerald-600 hover:bg-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-white">Bayar</a>
                                @endif
                                <a href="{{ route('servis.show', $t->id) }}" class="font-semibold text-blue-600 hover:underline">Detail</a>
                                <a href="{{ route('servis.pdf', $t->id) }}" target="_blank" class="font-semibold text-slate-600 hover:underline">PDF</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada tanda terima servis aktif.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-4 py-2">{{ $tickets->links() }}</div>
    </div>

    {{-- Modal Tanda Terima Baru --}}
    <div x-show="showNew" style="display:none;" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 overflow-y-auto">
        <div @click.outside="if (!quickCustOpen && !quickDevOpen) showNew = false" class="my-auto w-full max-w-3xl rounded-2xl bg-white p-6 shadow-2xl max-h-[92vh] overflow-y-auto">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3">
                <h2 class="text-base font-bold text-slate-900">Tanda Terima Barang (Servis) Baru</h2>
                <button @click="showNew = false" type="button" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>

            <form method="POST" action="{{ route('servis.store') }}" class="space-y-4 text-xs">
                @csrf

                {{-- ID Auto Generate Terkunci + Mini QR --}}
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="flex items-center gap-3 max-w-sm">
                        <img src="{{ route('qr.svg', ['code' => $previewTicketNo]) }}" alt="QR" class="h-12 w-12 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        <div class="flex-1">
                            <label class="block text-[10px] font-semibold uppercase text-slate-500">No. Tanda Terima (Terkunci)</label>
                            <input type="text" name="ticket_number" value="{{ $previewTicketNo }}" readonly
                                   class="mt-0.5 w-full rounded border border-slate-300 bg-slate-100 px-2 py-1 font-mono font-bold text-slate-700">
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="font-semibold text-slate-700">Pelanggan *</label>
                            <button type="button" @click="quickCustOpen = true; quickCustError = ''"
                                    class="cursor-pointer rounded bg-brand-50 hover:bg-brand-100 px-2 py-0.5 text-[11px] font-semibold text-brand-700 border border-brand-200 transition">
                                + Pelanggan Baru
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <img x-show="selectedCustomerCode" :src="selectedCustomerCode ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedCustomerCode) : null" alt="QR Pelanggan" class="h-10 w-10 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                            <select name="customer_id" x-model="customerId" @change="onCustomerChange()" required class="flex-1 min-w-0 rounded-lg border border-slate-300 px-3 py-2">
                                <option value="">-- Pilih Pelanggan --</option>
                                <template x-for="c in customers" :key="c.id">
                                    <option :value="c.id" :selected="c.id === customerId" x-text="c.full_name + ' (' + c.customer_code + ')'"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="font-semibold text-slate-700">Barang / Unit *</label>
                            <button type="button" @click="openQuickDevice()"
                                    class="cursor-pointer rounded bg-emerald-50 hover:bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 border border-emerald-200 transition">
                                + Barang Baru
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <img x-show="selectedDeviceCode" :src="selectedDeviceCode ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(selectedDeviceCode) : null" alt="QR Unit" class="h-10 w-10 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                            <select name="device_id" x-model="deviceId" required class="flex-1 min-w-0 rounded-lg border border-slate-300 px-3 py-2">
                                <option value="" x-text="customerId ? (filteredDevices.length ? '-- Pilih Barang Pelanggan --' : '-- Belum ada barang, klik + Barang Baru --') : '-- Pilih Pelanggan dulu --'"></option>
                                <template x-for="d in filteredDevices" :key="d.id">
                                    <option :value="d.id" :selected="d.id === deviceId" x-text="d.label"></option>
                                </template>
                            </select>
                        </div>
                        <div x-show="quickDevNotice" style="display:none;" x-text="quickDevNotice" class="mt-1.5 text-[11px] font-semibold text-amber-700"></div>
                        <div x-show="selectedDevice" style="display:none;" class="mt-1.5 rounded bg-slate-50 border border-slate-200 px-2.5 py-1.5 text-[11px] text-slate-700">
                            <span x-text="(selectedDevice?.device_type_name || 'Perangkat') + ' • ' + (selectedDevice?.brand_name || '') + ' ' + (selectedDevice?.device_model || '')"></span>
                            <span x-show="selectedDevice?.serial_number" class="font-mono text-slate-500" x-text="' • SN: ' + (selectedDevice?.serial_number || '')"></span>
                        </div>
                    </div>
                </div>

                {{-- Status Penitipan Unit & Order Part Langsung --}}
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 space-y-2.5">
                    <label class="block font-semibold text-amber-950">Apakah unit ditinggal di toko? *</label>
                    <div class="flex flex-wrap gap-4">
                        <label class="flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="unit_left_at_shop" value="1" required @change="unitLeft = true">
                            <span>Ya, unit ditinggal (masuk antrean teknisi)</span>
                        </label>
                        <label class="flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="unit_left_at_shop" value="0" required @change="unitLeft = false; directOrder = true">
                            <span>Tidak, dibawa pulang (Order Indent Part + DP)</span>
                        </label>
                    </div>

                    <label class="flex items-center gap-2 border-t border-amber-200/80 pt-2 cursor-pointer font-medium text-amber-950">
                        <input type="checkbox" name="direct_part_order" value="1" x-model="directOrder" class="rounded border-amber-400">
                        <span>Langsung ajukan Order Part sekarang (kerusakan sudah jelas, mis. LCD pecah / Keyboard / Baterai)</span>
                    </label>

                    <div x-show="directOrder" style="display:none;" class="rounded-lg border border-amber-300 bg-white p-3 space-y-2.5">
                        <div class="text-[11px] font-bold text-amber-900">Order Part Langsung (Masuk Antrean Pembelian / PO)</div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                            <div class="sm:col-span-4">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Pilih dari Katalog Sparepart (Opsional)</label>
                                <select name="indent_part_item_id" x-model="orderItemId" @change="onOrderItemChange()" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5">
                                    <option value="">-- Ketik Manual Part Baru --</option>
                                    <template x-for="sp in spareparts" :key="sp.id">
                                        <option :value="sp.id" x-text="sp.name + ' (Stok: ' + sp.stock + ')'"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="sm:col-span-4">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Nama / Spesifikasi Part yang Di-Order *</label>
                                <input type="text" name="indent_part_name" x-model="orderPartName" :required="directOrder"
                                       placeholder="Mis. LCD 14 Slim 30 Pin Asus X441"
                                       class="w-full rounded-lg border border-amber-300 bg-white px-2.5 py-1.5">
                            </div>
                            <div class="sm:col-span-1">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Qty *</label>
                                <input type="number" name="indent_part_qty" x-model="orderPartQty" min="1" :required="directOrder"
                                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="mb-0.5 block text-[10px] font-semibold text-slate-600">Pembebanan Biaya</label>
                                <select name="cost_bearer" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5">
                                    <option value="">-- Default (Pelanggan) --</option>
                                    @foreach (\App\Enums\PartCostBearer::cases() as $cb)
                                        <option value="{{ $cb->value }}">{{ $cb->shortLabel() }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-500">Order ini langsung masuk ke menu <strong>Pembelian → Permintaan Part &amp; PO</strong> dengan status <em>Terkonfirmasi Pelanggan</em> tanpa perlu menunggu diagnosa teknisi.</p>
                    </div>
                </div>

                {{-- Kelengkapan Dasar --}}
                <div>
                    <label class="mb-1.5 block font-semibold text-slate-700">Kelengkapan (Ceklis + Tambahan Manual)</label>
                    <div class="flex flex-wrap gap-3 mb-2">
                        @foreach (['Charger / Adaptor', 'Tas / Sleeve', 'AC Cord', 'Kabel Data / USB', 'Tinta / Cartridge', 'Remote'] as $acc)
                            <label class="flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" name="accessories_checklist[]" value="{{ $acc }}" class="rounded border-slate-300">
                                <span>{{ $acc }}</span>
                            </label>
                        @endforeach
                    </div>
                    <input type="text" name="accessories_manual" placeholder="Kelengkapan lain (tulis manual jika ada)..."
                           class="w-full rounded-lg border border-slate-300 px-3 py-1.5">
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Keluhan Awal *</label>
                        <textarea name="initial_complaint" rows="2" required placeholder="Contoh: Mati total, keyboard error, LCD pecah..."
                                  class="w-full rounded-lg border border-slate-300 px-3 py-2"></textarea>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Pengecekan Awal / Kondisi Fisik</label>
                        <textarea name="physical_condition_notes" rows="2" placeholder="Lecet casing, baut kurang, segel utuh..."
                                  class="w-full rounded-lg border border-slate-300 px-3 py-2"></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Estimasi Pengerjaan</label>
                        <div class="flex rounded-lg border border-slate-300 bg-white overflow-hidden focus-within:border-brand-500 focus-within:ring-2 focus-within:ring-brand-500/20">
                            <input type="number" name="duration_value" x-model="durValue" min="1" class="w-1/2 border-0 px-3 py-2 focus:outline-none">
                            <select name="duration_unit" x-model="durUnit" class="w-1/2 border-0 border-l border-slate-200 bg-slate-50 px-2 py-2 focus:outline-none">
                                <option value=""></option>
                                <option value="Jam">Jam</option>
                                <option value="Hari">Hari</option>
                                <option value="Minggu">Minggu</option>
                                <option value="Bulan">Bulan</option>
                            </select>
                        </div>
                        <div x-show="Number(durValue) > 0 && durUnit" style="display:none;" class="mt-0.5 text-[10px] text-slate-500">Auto-convert: <strong x-text="durPreview"></strong></div>
                    </div>

                    <div class="sm:col-span-2">
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="font-semibold text-slate-700">Estimasi Biaya (Rp)</label>
                            <div class="inline-flex rounded-md bg-slate-200 p-0.5 text-[10px] font-semibold">
                                <button type="button" @click="estMode = 'global'" :class="estMode === 'global' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'" class="cursor-pointer rounded px-2 py-0.5">Global</button>
                                <button type="button" @click="estMode = 'terinci'" :class="estMode === 'terinci' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'" class="cursor-pointer rounded px-2 py-0.5">Terinci</button>
                            </div>
                        </div>
                        <input type="hidden" name="estimated_service_fee" :value="estMode === 'global' ? estGlobal : estServiceFee">
                        <input type="hidden" name="estimated_part_cost" :value="estMode === 'global' ? '' : estPartCost">

                        <div x-show="estMode === 'global'">
                            <input type="number" x-model="estGlobal" placeholder="0" min="0" step="1000"
                                   class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </div>
                        <div x-show="estMode === 'terinci'" style="display:none;" class="grid grid-cols-2 gap-2">
                            <div>
                                <input type="number" x-model="estServiceFee" placeholder="Jasa (Rp)" min="0" step="1000"
                                       class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                            <div>
                                <input type="number" x-model="estPartCost" placeholder="Part (Rp)" min="0" step="1000"
                                       class="w-full rounded-lg border border-slate-300 px-3 py-2">
                            </div>
                            <div x-show="Number(estServiceFee || 0) + Number(estPartCost || 0) > 0" class="col-span-2 text-right text-[10px] text-slate-600">
                                Total Estimasi: <strong x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(Number(estServiceFee || 0) + Number(estPartCost || 0))"></strong>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- DP Awal Opsional --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                    <div>
                        <label class="mb-1 block font-semibold text-emerald-950">Uang Muka / DP Awal (Opsional)</label>
                        <input type="number" name="initial_dp_amount" value="" placeholder="0" min="0" step="1000"
                               class="w-full rounded-lg border border-emerald-300 bg-white px-3 py-1.5">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-emerald-950">Metode DP</label>
                        <select name="initial_dp_method" class="w-full rounded-lg border border-emerald-300 bg-white px-2 py-1.5">
                            <option value="">-- Pilih Metode --</option>
                            <option value="CASH">Tunai</option>
                            <option value="BANK_TRANSFER">Transfer Bank</option>
                            <option value="QRIS">QRIS</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-emerald-950">Akun Penerima</label>
                        <select name="initial_dp_account_id" class="w-full rounded-lg border border-emerald-300 bg-white px-2 py-1.5">
                            <option value="">-- Pilih Akun --</option>
                            @foreach ($cashAccounts as $acct)
                                <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" @click="showNew = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" name="submit_action" value="save_new" class="cursor-pointer rounded-lg bg-slate-800 px-4 py-2 font-semibold text-white hover:bg-slate-900">Simpan &amp; Baru</button>
                    <button type="submit" name="submit_action" value="save_close" class="cursor-pointer rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Simpan &amp; Tutup</button>
                    <button type="submit" name="submit_action" value="save" class="cursor-pointer rounded-lg bg-brand-600 px-4 py-2 font-semibold text-white hover:bg-brand-700">Simpan</button>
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

    {{-- Modal Terpisah: Tambah Barang / Unit Baru --}}
    <div x-show="quickDevOpen" style="display:none;" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/70 p-4 overflow-y-auto"
         @keydown.escape.window="quickDevOpen = false">
        <div @click.outside="quickDevOpen = false" class="my-auto w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl text-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                <h3 class="text-base font-bold text-slate-900">Tambah Barang / Unit Baru</h3>
                <button type="button" @click="quickDevOpen = false" class="cursor-pointer text-slate-500 hover:text-slate-900">✕</button>
            </div>

            <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                <img x-show="nextDeviceCode" :src="nextDeviceCode ? '{{ route('qr.svg') }}?code=' + encodeURIComponent(nextDeviceCode) : null" alt="QR Unit" class="h-12 w-12 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                <div class="min-w-0">
                    <div class="text-[10px] font-semibold uppercase text-slate-500">ID Stiker Unit (Otomatis &amp; Terkunci)</div>
                    <div class="font-mono font-bold text-slate-800" x-text="nextDeviceCode"></div>
                    <div class="text-[11px] text-slate-600 truncate" x-text="'Pemilik: ' + (selectedCustomer?.full_name || '-')"></div>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Jenis Perangkat *</label>
                    <select x-model="quickDev.device_type_id" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2">
                        <option value="">-- Pilih Jenis --</option>
                        @foreach ($deviceTypes as $dt)
                            <option value="{{ $dt->id }}">{{ $dt->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Merk *</label>
                    <select x-model="quickDev.brand_id" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2">
                        <option value="">-- Pilih Merk --</option>
                        @foreach ($brands as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block font-semibold text-slate-700">Model / Seri *</label>
                    <input type="text" x-model="quickDev.device_model" placeholder="ThinkPad T14 / Asus X441" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Serial Number</label>
                    <input type="text" x-model="quickDev.serial_number" placeholder="Opsional" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
                <div>
                    <label class="mb-1 block font-semibold text-slate-700">Label Aset / Kode Unit</label>
                    <input type="text" x-model="quickDev.asset_label" placeholder="Opsional, mis. PC-HRD-01" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </div>
            </div>

            <div x-show="quickDevError" style="display:none;" x-text="quickDevError" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-semibold text-rose-700"></div>

            <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                <button type="button" @click="quickDevOpen = false" class="cursor-pointer rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                <button type="button" @click="saveQuickDevice()" :disabled="quickDevSaving"
                        class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 font-semibold text-white disabled:opacity-50"
                        x-text="quickDevSaving ? 'Menyimpan...' : 'Simpan Barang Baru'"></button>
            </div>
        </div>
    </div>
</div>
@endsection
