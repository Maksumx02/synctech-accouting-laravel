@extends('layouts.app')

@section('title', 'Pelanggan & Pemasok')
@section('subtitle', 'Satu kategori terpadu dengan dukungan peran ganda (Pemasok ↔ Pelanggan) & riwayat perangkat DEV-...')

@section('content')
<div x-data="{ tab: '{{ $tab }}' }">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex rounded-lg bg-slate-200 p-1 text-xs font-semibold">
            <button type="button" @click="tab='customers'" :class="tab==='customers' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Pelanggan ({{ $customers->count() }})</button>
            <button type="button" @click="tab='suppliers'" :class="tab==='suppliers' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Pemasok ({{ $suppliers->count() }})</button>
            <button type="button" @click="tab='devices'" :class="tab==='devices' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Perangkat DEV-... ({{ $devices->count() }})</button>
        </div>
        <form method="GET" class="flex gap-2">
            <input type="hidden" name="tab" :value="tab">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari nama, ID, telepon, SN..." class="w-56 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
            <button type="submit" class="cursor-pointer rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white">Cari</button>
        </form>
    </div>

    {{-- Tab Pelanggan --}}
    <div x-show="tab==='customers'" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('contacts.customers.store') }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs text-xs space-y-2.5">
                @csrf
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">+ Pelanggan Baru</h3>
                    <div class="flex items-center gap-2">
                        <img src="{{ route('qr.svg', ['code' => $previewCustomerCode]) }}" alt="QR" class="h-8 w-8 border rounded p-0.5">
                        <input type="text" name="customer_code" value="{{ $previewCustomerCode }}" readonly class="w-36 rounded border bg-slate-100 px-2 py-1 font-mono font-bold text-[11px]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="full_name" required placeholder="Nama Lengkap / PT *" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="phone" required placeholder="No. HP *" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="address" placeholder="Alamat" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="number" name="credit_limit" value="" min="0" placeholder="Limit Kredit (opsional)" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="number" name="default_payment_terms_days" value="" min="0" max="365" placeholder="Tempo Default (Hari, mis. 14)" class="col-span-2 rounded border border-slate-300 px-2.5 py-1.5">
                </div>
                <div class="flex items-center justify-between">
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="is_corporate" value="1"> Akun Korporat (boleh tempo/AR)</label>
                    <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-3 py-1.5 font-semibold text-white">Simpan Pelanggan</button>
                </div>
            </form>

            <form method="POST" action="{{ route('contacts.customers.from-supplier') }}" class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs space-y-2.5">
                @csrf
                <h3 class="text-sm font-bold text-slate-900">Tambahkan Pelanggan dari Pemasok</h3>
                <p class="text-slate-500">Pilih pemasok yang juga membeli servis/barang agar terhubung sebagai peran ganda.</p>
                <div class="grid grid-cols-2 gap-2">
                    <select name="supplier_id" required class="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                        <option value="">-- Pilih Pemasok --</option>
                        @foreach ($suppliers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->supplier_code }})</option>
                        @endforeach
                    </select>
                    <input type="number" name="credit_limit" value="" min="0" placeholder="Limit Kredit (opsional)" class="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                </div>
                <button type="submit" class="cursor-pointer rounded bg-slate-800 px-3 py-1.5 font-semibold text-white">Jadikan Pelanggan</button>
            </form>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">Pelanggan (QR &amp; ID)</th><th class="px-4 py-2.5">Telepon</th><th class="px-4 py-2.5">Tipe</th><th class="px-4 py-2.5">Relasi Pemasok</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($customers as $c)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2.5">
                                    <img src="{{ route('qr.svg', ['code' => $c->customer_code]) }}" alt="QR" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900">{{ $c->full_name }}</div>
                                        <div class="font-mono text-[11px] font-bold text-slate-500">{{ $c->customer_code }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2">{{ $c->phone }}</td>
                            <td class="px-4 py-2">{{ $c->is_corporate ? 'Korporat (Limit '.\App\Support\Money::formatRp($c->credit_limit).($c->default_payment_terms_days > 0 ? ', Net '.$c->default_payment_terms_days.' hr' : '').')' : 'Umum' }}</td>
                            <td class="px-4 py-2 font-mono text-[10px]">{{ $c->linkedSupplier?->supplier_code ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tab Pemasok --}}
    <div x-show="tab==='suppliers'" style="display:none;" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('contacts.suppliers.store') }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs text-xs space-y-2.5">
                @csrf
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">+ Pemasok Baru</h3>
                    <div class="flex items-center gap-2">
                        <img src="{{ route('qr.svg', ['code' => $previewSupplierCode]) }}" alt="QR" class="h-8 w-8 border rounded p-0.5">
                        <input type="text" name="supplier_code" value="{{ $previewSupplierCode }}" readonly class="w-36 rounded border bg-slate-100 px-2 py-1 font-mono font-bold text-[11px]">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="name" required placeholder="Nama Pemasok *" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="phone" placeholder="Telepon" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="address" placeholder="Alamat" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="bank_account" placeholder="Rekening Bank" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <select name="default_payment_method" class="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                        <option value="CREDIT_AP">Default: Tempo (Utang)</option>
                        <option value="CASH">Default: Tunai</option>
                        <option value="BANK_TRANSFER">Default: Transfer Bank</option>
                        <option value="QRIS">Default: QRIS</option>
                    </select>
                    <input type="number" name="default_payment_terms_days" value="14" min="0" max="365" placeholder="Lama Tempo (Hari)" class="rounded border border-slate-300 px-2.5 py-1.5">
                </div>
                <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-3 py-1.5 font-semibold text-white">Simpan Pemasok</button>
            </form>

            <form method="POST" action="{{ route('contacts.suppliers.from-customer') }}" class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs space-y-2.5">
                @csrf
                <h3 class="text-sm font-bold text-slate-900">Tambahkan Pemasok dari Pelanggan</h3>
                <p class="text-slate-500">Pilih pelanggan yang juga menyuplai barang agar terhubung sebagai peran ganda.</p>
                <div class="grid grid-cols-2 gap-2">
                    <select name="customer_id" required class="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                        <option value="">-- Pilih Pelanggan --</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->full_name }} ({{ $c->customer_code }})</option>
                        @endforeach
                    </select>
                    <input type="text" name="bank_account" placeholder="Rekening Supplier" class="rounded border border-slate-300 bg-white px-2.5 py-1.5">
                </div>
                <button type="submit" class="cursor-pointer rounded bg-slate-800 px-3 py-1.5 font-semibold text-white">Jadikan Pemasok</button>
            </form>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">Pemasok (QR &amp; ID)</th><th class="px-4 py-2.5">Telepon</th><th class="px-4 py-2.5">Syarat Bayar</th><th class="px-4 py-2.5">Rekening</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($suppliers as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2.5">
                                    <img src="{{ route('qr.svg', ['code' => $s->supplier_code]) }}" alt="QR" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900">{{ $s->name }}</div>
                                        <div class="font-mono text-[11px] font-bold text-slate-500">{{ $s->supplier_code }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2">{{ $s->phone ?: '-' }}</td>
                            <td class="px-4 py-2">
                                @if (($s->default_payment_method ?? 'CREDIT_AP') === 'CREDIT_AP')
                                    <span class="rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-[10px] font-bold text-amber-800">Tempo Net {{ $s->default_payment_terms_days ?? 14 }} Hari</span>
                                @else
                                    <span class="rounded bg-emerald-50 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold text-emerald-800">{{ $s->default_payment_method }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2">{{ $s->bank_account ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Tab Perangkat Terdaftar --}}
    <div x-show="tab==='devices'" style="display:none;" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr><th class="px-4 py-2.5">QR &amp; Kode Unit</th><th class="px-4 py-2.5">Perangkat</th><th class="px-4 py-2.5">Pemilik</th><th class="px-4 py-2.5">Riwayat Servis</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($devices as $d)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-2.5">
                                <img src="{{ route('qr.svg', ['code' => $d->device_code]) }}" alt="QR" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <div>
                                    <div class="font-mono font-bold">{{ $d->device_code }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $d->asset_label ?: $d->serial_number }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-2">{{ $d->brand?->name }} {{ $d->device_model }}</td>
                        <td class="px-4 py-2">{{ $d->customer?->full_name }}</td>
                        <td class="px-4 py-2">{{ $d->tickets->count() }}x servis</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
