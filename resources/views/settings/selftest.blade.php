@extends('layouts.app')

@section('title', 'Uji Sistem Internal (Self-Test)')
@section('subtitle', 'Menjalankan 16 skenario ST-01 s/d ST-16 (perhitungan & ketentuan konsep) di SQLite in-memory terisolasi')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-2">
            <form method="POST" action="{{ route('settings.selftest.run') }}">
                @csrf
                <button type="submit" class="cursor-pointer rounded-lg bg-blue-600 px-5 py-2 text-xs font-bold text-white hover:bg-blue-700">
                    Jalankan 16 Skenario Uji Sistem
                </button>
            </form>
            <a href="{{ route('settings.selftest.pdf') }}" target="_blank" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                Export PDF Laporan Uji
            </a>
        </div>
        @if ($report)
            <div class="text-xs font-bold {{ $report['all_passed'] ? 'text-emerald-700' : 'text-rose-700' }}">
                Hasil: {{ $report['passed'] }}/{{ $report['total_tests'] }} PASS ({{ $report['total_duration_ms'] }} ms)
            </div>
        @endif
    </div>

    @if ($report)
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                        <tr>
                            <th class="px-4 py-2.5">Kode</th>
                            <th class="px-4 py-2.5">Modul &amp; Skenario</th>
                            <th class="px-4 py-2.5">Ekspektasi</th>
                            <th class="px-4 py-2.5">Hasil Aktual</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5 text-right">Durasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report['cases'] as $c)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2 font-mono font-bold">{{ $c['code'] }}</td>
                                <td class="px-4 py-2">
                                    <div class="font-semibold text-slate-900">{{ $c['title'] }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $c['module'] }} • {{ $c['formula'] }}</div>
                                </td>
                                <td class="px-4 py-2 text-[11px] text-slate-600">{{ $c['expected'] }}</td>
                                <td class="px-4 py-2 text-[11px] text-slate-800">{{ $c['actual'] }}</td>
                                <td class="px-4 py-2">
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $c['passed'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $c['passed'] ? 'PASS' : 'FAIL' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2 text-right font-mono text-slate-500 whitespace-nowrap">{{ $c['duration_ms'] }} ms</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="rounded-xl border border-slate-200 bg-white p-10 text-center text-sm text-slate-500">
            Klik <strong>Jalankan 16 Skenario Uji Sistem</strong> untuk memverifikasi seluruh perhitungan akuntansi, stok, HPP rata-rata, RBAC, immutability audit, SOP darurat, dan SLA.
        </div>
    @endif
@endsection
