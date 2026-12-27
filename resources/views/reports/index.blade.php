@extends('layouts.app')

@section('title', 'Laporan & Pembukuan Umum')
@section('subtitle', $canNet ? 'Laba Rugi, Neraca, Arus Kas, Neraca Saldo, Buku Besar, Jurnal Manual, Piutang/Utang & Audit Log' : ($canMargin ? 'Margin Kotor, Neraca Saldo, Buku Besar, Jurnal Manual, Piutang/Utang & Tutup Buku' : ($canAudit ? 'Laporan Operasional Bengkel, Produktivitas Teknisi, Stok Menipis & Audit Log' : 'Rekap Setoran Kasir Harian per Metode Pembayaran')))

@php
    $typeLabels = [
        'ASSET' => 'Aset',
        'LIABILITY' => 'Liabilitas',
        'EQUITY' => 'Ekuitas',
        'REVENUE' => 'Pendapatan',
        'COGS' => 'HPP',
        'EXPENSE' => 'Beban',
    ];
    $arTotal = $arInvoices->reduce(fn ($s, $i) => \App\Support\Money::add($s, $i->receivable_amount), \App\Support\Money::ZERO);
    $apTotal = $apInvoices->reduce(fn ($s, $i) => \App\Support\Money::add($s, $i->payable_amount), \App\Support\Money::ZERO);
@endphp

