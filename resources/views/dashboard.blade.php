@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Overview Servis, Utang Pembelian, Kas & Bank, serta Pintasan Utama')

@section('content')
    @if (!empty($dueRecurring))
        <div class="mb-4 rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 flex items-start gap-2.5 text-xs text-amber-900">
            <svg class="h-4 w-4 text-amber-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <div>
                <p class="font-bold">Pengingat Tagihan Rutin (H-3)</p>
                <p>
                    {{ collect($dueRecurring)->map(fn($r) => $r['name'] . ' (tgl ' . $r['due_date'] . ', ~' . \App\Support\Money::formatRp($r['estimated_amount']) . ')')->implode(' • ') }}
                </p>
            </div>
        </div>
    @endif

    {{-- 1. OVERVIEW KPI DI PALING ATAS --}}
    <div class="grid grid-cols-2 gap-3 mb-5 {{ $isOwner ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }}">
        <a href="{{ route('servis.index') }}" class="bg-white hover:border-brand-400 rounded-xl border border-slate-200 p-4 transition">
            <p class="text-xs text-slate-500">Servis Aktif</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">{{ $stats['active_tickets'] }}</p>
            <p class="text-[11px] text-emerald-600 mt-0.5">{{ $stats['ready_to_bill'] }} siap ditagih</p>
        </a>

        <a href="{{ route('servis.index') }}" class="bg-white hover:border-amber-400 rounded-xl border border-slate-200 p-4 transition">
            <p class="text-xs text-slate-500">Belum Dikerjakan</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['unassigned_tickets'] }}</p>
            <p class="text-[11px] text-slate-500 mt-0.5">menunggu antrean</p>
        </a>

        <a href="{{ route('purchases.index') }}" class="bg-white hover:border-rose-400 rounded-xl border border-slate-200 p-4 transition">
            <p class="text-xs text-slate-500">Utang Pembelian</p>
            <p class="text-lg font-bold text-rose-600 mt-1 truncate">{{ \App\Support\Money::formatRp($stats['total_payable']) }}</p>
            <p class="text-[11px] text-slate-500 mt-0.5">{{ $stats['payable_count'] }} faktur tempo</p>
        </a>

        @if ($isManagerUp)
            <a href="{{ route('finance.accounts') }}" class="bg-white hover:border-brand-400 rounded-xl border border-slate-200 p-4 transition">
                <p class="text-xs text-slate-500">Saldo Kas &amp; Bank</p>
                <p class="text-lg font-bold text-brand-700 mt-1 truncate">{{ \App\Support\Money::formatRp($stats['total_cash_bank']) }}</p>
                <p class="text-[11px] text-slate-500 mt-0.5">{{ count($bankBalances) }} akun aktif</p>
            </a>
        @else
            <a href="{{ route('catalog.index') }}" class="bg-white hover:border-amber-400 rounded-xl border border-slate-200 p-4 transition">
                <p class="text-xs text-slate-500">Stok Menipis</p>
                <p class="text-2xl font-bold text-amber-600 mt-1">{{ $stats['low_stock_count'] }}</p>
                <p class="text-[11px] text-slate-500 mt-0.5">item perlu order</p>
            </a>
        @endif

        @if ($isOwner)
            <a href="{{ route('reports.index') }}" class="bg-brand-900 text-white rounded-xl p-4 hover:bg-brand-800 transition col-span-2 lg:col-span-1">
                <p class="text-xs text-blue-200">Laba Bersih</p>
                <p class="text-lg font-bold mt-1 truncate">{{ \App\Support\Money::formatRp($income['net_profit'] ?? 0) }}</p>
                <p class="text-[11px] text-emerald-300 mt-0.5">
                    Neraca: {{ ($balanceSheet['is_balanced'] ?? false) ? 'Seimbang' : 'Cek' }}
                </p>
            </a>
        @endif
    </div>

    {{-- 2. PINTASAN TRANSAKSI UTAMA: 5 Kartu Berjejer --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3 mb-6">
        <a href="{{ route('servis.index', ['new' => 1]) }}"
           class="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white p-3.5 flex items-center gap-2.5 shadow-sm transition">
            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M12 11v6m3-3H9"/>
            </svg>
            <div class="min-w-0">
                <p class="text-xs font-bold truncate">+ Tanda Terima Baru</p>
                <p class="text-[10px] text-emerald-100 truncate">Terima unit servis</p>
            </div>
        </a>

        @if (\App\Services\RbacPolicy::canCreateInvoice(auth()->user()->role))
            <a href="{{ route('sales.index', ['new' => 1]) }}"
               class="rounded-xl bg-brand-600 hover:bg-brand-700 text-white p-3.5 flex items-center gap-2.5 shadow-sm transition">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="min-w-0">
                    <p class="text-xs font-bold truncate">+ Penjualan Baru</p>
                    <p class="text-[10px] text-blue-100 truncate">Faktur servis / barang</p>
                </div>
            </a>

            <a href="{{ route('purchases.index', ['new' => 1]) }}"
               class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white p-3.5 flex items-center gap-2.5 shadow-sm transition">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="min-w-0">
                    <p class="text-xs font-bold truncate">+ Pembelian Baru</p>
                    <p class="text-[10px] text-slate-300 truncate">Stok / operasional</p>
                </div>
            </a>

            <a href="{{ route('sales.index') }}"
               class="rounded-xl bg-white hover:border-brand-400 border border-slate-200 p-3.5 flex items-center gap-2.5 transition">
                <svg class="h-5 w-5 text-brand-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                </svg>
                <div class="min-w-0">
                    <p class="text-xs font-bold text-slate-900 truncate">Daftar Penjualan</p>
                    <p class="text-[10px] text-slate-500 truncate">{{ $stats['sales_count'] }} faktur</p>
                </div>
            </a>

            <a href="{{ route('purchases.index') }}"
               class="rounded-xl bg-white hover:border-brand-400 border border-slate-200 p-3.5 flex items-center gap-2.5 transition">
                <svg class="h-5 w-5 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <div class="min-w-0">
                    <p class="text-xs font-bold text-slate-900 truncate">Daftar Pembelian</p>
                    <p class="text-[10px] text-slate-500 truncate">{{ $stats['purchases_count'] }} faktur</p>
                </div>
            </a>
        @endif
    </div>

    {{-- 3. RINGKASAN SERVIS AKTIF & KAS BANK --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold text-sm text-slate-900">Servis Aktif Terbaru</h2>
                <div class="flex items-center gap-3 text-xs">
                    <a href="{{ route('servis.history') }}" class="text-slate-600 font-medium hover:underline">History</a>
                    <a href="{{ route('servis.index') }}" class="text-brand-600 font-semibold hover:underline">Semua Aktif</a>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <thead>
                        <tr class="text-left text-slate-500 border-b border-slate-200">
                            <th class="py-2 pr-2">No. Tanda Terima</th>
                            <th class="py-2 pr-2">Perangkat</th>
                            <th class="py-2 pr-2">Tanggal</th>
                            <th class="py-2 pr-2">Status</th>
                            <th class="py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($recentTickets as $t)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 pr-2">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ route('qr.svg', ['code' => $t->receipt_qr_code ?: $t->ticket_number]) }}" alt="QR" class="h-7 w-7 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                        <a href="{{ route('servis.show', $t->id) }}" class="font-mono font-semibold text-slate-800 hover:text-brand-600 hover:underline">{{ $t->ticket_number }}</a>
                                    </div>
                                </td>
                                <td class="py-2 pr-2 text-slate-700">{{ $t->device_model }}</td>
                                <td class="py-2 pr-2 text-slate-500 whitespace-nowrap">{{ $t->created_at?->format('d M Y, H:i') }}</td>
                                <td class="py-2 pr-2">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $t->status->badgeClass() }}">
                                        {{ $t->status->adminLabel() }}
                                    </span>
                                </td>
                                <td class="py-2 text-right whitespace-nowrap">
                                    @if ($t->status->value === 'SELESAI' && \App\Services\RbacPolicy::canCreateInvoice(auth()->user()->role))
                                        <a href="{{ route('sales.index', ['new' => 1, 'ticket_id' => $t->id]) }}" class="inline-flex rounded bg-emerald-600 hover:bg-emerald-700 px-2 py-0.5 text-[10px] font-semibold text-white">Bayar</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-slate-400">Tidak ada servis aktif saat ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-sm text-slate-900">Kas &amp; Bank</h2>
                @if (\App\Services\RbacPolicy::canCreateInvoice(auth()->user()->role))
                    <a href="{{ route('finance.accounts') }}" class="text-xs font-medium text-brand-600 hover:underline">Kelola</a>
                @endif
            </div>
            @if ($isManagerUp && !empty($bankBalances))
                <div class="space-y-2">
                    @foreach ($bankBalances as $b)
                        <div class="rounded-lg bg-slate-50 border border-slate-100 p-3 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800 truncate">{{ $b['name'] }}</p>
                                <p class="text-[10px] font-mono text-slate-500">{{ $b['code'] }}</p>
                            </div>
                            <p class="font-bold text-slate-900 whitespace-nowrap">{{ \App\Support\Money::formatRp($b['current_balance']) }}</p>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-slate-500">
                    Kelola akun pembayaran (Tunai, Bank, QRIS Bank, QRIS DANA, E-Wallet) pada menu Akun &amp; Bank.
                </p>
            @endif
        </div>
    </div>
@endsection
