@extends('layouts.app')

@section('title', 'Pengingat Servis Proaktif')
@section('subtitle', 'Pemantauan 3-kategori SLA bengkel: Terlambat, Belum Diambil (>7 hari), dan Belum Digarap')

@section('content')
    <div class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4">
            <div class="text-xs font-semibold text-rose-700">Terlambat Melewati Tenggat</div>
            <div class="mt-1 text-2xl font-bold text-rose-900">{{ $summary['terlambat_count'] }}</div>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <div class="text-xs font-semibold text-amber-700">Belum Diambil (&gt; 7 Hari)</div>
            <div class="mt-1 text-2xl font-bold text-amber-900">{{ $summary['belum_diambil_count'] }}</div>
        </div>
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4">
            <div class="text-xs font-semibold text-blue-700">Belum Digarap (MASUK)</div>
            <div class="mt-1 text-2xl font-bold text-blue-900">{{ $summary['belum_digarap_count'] }}</div>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3">No. Tiket &amp; Perangkat</th>
                    <th class="px-4 py-3">Pelanggan</th>
                    <th class="px-4 py-3">Keterangan</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($summary['items'] as $item)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5">
                            <span class="rounded-full px-2.5 py-0.5 font-bold text-[10px] {{ $item['kind'] === 'TERLAMBAT' ? 'bg-rose-100 text-rose-800' : ($item['kind'] === 'BELUM_DIAMBIL' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800') }}">
                                {{ $item['kind_label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-2.5">
                            <div class="flex items-center gap-2">
                                <img src="{{ route('qr.svg', ['code' => $item['ticket_number']]) }}" alt="QR" class="h-8 w-8 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                <div>
                                    <div class="font-mono font-bold">{{ $item['ticket_number'] }}</div>
                                    <div class="text-slate-500">{{ $item['device_label'] }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-2.5">{{ $item['customer_name'] }}</td>
                        <td class="px-4 py-2.5 text-slate-700">{{ $item['message'] }}</td>
                        <td class="px-4 py-2.5 text-right space-x-2">
                            @if (auth()->user()->role === \App\Enums\UserRole::TEKNISI)
                                <a href="{{ route('technician.index') }}" class="font-semibold text-brand-600 hover:underline">Buka Pekerjaan</a>
                            @else
                                @if (!empty($waLinks[$item['ticket_id']]))
                                    <a href="{{ $waLinks[$item['ticket_id']] }}" target="_blank" class="font-semibold text-emerald-600 hover:underline">WA</a>
                                @endif
                                <a href="{{ route('servis.show', $item['ticket_id']) }}" class="font-semibold text-blue-600 hover:underline">Detail</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400">Semua tiket servis dalam kondisi aman!</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if (isset($duePurchases) && $duePurchases->isNotEmpty())
        <div class="mt-6 overflow-hidden rounded-xl border border-amber-200 bg-white shadow-xs">
            <div class="border-b border-amber-100 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-900">
                Pengingat Utang Pembelian Tempo (Jatuh Tempo ≤ H+3)
            </div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">Faktur</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5">Jatuh Tempo</th><th class="px-4 py-2.5 text-right">Sisa Utang</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($duePurchases as $dp)
                        @php $isOverdue = $dp->due_date && $dp->due_date->isPast() && ! $dp->due_date->isToday(); @endphp
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold">{{ $dp->invoice_number }}</td>
                            <td class="px-4 py-2">{{ $dp->supplier?->name ?? '-' }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded px-2 py-0.5 text-[10px] font-bold {{ $isOverdue ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $dp->due_date?->format('d M Y') }} {{ $isOverdue ? '(Lewat)' : '' }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($dp->payable_amount) }}</td>
                            <td class="px-4 py-2 text-right"><a href="{{ route('purchases.index') }}" class="font-semibold text-emerald-700 hover:underline">Bayar Utang</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