@section('content')
<div x-data="{
    tab: '{{ $defaultTab }}',
    mjOpen: false,
    mjLines: [
        { account_id: '', debit: '', credit: '', memo: '' },
        { account_id: '', debit: '', credit: '', memo: '' },
    ],
    addMjLine() { this.mjLines.push({ account_id: '', debit: '', credit: '', memo: '' }); },
    get mjTotalDebit() { return this.mjLines.reduce((s, r) => s + Number(r.debit || 0), 0); },
    get mjTotalCredit() { return this.mjLines.reduce((s, r) => s + Number(r.credit || 0), 0); },
    get mjBalanced() { return this.mjTotalDebit > 0 && Math.round(this.mjTotalDebit * 100) === Math.round(this.mjTotalCredit * 100); },
    fmt(v) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v || 0))); }
}" class="space-y-5 text-xs">
    {{-- Filter Tanggal & Aksi --}}
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            @if ($ledgerAccountId !== '')
                <input type="hidden" name="ledger_account_id" value="{{ $ledgerAccountId }}">
            @endif
            <input type="date" name="start_date" value="{{ $startDate }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
            <span class="text-slate-500">s/d</span>
            <input type="date" name="end_date" value="{{ $endDate }}" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
            <button type="submit" class="cursor-pointer rounded-lg bg-slate-800 hover:bg-slate-900 px-3 py-1.5 font-semibold text-white">Tampilkan</button>
        </form>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="window.print()" class="cursor-pointer rounded-lg border border-slate-300 bg-white hover:bg-slate-50 px-3 py-1.5 font-semibold text-slate-700">Cetak</button>
            @if ($canMargin)
                <form method="POST" action="{{ route('reports.daily-closing') }}">
                    @csrf
                    <button type="submit" class="cursor-pointer rounded-lg bg-amber-600 hover:bg-amber-700 px-3 py-1.5 font-semibold text-white">Tutup Buku Hari Ini</button>
                </form>
            @endif
            @if ($canNet)
                <a href="{{ route('reports.pdf', ['start_date' => $startDate, 'end_date' => $endDate]) }}" target="_blank"
                   class="rounded-lg bg-brand-600 hover:bg-brand-700 px-3 py-1.5 font-semibold text-white">Export PDF</a>
            @endif
        </div>
    </div>

    {{-- Tab Navigasi Sesuai Role --}}
    <div class="no-print flex flex-wrap gap-1 rounded-lg bg-slate-200 p-1 font-semibold w-fit">
        <button type="button" @click="tab='kasir'" :class="tab==='kasir' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Rekap Kasir</button>
        @if ($canAudit)
            <button type="button" @click="tab='operasional'" :class="tab==='operasional' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Operasional &amp; Teknisi</button>
        @endif
        @if ($canMargin)
            <button type="button" @click="tab='arap'" :class="tab==='arap' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Piutang (AR) &amp; Utang (AP)</button>
            <button type="button" @click="tab='margin'" :class="tab==='margin' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Margin Kotor</button>
        @endif
        @if ($canNet)
            <button type="button" @click="tab='laba_rugi'" :class="tab==='laba_rugi' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Laba Rugi</button>
            <button type="button" @click="tab='neraca'" :class="tab==='neraca' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Neraca &amp; Arus Kas</button>
        @endif
        @if ($canMargin)
            <button type="button" @click="tab='neraca_saldo'" :class="tab==='neraca_saldo' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Neraca Saldo</button>
            <button type="button" @click="tab='buku_besar'" :class="tab==='buku_besar' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Buku Besar</button>
            <button type="button" @click="tab='jurnal'" :class="tab==='jurnal' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Jurnal Umum</button>
            <button type="button" @click="tab='periode'" :class="tab==='periode' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Tutup Buku Bulanan</button>
        @endif
        @if ($canAudit)
            <button type="button" @click="tab='audit'" :class="tab==='audit' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Audit Log</button>
        @endif
    </div>

    {{-- TAB 1: Rekap Kasir --}}
    <div x-show="tab==='kasir'" class="space-y-4">
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div class="text-slate-500">Tunai (Laci)</div>
                <div class="mt-1 text-lg font-bold text-slate-900">{{ \App\Support\Money::formatRp($cashierSummary['cash']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div class="text-slate-500">Transfer Bank</div>
                <div class="mt-1 text-lg font-bold text-slate-900">{{ \App\Support\Money::formatRp($cashierSummary['bank_transfer']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div class="text-slate-500">QRIS</div>
                <div class="mt-1 text-lg font-bold text-slate-900">{{ \App\Support\Money::formatRp($cashierSummary['qris']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div class="text-slate-500">DP Servis Masuk</div>
                <div class="mt-1 text-lg font-bold text-emerald-700">{{ \App\Support\Money::formatRp($cashierSummary['dp_total']) }}</div>
                <div class="text-[10px] text-slate-400">{{ $cashierSummary['dp_count'] }} nota DP</div>
            </div>
            <div class="rounded-xl bg-brand-900 p-4 text-white col-span-2 lg:col-span-1">
                <div class="text-blue-200">Total Penerimaan Kasir</div>
                <div class="mt-1 text-lg font-bold">{{ \App\Support\Money::formatRp($cashierSummary['total_received']) }}</div>
                <div class="text-[10px] text-blue-200">{{ $cashierSummary['invoice_count'] }} faktur terbit</div>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Rincian Setoran Periode {{ $startDate }} s/d {{ $endDate }}</div>
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">Kategori Pembayaran</th><th class="px-4 py-2.5 text-right">Nominal</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr><td class="px-4 py-2.5">Tunai dari Faktur Penjualan</td><td class="px-4 py-2.5 text-right font-mono font-semibold">{{ \App\Support\Money::formatRp($cashierSummary['cash']) }}</td></tr>
                    <tr><td class="px-4 py-2.5">Transfer Bank dari Faktur Penjualan</td><td class="px-4 py-2.5 text-right font-mono font-semibold">{{ \App\Support\Money::formatRp($cashierSummary['bank_transfer']) }}</td></tr>
                    <tr><td class="px-4 py-2.5">QRIS dari Faktur Penjualan</td><td class="px-4 py-2.5 text-right font-mono font-semibold">{{ \App\Support\Money::formatRp($cashierSummary['qris']) }}</td></tr>
                    <tr><td class="px-4 py-2.5">Uang Muka / DP Servis Diterima</td><td class="px-4 py-2.5 text-right font-mono font-semibold">{{ \App\Support\Money::formatRp($cashierSummary['dp_total']) }}</td></tr>
                    <tr><td class="px-4 py-2.5">Penjualan Tempo (Piutang AR — belum kas)</td><td class="px-4 py-2.5 text-right font-mono text-amber-700 font-semibold">{{ \App\Support\Money::formatRp($cashierSummary['receivable_ar']) }}</td></tr>
                    <tr class="bg-slate-50 font-bold"><td class="px-4 py-2.5">Total Omzet Faktur Periode</td><td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($cashierSummary['total_omzet']) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- TAB 2: Operasional & Teknisi (SPV+) --}}
    @if ($canAudit && $opsReport)
        <div x-show="tab==='operasional'" style="display:none;" class="space-y-4">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
                <div class="rounded-xl bg-brand-900 p-3 text-white">
                    <div class="text-[11px] text-blue-200">Total Aktif</div>
                    <div class="mt-1 text-xl font-bold">{{ $opsReport['active_total'] }}</div>
                </div>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                    <div class="text-[11px] text-emerald-700">Selesai Periode</div>
                    <div class="mt-1 text-xl font-bold text-emerald-900">{{ $opsReport['done_period'] }}</div>
                </div>
                @foreach ($opsReport['status_counts'] as $sc)
                    <div class="rounded-xl border border-slate-200 bg-white p-3">
                        <div class="text-[10px] font-semibold text-slate-500 truncate">{{ $sc['label'] }}</div>
                        <div class="mt-1 text-xl font-bold text-slate-900">{{ $sc['count'] }}</div>
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Beban Kerja &amp; Produktivitas Teknisi</div>
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr><th class="px-4 py-2.5">Nama</th><th class="px-4 py-2.5 text-right">Sedang Dikerjakan</th><th class="px-4 py-2.5 text-right">Selesai Periode</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($opsReport['technicians'] as $tech)
                                <tr>
                                    <td class="px-4 py-2"><div class="font-semibold text-slate-900">{{ $tech['name'] }}</div><div class="text-[10px] text-slate-500">{{ $tech['role'] }}</div></td>
                                    <td class="px-4 py-2 text-right font-bold text-amber-700">{{ $tech['active_count'] }}</td>
                                    <td class="px-4 py-2 text-right font-bold text-emerald-700">{{ $tech['done_count'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Belum ada data beban teknisi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Peringatan Stok Menipis ({{ $opsReport['low_stock_items']->count() }})</div>
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr><th class="px-4 py-2.5">QR &amp; Barang</th><th class="px-4 py-2.5 text-right">Tersedia</th><th class="px-4 py-2.5 text-right">Batas Min</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($opsReport['low_stock_items'] as $item)
                                <tr>
                                    <td class="px-4 py-2">
                                        <div class="flex items-center gap-2">
                                            <img src="{{ route('qr.svg', ['code' => $item->sku]) }}" alt="QR" class="h-7 w-7 rounded border bg-white p-0.5 shrink-0">
                                            <div>
                                                <div class="font-semibold text-slate-900">{{ $item->standardized_name }}</div>
                                                <div class="font-mono text-[10px] text-slate-500">{{ $item->sku }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2 text-right font-bold text-rose-600">{{ $item->stock_available }}</td>
                                    <td class="px-4 py-2 text-right text-slate-500">{{ $item->min_stock_alert }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Seluruh stok barang dagang aman.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 3: Piutang AR & Utang AP (Manager+) --}}
    @if ($canMargin)
        <div x-show="tab==='arap'" style="display:none;" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                <div class="border-b border-slate-100 px-4 py-3 flex items-center justify-between">
                    <span class="text-sm font-bold text-slate-900">Piutang Pelanggan (AR)</span>
                    <a href="{{ route('sales.index') }}" class="text-brand-600 font-semibold hover:underline">Kelola / Bayar →</a>
                </div>
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">Faktur</th><th class="px-4 py-2.5">Pelanggan</th><th class="px-4 py-2.5 text-right">Sisa Piutang</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($arInvoices as $ar)
                            <tr>
                                <td class="px-4 py-2 font-mono font-bold">{{ $ar->invoice_number }}<div class="text-[10px] text-slate-400 font-normal">{{ $ar->created_at?->format('d M Y') }}</div></td>
                                <td class="px-4 py-2">{{ $ar->customer?->full_name }}</td>
                                <td class="px-4 py-2 text-right font-mono font-bold text-amber-700">{{ \App\Support\Money::formatRp($ar->receivable_amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Tidak ada piutang pelanggan yang belum lunas.</td></tr>
                        @endforelse
                        <tr class="bg-slate-50 font-bold">
                            <td colspan="2" class="px-4 py-2.5">Total Piutang Belum Lunas</td>
                            <td class="px-4 py-2.5 text-right font-mono text-amber-800">{{ \App\Support\Money::formatRp($arTotal) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                <div class="border-b border-slate-100 px-4 py-3 flex items-center justify-between">
                    <span class="text-sm font-bold text-slate-900">Utang Pembelian Supplier (AP)</span>
                    <a href="{{ route('purchases.index') }}" class="text-brand-600 font-semibold hover:underline">Kelola / Bayar →</a>
                </div>
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">Faktur Beli</th><th class="px-4 py-2.5">Supplier</th><th class="px-4 py-2.5 text-right">Sisa Utang</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($apInvoices as $ap)
                            <tr>
                                <td class="px-4 py-2 font-mono font-bold">{{ $ap->invoice_number }}<div class="text-[10px] text-slate-400 font-normal">{{ $ap->invoice_date?->format('d M Y') }}@if($ap->due_date) • JT: {{ $ap->due_date->format('d M Y') }}@endif</div></td>
                                <td class="px-4 py-2">{{ $ap->supplier?->name ?? '-' }}</td>
                                <td class="px-4 py-2 text-right font-mono font-bold text-rose-700">{{ \App\Support\Money::formatRp($ap->payable_amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">Tidak ada utang supplier yang belum lunas.</td></tr>
                        @endforelse
                        <tr class="bg-slate-50 font-bold">
                            <td colspan="2" class="px-4 py-2.5">Total Sisa Utang Supplier</td>
                            <td class="px-4 py-2.5 text-right font-mono text-rose-800">{{ \App\Support\Money::formatRp($apTotal) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- TAB 4: Margin Kotor (Manager+) --}}
        <div x-show="tab==='margin'" style="display:none;" class="space-y-4">
            @if ($grossMargin)
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div class="text-slate-500">Total Pendapatan</div>
                        <div class="mt-1 text-xl font-bold text-slate-900">{{ \App\Support\Money::formatRp($grossMargin['total_revenue']) }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div class="text-slate-500">Total HPP</div>
                        <div class="mt-1 text-xl font-bold text-rose-700">{{ \App\Support\Money::formatRp($grossMargin['total_cogs']) }}</div>
                    </div>
                    <div class="rounded-xl bg-brand-900 p-4 text-white">
                        <div class="text-blue-200">Margin Kotor</div>
                        <div class="mt-1 text-xl font-bold text-emerald-300">{{ \App\Support\Money::formatRp($grossMargin['gross_profit']) }}</div>
                    </div>
                </div>
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr><th class="px-4 py-2.5">Pos Margin</th><th class="px-4 py-2.5 text-right">Nominal</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr><td class="px-4 py-2.5">Pendapatan Jasa Servis (4-101)</td><td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($grossMargin['service_revenue']) }}</td></tr>
                            <tr><td class="px-4 py-2.5">Pendapatan Penjualan Sparepart (4-102)</td><td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($grossMargin['sparepart_revenue']) }}</td></tr>
                            <tr><td class="px-4 py-2.5">Pendapatan Biaya Cek / Batal (4-103)</td><td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($grossMargin['check_fee_revenue']) }}</td></tr>
                            @if ((float) ($grossMargin['sales_return'] ?? 0) > 0)
                                <tr><td class="px-4 py-2.5 text-rose-700">Retur &amp; Potongan Penjualan (4-104)</td><td class="px-4 py-2.5 text-right font-mono text-rose-700">- {{ \App\Support\Money::formatRp($grossMargin['sales_return']) }}</td></tr>
                            @endif
                            <tr><td class="px-4 py-2.5 text-rose-700">Beban Pokok Penjualan / HPP</td><td class="px-4 py-2.5 text-right font-mono text-rose-700">- {{ \App\Support\Money::formatRp($grossMargin['total_cogs']) }}</td></tr>
                            <tr class="bg-slate-50 font-bold"><td class="px-4 py-2.5">Margin Kotor</td><td class="px-4 py-2.5 text-right font-mono text-emerald-700">{{ \App\Support\Money::formatRp($grossMargin['gross_profit']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- TAB 5: Laba Rugi Standar (Owner) --}}
    @if ($canNet && $income)
        <div x-show="tab==='laba_rugi'" style="display:none;" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div class="text-slate-500">Total Pendapatan</div>
                    <div class="mt-1 text-xl font-bold text-slate-900">{{ \App\Support\Money::formatRp($income['total_revenue']) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div class="text-slate-500">Total HPP</div>
                    <div class="mt-1 text-xl font-bold text-rose-700">{{ \App\Support\Money::formatRp($income['total_cogs']) }}</div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div class="text-slate-500">Beban Operasional</div>
                    <div class="mt-1 text-xl font-bold text-amber-700">{{ \App\Support\Money::formatRp($income['total_operating_expense']) }}</div>
                </div>
                <div class="rounded-xl bg-brand-900 p-4 text-white">
                    <div class="text-blue-200">Laba Bersih</div>
                    <div class="mt-1 text-xl font-bold {{ (float)$income['net_profit'] >= 0 ? 'text-emerald-300' : 'text-rose-300' }}">{{ \App\Support\Money::formatRp($income['net_profit']) }}</div>
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Laporan Laba Rugi ({{ $startDate }} s/d {{ $endDate }})</div>
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2">Kode</th><th class="px-4 py-2">Nama Akun</th><th class="px-4 py-2 text-right">Saldo (Rp)</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ([
                            'REVENUE' => ['Pendapatan Usaha', 'Total Pendapatan', $income['total_revenue']],
                            'COGS' => ['Beban Pokok Penjualan (HPP)', 'Total HPP', $income['total_cogs']],
                            'EXPENSE' => ['Beban Operasional', 'Total Beban Operasional', $income['total_operating_expense']],
                        ] as $grp => [$grpLabel, $subLabel, $subVal])
                            <tr class="bg-slate-100 font-bold text-slate-800"><td colspan="3" class="px-4 py-2">{{ $grpLabel }}</td></tr>
                            @foreach (collect($income['breakdown'] ?? [])->where('account_type', $grp) as $row)
                                @if ((float)$row['balance'] != 0.0)
                                    <tr>
                                        <td class="px-4 py-1.5 font-mono text-slate-500">{{ $row['account_code'] }}</td>
                                        <td class="px-4 py-1.5">{{ $row['account_name'] }}</td>
                                        <td class="px-4 py-1.5 text-right font-mono">{{ \App\Support\Money::formatRp($row['balance']) }}</td>
                                    </tr>
                                @endif
                            @endforeach
                            <tr class="bg-slate-50 font-semibold text-slate-800">
                                <td colspan="2" class="px-4 py-2">{{ $subLabel }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($subVal) }}</td>
                            </tr>
                            @if ($grp === 'COGS')
                                <tr class="bg-blue-50 font-bold text-brand-900">
                                    <td colspan="2" class="px-4 py-2">Laba Kotor (Pendapatan - HPP)</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($income['gross_profit']) }}</td>
                                </tr>
                            @endif
                        @endforeach
                        <tr class="bg-emerald-50 font-bold text-slate-900">
                            <td colspan="2" class="px-4 py-2.5">Laba (Rugi) Bersih Periode Berjalan</td>
                            <td class="px-4 py-2.5 text-right font-mono text-base {{ (float)$income['net_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ \App\Support\Money::formatRp($income['net_profit']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 6: Neraca & Arus Kas (Owner) --}}
    @if ($canNet && $balanceSheet && $cashFlow)
        @php
            $totalPasiva = \App\Support\Money::add(
                \App\Support\Money::add($balanceSheet['total_liabilities'], $balanceSheet['total_equity']),
                $balanceSheet['current_period_net_profit']
            );
        @endphp
        <div x-show="tab==='neraca'" style="display:none;" class="space-y-4">
            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-xs">
                <div class="font-bold text-slate-900 text-sm">Neraca (Per {{ $balanceSheet['as_of_date'] }})</div>
                <span class="rounded-full px-3 py-1 text-[11px] font-bold {{ $balanceSheet['is_balanced'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ $balanceSheet['is_balanced'] ? 'SEIMBANG (Aset = Liabilitas + Ekuitas)' : 'TIDAK SEIMBANG' }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Posisi Neraca Rinci</div>
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr><th class="px-4 py-2">Kode</th><th class="px-4 py-2">Akun</th><th class="px-4 py-2 text-right">Saldo (Rp)</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ([
                                'ASSET' => ['ASET (Aktiva)', 'Total Aset', $balanceSheet['total_assets']],
                                'LIABILITY' => ['LIABILITAS (Utang)', 'Total Liabilitas', $balanceSheet['total_liabilities']],
                                'EQUITY' => ['EKUITAS (Modal)', 'Total Ekuitas (sebelum laba berjalan)', $balanceSheet['total_equity']],
                            ] as $grp => [$grpLabel, $subLabel, $subVal])
                                <tr class="bg-slate-100 font-bold text-slate-800"><td colspan="3" class="px-4 py-2">{{ $grpLabel }}</td></tr>
                                @foreach (collect($balanceSheet['rows'] ?? [])->where('account_type', $grp) as $row)
                                    @if ((float)$row['balance'] != 0.0)
                                        <tr>
                                            <td class="px-4 py-1.5 font-mono text-slate-500">{{ $row['account_code'] }}</td>
                                            <td class="px-4 py-1.5">{{ $row['account_name'] }}</td>
                                            <td class="px-4 py-1.5 text-right font-mono">{{ \App\Support\Money::formatRp($row['balance']) }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                                <tr class="bg-slate-50 font-semibold">
                                    <td colspan="2" class="px-4 py-2">{{ $subLabel }}</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($subVal) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-blue-50 font-semibold">
                                <td colspan="2" class="px-4 py-2">Laba (Rugi) Periode Berjalan</td>
                                <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($balanceSheet['current_period_net_profit']) }}</td>
                            </tr>
                            <tr class="bg-emerald-50 font-bold text-slate-900">
                                <td colspan="2" class="px-4 py-2.5">Total Liabilitas &amp; Ekuitas (Pasiva)</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($totalPasiva) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Arus Kas ({{ $startDate }} s/d {{ $endDate }})</div>
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr><th class="px-4 py-2">Akun Kas/Bank</th><th class="px-4 py-2 text-right">Masuk</th><th class="px-4 py-2 text-right">Keluar</th><th class="px-4 py-2 text-right">Bersih</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($cashFlow['accounts'] ?? [] as $cf)
                                <tr>
                                    <td class="px-4 py-2"><div class="font-semibold">{{ $cf['account_name'] }}</div><div class="font-mono text-[10px] text-slate-500">{{ $cf['account_code'] }}</div></td>
                                    <td class="px-4 py-2 text-right font-mono text-emerald-700">{{ \App\Support\Money::formatRp($cf['total_debit']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono text-rose-700">{{ \App\Support\Money::formatRp($cf['total_credit']) }}</td>
                                    <td class="px-4 py-2 text-right font-mono font-bold">{{ \App\Support\Money::formatRp($cf['balance']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="bg-slate-50 font-bold">
                                <td class="px-4 py-2.5">Total Arus Kas</td>
                                <td class="px-4 py-2.5 text-right font-mono text-emerald-700">{{ \App\Support\Money::formatRp($cashFlow['cash_in']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono text-rose-700">{{ \App\Support\Money::formatRp($cashFlow['cash_out']) }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($cashFlow['net_cash_flow']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 7: Neraca Saldo / Trial Balance (Manager+) --}}
    @if ($canMargin && $trialBalance)
        <div x-show="tab==='neraca_saldo'" style="display:none;" class="space-y-4">
            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-xs">
                <div class="font-bold text-slate-900 text-sm">Neraca Saldo (Per {{ $trialBalance['as_of_date'] }})</div>
                <span class="rounded-full px-3 py-1 text-[11px] font-bold {{ $trialBalance['is_balanced'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                    {{ $trialBalance['is_balanced'] ? 'SEIMBANG (Debit = Kredit)' : 'TIDAK SEIMBANG' }}
                </span>
            </div>
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5">Kode</th>
                            <th class="px-4 py-2.5">Nama Akun</th>
                            <th class="px-4 py-2.5">Kelompok</th>
                            <th class="px-4 py-2.5 text-right">Debit (Rp)</th>
                            <th class="px-4 py-2.5 text-right">Kredit (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($trialBalance['rows'] as $tb)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2 font-mono font-semibold text-slate-700">{{ $tb['account_code'] }}</td>
                                <td class="px-4 py-2">{{ $tb['account_name'] }}</td>
                                <td class="px-4 py-2 text-slate-500">{{ $typeLabels[$tb['account_type']] ?? $tb['account_type'] }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ (float)$tb['debit'] > 0 ? \App\Support\Money::formatRp($tb['debit']) : '-' }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ (float)$tb['credit'] > 0 ? \App\Support\Money::formatRp($tb['credit']) : '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada saldo akun aktif.</td></tr>
                        @endforelse
                        <tr class="bg-slate-100 font-bold text-slate-900">
                            <td colspan="3" class="px-4 py-2.5">Total Neraca Saldo</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($trialBalance['total_debit']) }}</td>
                            <td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($trialBalance['total_credit']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 8: Buku Besar / General Ledger (Manager+) --}}
    @if ($canMargin)
        <div x-show="tab==='buku_besar'" style="display:none;" class="space-y-4">
            <form method="GET" class="no-print flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <input type="hidden" name="start_date" value="{{ $startDate }}">
                <input type="hidden" name="end_date" value="{{ $endDate }}">
                <select name="ledger_account_id" required class="flex-1 min-w-[240px] rounded-lg border border-slate-300 bg-white px-3 py-2">
                    <option value="">-- Pilih Akun Buku Besar --</option>
                    @foreach ($coaAccounts as $acct)
                        <option value="{{ $acct->id }}" @selected($ledgerAccountId === $acct->id)>{{ $acct->code }} — {{ $acct->name }} ({{ $typeLabels[$acct->account_type->value] ?? $acct->account_type->value }})</option>
                    @endforeach
                </select>
                <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 font-semibold text-white">Tampilkan Buku Besar</button>
            </form>

            @if ($ledgerAccount)
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div class="border-b border-slate-100 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-sm font-bold text-slate-900">Buku Besar: {{ $ledgerAccount->code }} — {{ $ledgerAccount->name }}</div>
                            <div class="text-[11px] text-slate-500">Periode {{ $startDate }} s/d {{ $endDate }} • Saldo Normal: {{ $ledgerAccount->normal_balance->value === 'DEBIT' ? 'Debit' : 'Kredit' }}</div>
                        </div>
                        <div class="font-mono font-bold text-slate-900">Saldo Akhir: {{ \App\Support\Money::formatRp($ledgerEnding) }}</div>
                    </div>
                    <table class="min-w-full divide-y divide-slate-100">
                        <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                            <tr>
                                <th class="px-4 py-2">Tanggal</th>
                                <th class="px-4 py-2">No. Jurnal</th>
                                <th class="px-4 py-2">Keterangan</th>
                                <th class="px-4 py-2 text-right">Debit</th>
                                <th class="px-4 py-2 text-right">Kredit</th>
                                <th class="px-4 py-2 text-right">Saldo Berjalan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr class="bg-slate-50 font-semibold">
                                <td class="px-4 py-2" colspan="5">Saldo Awal per {{ $startDate }}</td>
                                <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($ledgerOpening) }}</td>
                            </tr>
                            @forelse ($ledgerRows as $lr)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap">{{ \Carbon\Carbon::parse($lr['entry_date'])->format('d M Y') }}</td>
                                    <td class="px-4 py-2 font-mono font-semibold text-slate-700">{{ $lr['journal_number'] }}</td>
                                    <td class="px-4 py-2 text-slate-700">{{ $lr['description'] }}</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ (float)$lr['debit'] > 0 ? \App\Support\Money::formatRp($lr['debit']) : '-' }}</td>
                                    <td class="px-4 py-2 text-right font-mono">{{ (float)$lr['credit'] > 0 ? \App\Support\Money::formatRp($lr['credit']) : '-' }}</td>
                                    <td class="px-4 py-2 text-right font-mono font-bold">{{ \App\Support\Money::formatRp($lr['running_balance']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Tidak ada mutasi jurnal pada periode ini.</td></tr>
                            @endforelse
                            <tr class="bg-emerald-50 font-bold text-slate-900">
                                <td class="px-4 py-2.5" colspan="5">Saldo Akhir per {{ $endDate }}</td>
                                <td class="px-4 py-2.5 text-right font-mono">{{ \App\Support\Money::formatRp($ledgerEnding) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @else
                <div class="rounded-xl border border-slate-200 bg-white p-8 text-center text-slate-400">
                    Pilih salah satu akun di atas untuk menampilkan mutasi kronologis Buku Besar.
                </div>
            @endif
        </div>

        {{-- TAB 9: Jurnal Umum + Bukti Jurnal Umum Manual (Manager+) --}}
        <div x-show="tab==='jurnal'" style="display:none;" class="space-y-4">
            <div class="no-print flex justify-end">
                <button type="button" @click="mjOpen = !mjOpen" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 font-semibold text-white">
                    <span x-text="mjOpen ? 'Tutup Form Jurnal Manual' : '+ Bukti Jurnal Umum Manual'"></span>
                </button>
            </div>

            <form x-show="mjOpen" style="display:none;" method="POST" action="{{ route('reports.manual-journal') }}" class="no-print rounded-xl border border-brand-200 bg-white p-5 shadow-xs space-y-3">
                @csrf
                <input type="hidden" name="start_date" value="{{ $startDate }}">
                <input type="hidden" name="end_date" value="{{ $endDate }}">
                <div class="text-sm font-bold text-slate-900">Bukti Jurnal Umum Manual (Setor Modal, Prive, Beban, Koreksi)</div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tanggal *</label>
                        <input type="date" name="entry_date" required class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block font-semibold text-slate-700">Keterangan / Uraian *</label>
                        <input type="text" name="description" required placeholder="Contoh: Beban listrik toko bulan ini / Setoran modal pemilik" class="w-full rounded border border-slate-300 px-3 py-1.5">
                    </div>
                </div>

                <div class="rounded-lg border border-slate-200 p-3 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-slate-700">Baris Akun (Total Debit wajib = Total Kredit)</span>
                        <button type="button" @click="addMjLine()" class="cursor-pointer rounded bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-white">+ Baris</button>
                    </div>
                    <template x-for="(ln, idx) in mjLines" :key="idx">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <select :name="`lines[${idx}][account_id]`" x-model="ln.account_id" required class="col-span-4 rounded border border-slate-300 bg-white px-2 py-1.5">
                                <option value="">-- Pilih Akun --</option>
                                @foreach ($coaAccounts as $acct)
                                    <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                                @endforeach
                            </select>
                            <input type="number" :name="`lines[${idx}][debit]`" x-model="ln.debit" placeholder="Debit" min="0" step="0.01" class="col-span-2 rounded border border-slate-300 px-2 py-1.5 font-mono">
                            <input type="number" :name="`lines[${idx}][credit]`" x-model="ln.credit" placeholder="Kredit" min="0" step="0.01" class="col-span-2 rounded border border-slate-300 px-2 py-1.5 font-mono">
                            <input type="text" :name="`lines[${idx}][memo]`" x-model="ln.memo" placeholder="Memo (opsional)" class="col-span-3 rounded border border-slate-300 px-2 py-1.5">
                            <button type="button" x-show="mjLines.length > 2" @click="mjLines.splice(idx, 1)" class="col-span-1 cursor-pointer text-rose-600 font-bold">✕</button>
                        </div>
                    </template>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                        <div class="font-semibold" :class="mjBalanced ? 'text-emerald-700' : 'text-rose-600'">
                            Total Debit: <span x-text="fmt(mjTotalDebit)"></span> • Total Kredit: <span x-text="fmt(mjTotalCredit)"></span>
                            <span x-text="mjBalanced ? ' (SEIMBANG)' : ' (Belum seimbang)'"></span>
                        </div>
                        <button type="submit" :disabled="!mjBalanced" class="cursor-pointer rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-1.5 font-semibold text-white disabled:opacity-50 disabled:cursor-not-allowed">Posting Jurnal</button>
                    </div>
                </div>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
                <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Jurnal Umum Terbaru</div>
                <div class="max-h-[32rem] overflow-y-auto divide-y divide-slate-100">
                    @forelse ($journals as $j)
                        <div class="px-4 py-2.5">
                            <div class="flex justify-between font-semibold">
                                <span class="font-mono text-slate-900">{{ $j->journal_number }}</span>
                                <span class="text-slate-400">{{ $j->entry_date?->format('d M Y') }}</span>
                            </div>
                            <div class="text-slate-600 mb-1">{{ $j->description }}</div>
                            @foreach ($j->lines as $ln)
                                <div class="flex justify-between text-[11px] text-slate-500 pl-2">
                                    <span>{{ $ln->account?->code }} {{ $ln->account?->name }}</span>
                                    <span class="font-mono">
                                        @if ((float)$ln->debit > 0) D {{ \App\Support\Money::formatRp($ln->debit) }} @else K {{ \App\Support\Money::formatRp($ln->credit) }} @endif
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @empty
                        <div class="p-6 text-center text-slate-400">Belum ada jurnal diposting.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 11: Tutup Buku Bulanan (Manager+) --}}
    @if ($canMargin)
        <div x-show="tab==='periode'" style="display:none;" class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                <div class="text-sm font-bold text-slate-900 mb-2">Kunci Periode Tutup Buku Bulanan</div>
                <p class="text-[11px] text-slate-500 mb-3">Transaksi dan jurnal pada bulan yang sudah ditutup tidak dapat diposting atau diubah mundur (backdate).</p>
                <form method="POST" action="{{ route('reports.periods.close') }}" class="flex flex-wrap gap-2 items-center">
                    @csrf
                    <input type="month" name="period_ym" required value="{{ now()->subMonth()->format('Y-m') }}" class="rounded border border-slate-300 px-2.5 py-1.5">
                    <input type="text" name="notes" placeholder="Catatan tutup buku (opsional)..." class="flex-1 min-w-[180px] rounded border border-slate-300 px-2.5 py-1.5">
                    <button type="submit" class="cursor-pointer rounded bg-amber-600 hover:bg-amber-700 px-4 py-1.5 font-semibold text-white">Tutup Buku Periode</button>
                </form>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
                <table class="min-w-full divide-y divide-slate-100">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr><th class="px-4 py-2.5">Periode</th><th class="px-4 py-2.5">Status</th><th class="px-4 py-2.5">Ditutup Oleh</th><th class="px-4 py-2.5">Catatan</th><th class="px-4 py-2.5 text-right">Aksi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($accountingPeriods ?? [] as $ap)
                            <tr>
                                <td class="px-4 py-2 font-mono font-bold">{{ $ap->period_ym }}</td>
                                <td class="px-4 py-2">
                                    @if ($ap->is_closed)
                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Terkunci</span>
                                    @else
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Terbuka</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2">{{ $ap->closedBy?->full_name ?? '-' }} {{ $ap->closed_at ? '('.$ap->closed_at->format('d M Y').')' : '' }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $ap->notes ?? '-' }}</td>
                                <td class="px-4 py-2 text-right">
                                    @if ($ap->is_closed)
                                        <form method="POST" action="{{ route('reports.periods.reopen', $ap->id) }}" onsubmit="const r = prompt('Alasan membuka kembali periode {{ $ap->period_ym }}:'); if (!r) return false; this.reason.value = r;">
                                            @csrf
                                            <input type="hidden" name="reason" value="">
                                            <button type="submit" class="cursor-pointer font-semibold text-blue-600 hover:underline">Buka Kembali</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada periode tutup buku bulanan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 10: Audit Log (SPV+) --}}
    @if ($canAudit)
        <div x-show="tab==='audit'" style="display:none;" class="rounded-xl border border-slate-200 bg-white overflow-hidden shadow-xs">
            <div class="border-b border-slate-100 px-4 py-3 text-sm font-bold text-slate-900">Immutable Audit Log</div>
            <div class="max-h-[32rem] overflow-y-auto divide-y divide-slate-100">
                @forelse ($auditLogs as $log)
                    <div class="px-4 py-2">
                        <div class="flex justify-between font-semibold">
                            <span class="font-mono text-slate-800">{{ $log->action }}</span>
                            <span class="text-[10px] text-slate-400">{{ $log->created_at?->format('d M H:i') }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500">{{ $log->actor?->username ?? 'SYSTEM' }} ({{ $log->actor_role }}) • {{ $log->entity_type }} {{ $log->reason ? '— '.$log->reason : '' }}</div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400">Belum ada audit log.</div>
                @endforelse
            </div>
        </div>
    @endif
</div>
@endsection
