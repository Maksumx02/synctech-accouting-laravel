@extends('layouts.app')

@section('title', 'Gaji, Honor & Uang Makan')
@section('subtitle', 'Gaji (6-201) & Honor (6-202) khusus Manager/Owner • Uang Makan (6-203) tersedia untuk Kasir+')

@section('content')
    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
        <h2 class="text-sm font-bold text-slate-900 mb-3">Catat Pembayaran Baru (Terstruktur &amp; Auto-Potong Piutang 1-202)</h2>
        <form method="POST" action="{{ route('finance.payroll.store') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-6">
                <select name="category" required class="rounded border border-slate-300 px-2 py-2">
                    <option value="">-- Pilih Kategori --</option>
                    @if ($canRecordSalary)
                        <option value="GAJI">Gaji Karyawan (6-201)</option>
                        <option value="HONOR">Honor Magang/Junior (6-202)</option>
                    @endif
                    <option value="UANG_MAKAN">Uang Makan (6-203)</option>
                </select>
                @if ($canRecordSalary && isset($employees) && $employees->isNotEmpty())
                    <select name="user_id" onchange="if(this.selectedIndex>0){this.form.recipient_name.value=this.options[this.selectedIndex].dataset.name;}" class="rounded border border-slate-300 px-2 py-2">
                        <option value="">-- Pilih User (Opsional) --</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}" data-name="{{ $emp->full_name }}">{{ $emp->full_name }} ({{ $emp->role->value }})</option>
                        @endforeach
                    </select>
                @endif
                <input type="text" name="recipient_name" required placeholder="Nama Penerima *" class="rounded border border-slate-300 px-2.5 py-2">
                <input type="number" name="amount" required min="1" placeholder="Gaji Bruto (Rp)" class="rounded border border-slate-300 px-2.5 py-2">
                <select name="account_id" required class="rounded border border-slate-300 px-2 py-2">
                    <option value="">-- Pilih Akun --</option>
                    @foreach ($cashAccounts as $acct)
                        <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                    @endforeach
                </select>
                <input type="month" name="period_ym" value="{{ now()->format('Y-m') }}" class="rounded border border-slate-300 px-2 py-2">
            </div>

            @php
                $openDeductions = ($canRecordSalary && isset($techDeductions))
                    ? $techDeductions->whereNull('deducted_payroll_record_id')
                    : collect();
            @endphp
            @if ($openDeductions->isNotEmpty())
                <div class="rounded-lg border border-rose-200 bg-rose-50 p-3">
                    <div class="font-semibold text-rose-900 mb-1.5">Centang Potongan Part Teknisi (1-202) yang Dipotong pada Pembayaran Ini:</div>
                    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        @foreach ($openDeductions as $td)
                            <label class="flex items-center gap-2 rounded border border-rose-100 bg-white px-2.5 py-1.5 cursor-pointer">
                                <input type="checkbox" name="deduction_usage_ids[]" value="{{ $td->id }}" class="rounded border-rose-300">
                                <span class="flex-1 truncate">{{ $td->ticket?->technician?->full_name ?? '-' }} — {{ $td->item?->standardized_name ?? '-' }} ({{ $td->ticket?->ticket_number }})</span>
                                <span class="font-bold text-rose-700">{{ \App\Support\Money::formatRp((float) $td->unit_hpp_snapshot * (int) $td->quantity) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex justify-end">
                <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-5 py-2 font-semibold text-white hover:bg-emerald-700">Simpan Slip Pembayaran</button>
            </div>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr>
                    <th class="px-4 py-2.5">No. Slip / Jurnal</th>
                    <th class="px-4 py-2.5">Tanggal / Periode</th>
                    <th class="px-4 py-2.5">Kategori</th>
                    <th class="px-4 py-2.5">Penerima</th>
                    <th class="px-4 py-2.5 text-right">Bruto</th>
                    <th class="px-4 py-2.5 text-right">Potongan</th>
                    <th class="px-4 py-2.5 text-right">Dibayar Bersih</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($payments as $p)
                    <tr>
                        <td class="px-4 py-2 font-mono">
                            <div class="font-bold">{{ $p['payroll_number'] ?? '-' }}</div>
                            <div class="text-[10px] text-slate-400">{{ $p['journal_number'] }}</div>
                        </td>
                        <td class="px-4 py-2">
                            <div>{{ $p['entry_date'] }}</div>
                            <div class="text-[10px] text-slate-400">{{ $p['period_ym'] ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-2"><span class="rounded bg-slate-100 px-2 py-0.5 font-semibold">{{ $p['category'] }}</span></td>
                        <td class="px-4 py-2 font-semibold">{{ $p['recipient_name'] }}</td>
                        <td class="px-4 py-2 text-right font-mono">{{ \App\Support\Money::formatRp($p['gross_amount'] ?? $p['amount']) }}</td>
                        <td class="px-4 py-2 text-right font-mono text-rose-700">{{ (float)($p['deduction_amount'] ?? 0) > 0 ? '- '.\App\Support\Money::formatRp($p['deduction_amount']) : '-' }}</td>
                        <td class="px-4 py-2 text-right font-bold text-emerald-700">{{ \App\Support\Money::formatRp($p['net_amount'] ?? $p['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada pembayaran gaji/honor/uang makan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($canRecordSalary && isset($techDeductions) && $techDeductions->isNotEmpty())
        <div class="mt-6 overflow-hidden rounded-xl border border-rose-200 bg-white shadow-xs">
            <div class="border-b border-rose-100 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-900">
                Potongan Part Teknisi — Piutang Karyawan (1-202)
            </div>
            <table class="min-w-full divide-y divide-slate-100 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr><th class="px-4 py-2.5">Tiket</th><th class="px-4 py-2.5">Teknisi</th><th class="px-4 py-2.5">Sparepart</th><th class="px-4 py-2.5 text-right">Qty</th><th class="px-4 py-2.5 text-right">Nilai HPP</th><th class="px-4 py-2.5">Status</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($techDeductions as $td)
                        <tr>
                            <td class="px-4 py-2 font-mono font-bold">{{ $td->ticket?->ticket_number ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $td->ticket?->technician?->full_name ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $td->item?->standardized_name ?? '-' }}</td>
                            <td class="px-4 py-2 text-right">{{ $td->quantity }}</td>
                            <td class="px-4 py-2 text-right font-bold text-rose-700">{{ \App\Support\Money::formatRp((float) $td->unit_hpp_snapshot * (int) $td->quantity) }}</td>
                            <td class="px-4 py-2">
                                @if ($td->deductedPayrollRecord)
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Lunas ({{ $td->deductedPayrollRecord->payroll_number }})</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Belum Dipotong</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
