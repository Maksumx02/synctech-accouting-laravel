@extends('layouts.app')

@php $isTechnician = auth()->user()->role === \App\Enums\UserRole::TEKNISI; @endphp

@section('title', $isTechnician ? 'Stok Sparepart Gudang' : 'Barang & Jasa')
@section('subtitle', $isTechnician ? 'Cek ketersediaan stok sparepart (hanya baca, tanpa harga beli/jual)' : 'Katalog 3 entitas (Barang Dagang, Jasa Servis, Operasional), Master Taksonomi & Stok Opname')

@section('content')
<div x-data="{ tab: '{{ $isTechnician ? 'dagang' : $tab }}' }">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        @if (!$isTechnician)
            <div class="flex flex-wrap rounded-lg bg-slate-200 p-1 text-xs font-semibold">
                <button type="button" @click="tab='dagang'" :class="tab==='dagang' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Barang Dagang ({{ $tradeItems->count() }})</button>
                <button type="button" @click="tab='jasa'" :class="tab==='jasa' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Jasa Servis ({{ $serviceItems->count() }})</button>
                <button type="button" @click="tab='operasional'" :class="tab==='operasional' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Operasional ({{ $operationalItems->count() }})</button>
                <button type="button" @click="tab='taxonomy'" :class="tab==='taxonomy' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Master Taksonomi</button>
                <button type="button" @click="tab='opname'" :class="tab==='opname' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Stok Opname</button>
            </div>
        @else
            <div class="text-xs font-semibold text-slate-600">Menampilkan {{ $tradeItems->count() }} item sparepart &amp; aksesoris</div>
        @endif
        <form method="GET" class="flex gap-2">
            <input type="hidden" name="tab" :value="tab">
            <input type="text" name="q" value="{{ $q }}" placeholder="Cari SKU atau nama barang..." class="w-56 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs">
            <button type="submit" class="cursor-pointer rounded-lg bg-slate-800 px-3 py-1.5 text-xs font-semibold text-white">Cari</button>
        </form>
    </div>

    @if ($canManageTaxonomy)
        <form x-show="tab==='dagang' || tab==='jasa' || tab==='operasional'" method="POST" action="{{ route('catalog.items.store') }}" class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-xs text-xs">
            @csrf
            <div class="mb-2 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">+ Tambah Barang / Jasa Baru</h3>
                <div class="flex items-center gap-2">
                    <img src="{{ route('qr.svg', ['code' => $previewSku]) }}" alt="QR" class="h-7 w-7 border rounded p-0.5">
                    <span class="font-mono text-[11px] font-bold text-slate-600">Auto SKU: {{ $previewSku }}</span>
                </div>
            </div>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-6">
                <select name="category_id" required class="rounded border border-slate-300 px-2 py-1.5 sm:col-span-2">
                    <option value="">-- Pilih Kategori --</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }} ({{ $cat->entity_type->value }})</option>
                    @endforeach
                </select>
                <select name="brand_id" class="rounded border border-slate-300 px-2 py-1.5">
                    <option value="">-- Pilih Merk (opsional) --</option>
                    @foreach ($brands as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="series_spec" required placeholder="Seri / Spek / Nama Jasa *" class="rounded border border-slate-300 px-2.5 py-1.5 sm:col-span-2">
                <input type="number" name="default_sell_price" value="" min="0" placeholder="Harga Jual (Rp)" class="rounded border border-slate-300 px-2.5 py-1.5">
            </div>
            <div class="mt-2 flex justify-end">
                <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-1.5 font-semibold text-white">Simpan Item</button>
            </div>
        </form>
    @endif

    {{-- Tab Barang Dagang --}}
    <div x-show="tab==='dagang'" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr>
                    <th class="px-4 py-2.5">QR &amp; SKU</th>
                    <th class="px-4 py-2.5">Nama Baku</th>
                    <th class="px-4 py-2.5 text-right">Stok (Avail/Res/OnHand)</th>
                    @if ($canViewHpp)
                        <th class="px-4 py-2.5 text-right">HPP Rata-rata</th>
                    @endif
                    @if (!$isTechnician)
                        <th class="px-4 py-2.5 text-right">Harga Jual</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($tradeItems as $i)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $i->sku]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <span class="font-mono font-bold">{{ $i->sku }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-2 font-semibold">{{ $i->standardized_name }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ $i->stock_available }} / {{ $i->stock_reserved }} / {{ $i->stock_on_hand }}</td>
                        @if ($canViewHpp)
                            <td class="px-4 py-2 text-right text-slate-600">{{ \App\Support\Money::formatRp($i->hpp_average) }}</td>
                        @endif
                        @if (!$isTechnician)
                            <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($i->default_sell_price) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Tab Jasa Servis --}}
    <div x-show="tab==='jasa'" style="display:none;" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr><th class="px-4 py-2.5">QR &amp; SKU</th><th class="px-4 py-2.5">Nama Jasa</th><th class="px-4 py-2.5 text-right">Tarif Default</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($serviceItems as $i)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $i->sku]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <span class="font-mono font-bold">{{ $i->sku }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-2 font-semibold">{{ $i->standardized_name }}</td>
                        <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($i->default_sell_price) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Tab Operasional --}}
    <div x-show="tab==='operasional'" style="display:none;" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr><th class="px-4 py-2.5">QR &amp; SKU</th><th class="px-4 py-2.5">Nama</th><th class="px-4 py-2.5">Subtipe</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($operationalItems as $i)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $i->sku]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <span class="font-mono font-bold">{{ $i->sku }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-2 font-semibold">{{ $i->standardized_name }}</td>
                        <td class="px-4 py-2">{{ $i->operational_subtype?->value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Tab Master Taksonomi --}}
    <div x-show="tab==='taxonomy'" style="display:none;" class="grid grid-cols-1 gap-4 lg:grid-cols-3 text-xs">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
            <h3 class="text-sm font-bold">Merk Terkunci</h3>
            @if ($canManageTaxonomy)
                <form method="POST" action="{{ route('catalog.brands.store') }}" class="flex gap-2">
                    @csrf
                    <input type="text" name="name" required placeholder="Tambah merk baru..." class="flex-1 rounded border border-slate-300 px-2 py-1">
                    <button type="submit" class="cursor-pointer rounded bg-blue-600 px-3 py-1 font-semibold text-white">+</button>
                </form>
            @endif
            <div class="flex flex-wrap gap-1.5">
                @foreach ($brands as $b)<span class="rounded bg-slate-100 px-2 py-1">{{ $b->name }}</span>@endforeach
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
            <h3 class="text-sm font-bold">Jenis Perangkat</h3>
            @if ($canManageTaxonomy)
                <form method="POST" action="{{ route('catalog.device-types.store') }}" class="flex gap-2">
                    @csrf
                    <input type="text" name="name" required placeholder="Mis. Monitor / All-in-One..." class="flex-1 rounded border border-slate-300 px-2 py-1">
                    <button type="submit" class="cursor-pointer rounded bg-blue-600 px-3 py-1 font-semibold text-white">+</button>
                </form>
            @endif
            <div class="flex flex-wrap gap-1.5">
                @foreach ($deviceTypes as $dt)<span class="rounded bg-slate-100 px-2 py-1">{{ $dt->name }}</span>@endforeach
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
            <h3 class="text-sm font-bold">Kategori Barang/Jasa</h3>
            @if ($canManageTaxonomy)
                <form method="POST" action="{{ route('catalog.categories.store') }}" class="space-y-1.5">
                    @csrf
                    <input type="text" name="name" required placeholder="Nama kategori..." class="w-full rounded border border-slate-300 px-2 py-1">
                    <select name="entity_type" required class="w-full rounded border border-slate-300 px-2 py-1">
                        <option value="">-- Pilih Entitas --</option>
                        <option value="BARANG_DAGANG">BARANG_DAGANG</option>
                        <option value="BARANG_SERVIS">BARANG_SERVIS</option>
                        <option value="BARANG_OPERASIONAL">BARANG_OPERASIONAL</option>
                    </select>
                    <button type="submit" class="cursor-pointer rounded bg-blue-600 px-3 py-1 font-semibold text-white">Tambah Kategori</button>
                </form>
            @endif
            <div class="space-y-1">
                @foreach ($categories as $cat)
                    <div class="flex justify-between text-[11px]"><span>{{ $cat->name }}</span><span class="text-slate-400">{{ $cat->entity_type->value }}</span></div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Tab Stok Opname --}}
    <div x-show="tab==='opname'" style="display:none;" class="space-y-4 text-xs">
        <form method="POST" action="{{ route('catalog.opnames.store') }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            @csrf
            <h3 class="text-sm font-bold mb-2">Buat Sesi Stok Opname</h3>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                <select name="lines[0][item_id]" required class="sm:col-span-2 rounded border border-slate-300 px-2 py-1.5">
                    <option value="">-- Pilih Barang --</option>
                    @foreach ($tradeItems as $ti)
                        <option value="{{ $ti->id }}">{{ $ti->standardized_name }} (Sistem: {{ $ti->stock_on_hand }})</option>
                    @endforeach
                </select>
                <input type="number" name="lines[0][physical_qty]" required min="0" placeholder="Qty Fisik" class="rounded border border-slate-300 px-2 py-1.5">
                <button type="submit" class="cursor-pointer rounded bg-slate-900 px-3 py-1.5 font-semibold text-white">Ajukan Opname</button>
            </div>
        </form>

        <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">No. Opname</th><th class="px-4 py-2.5">Baris</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($opnames as $op)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold">{{ $op->opname_number }}</td>
                            <td class="px-4 py-2">{{ $op->lines->count() }} item</td>
                            <td class="px-4 py-2">{{ $op->status->value }}</td>
                            <td class="px-4 py-2 text-right">
                                @if ($op->status->value !== 'APPROVED' && $canApproveOpname)
                                    <form method="POST" action="{{ route('catalog.opnames.approve', $op->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white">ACC Manager</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada sesi stok opname.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
