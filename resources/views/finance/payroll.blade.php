@extends('layouts.app')

@section('title', 'Gaji, Honor & Uang Makan')
@section('subtitle', 'Gaji (6-201) & Honor (6-202) khusus Manager/Owner • Uang Makan (6-203) tersedia untuk Kasir+')

@section('content')
    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
        <h2 class="text-sm font-bold text-slate-900 mb-3">Catat Pembayaran Baru</h2>
        <form method="POST" action="{{ route('finance.payroll.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-6">
            @csrf
            <select name="category" required class="rounded border border-slate-300 px-2 py-2">
                <option value="">-- Pilih Kategori --</option>
                @if ($canRecordSalary)
                    <option value="GAJI">Gaji Karyawan (6-201)</option>
                    <option value="HONOR">Honor Magang/Junior (6-202)</option>
                @endif
                <option value="UANG_MAKAN">Uang Makan (6-203)</option>
            </select>
            <input type="text" name="recipient_name" required placeholder="Nama Penerima *" class="rounded border border-slate-300 px-2.5 py-2">
            <input type="number" name="amount" required min="1" placeholder="Nominal (Rp)" class="rounded border border-slate-300 px-2.5 py-2">
            <select name="account_id" required class="rounded border border-slate-300 px-2 py-2">
                <option value="">-- Pilih Akun --</option>
                @foreach ($cashAccounts as $acct)
                    <option value="{{ $acct->id }}">{{ $acct->code }} {{ $acct->name }}</option>
                @endforeach
            </select>
            <input type="text" name="period_label" placeholder="Periode (Des 2026)" class="rounded border border-slate-300 px-2.5 py-2">
            <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Simpan</button>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                <tr><th class="px-4 py-2.5">No. Jurnal</th><th class="px-4 py-2.5">Tanggal</th><th class="px-4 py-2.5">Kategori</th><th class="px-4 py-2.5">Penerima</th><th class="px-4 py-2.5">Sumber Akun</th><th class="px-4 py-2.5 text-right">Nominal</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($payments as $p)
                    <tr>
                        <td class="px-4 py-2 font-mono font-semibold">{{ $p['journal_number'] }}</td>
                        <td class="px-4 py-2">{{ $p['entry_date'] }}</td>
                        <td class="px-4 py-2"><span class="rounded bg-slate-100 px-2 py-0.5 font-semibold">{{ $p['category'] }}</span></td>
                        <td class="px-4 py-2 font-semibold">{{ $p['recipient_name'] }}</td>
                        <td class="px-4 py-2">{{ $p['account_code'] }} {{ $p['account_name'] }}</td>
                        <td class="px-4 py-2 text-right font-bold">{{ \App\Support\Money::formatRp($p['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada pembayaran gaji/honor/uang makan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
