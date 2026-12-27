@extends('layouts.app')

@section('title', 'Daftar Akun (Chart of Accounts)')
@section('subtitle', 'Struktur akun baku double-entry — dikunci khusus Owner')

@php
    $typeLabels = [
        'ASSET' => 'Aset',
        'LIABILITY' => 'Liabilitas',
        'EQUITY' => 'Ekuitas',
        'REVENUE' => 'Pendapatan',
        'COGS' => 'HPP',
        'EXPENSE' => 'Beban',
    ];
    $normalLabels = [
        'DEBIT' => 'Debit',
        'CREDIT' => 'Kredit',
    ];
@endphp

@section('content')
    <div class="mb-5 rounded-xl border border-slate-200 bg-white p-4 shadow-xs text-xs">
        <h2 class="text-sm font-bold text-slate-900 mb-3">+ Tambah Akun CoA Baru</h2>
        <form method="POST" action="{{ route('settings.coa.store') }}" class="grid grid-cols-1 gap-2 sm:grid-cols-6">
            @csrf
            <input type="text" name="code" required placeholder="Kode (mis. 1-106)" class="rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            <input type="text" name="name" required placeholder="Nama Akun" class="rounded border border-slate-300 px-2.5 py-1.5 sm:col-span-2">
            <select name="account_type" required class="rounded border border-slate-300 px-2 py-1.5">
                <option value="">-- Pilih Tipe --</option>
                @foreach ($typeLabels as $k => $lbl)
                    <option value="{{ $k }}">{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="normal_balance" required class="rounded border border-slate-300 px-2 py-1.5">
                <option value="">-- Saldo Normal --</option>
                <option value="DEBIT">Debit</option>
                <option value="CREDIT">Kredit</option>
            </select>
            <button type="submit" class="cursor-pointer rounded bg-brand-600 hover:bg-brand-700 px-3 py-1.5 font-semibold text-white">Simpan Akun</button>
            <label class="sm:col-span-6 flex items-center gap-1.5 text-slate-600">
                <input type="checkbox" name="is_cash_or_bank" value="1"> Tandai sebagai Akun Kas / Bank / QRIS
            </label>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold uppercase tracking-wider text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5">Kode</th>
                        <th class="px-3 py-2.5">Nama Akun</th>
                        <th class="px-3 py-2.5">Kelompok</th>
                        <th class="px-3 py-2.5">Normal</th>
                        <th class="px-3 py-2.5 text-right">Saldo Awal</th>
                        <th class="px-3 py-2.5 text-right">Saldo Berjalan</th>
                        <th class="px-3 py-2.5">Kas</th>
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($accounts as $acct)
                        @php
                            $liveBal = $balanceMap[$acct->code]['balance'] ?? $acct->opening_balance;
                        @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-mono font-semibold text-slate-800 whitespace-nowrap">{{ $acct->code }}</td>
                            <td class="px-3 py-2 font-medium text-slate-900">{{ $acct->name }}</td>
                            <td class="px-3 py-2 text-slate-600 whitespace-nowrap">{{ $typeLabels[$acct->account_type->value] ?? $acct->account_type->value }}</td>
                            <td class="px-3 py-2 text-slate-600 whitespace-nowrap">{{ $normalLabels[$acct->normal_balance->value] ?? $acct->normal_balance->value }}</td>
                            <td class="px-3 py-2 text-right font-mono text-slate-600 whitespace-nowrap">{{ \App\Support\Money::formatRp($acct->opening_balance) }}</td>
                            <td class="px-3 py-2 text-right font-mono font-bold text-slate-900 whitespace-nowrap">{{ \App\Support\Money::formatRp($liveBal) }}</td>
                            <td class="px-3 py-2">
                                @if ($acct->is_cash_or_bank)
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800">Ya</span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <form method="POST" action="{{ route('settings.coa.opening', $acct->id) }}" class="inline"
                                      onsubmit="const v = prompt('Saldo awal baru untuk {{ $acct->code }} ({{ addslashes($acct->name) }}):', '{{ (float) $acct->opening_balance }}'); if (v === null) return false; const r = prompt('Alasan perubahan saldo awal:'); if (!r) return false; this.opening_balance.value = v; this.reason.value = r;">
                                    @csrf
                                    <input type="hidden" name="opening_balance" value="">
                                    <input type="hidden" name="reason" value="">
                                    <button type="submit" class="cursor-pointer font-semibold text-brand-600 hover:underline">Ubah Saldo Awal</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
