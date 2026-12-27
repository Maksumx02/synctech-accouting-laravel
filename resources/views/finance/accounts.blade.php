@extends('layouts.app')

@section('title', 'Akun & Bank (Kas, Bank & QRIS)')
@section('subtitle', ($canViewBankBalances ?? false) ? 'Saldo live seluruh akun keuangan dan transfer antar kas/bank/QRIS' : 'Daftar metode & akun pembayaran aktif (saldo bank & transfer khusus Manager ke atas)')

@section('content')
    @if ($canViewBankBalances ?? false)
        <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($balances as $b)
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                    <div class="flex items-center justify-between text-xs text-slate-500">
                        <span class="font-mono font-semibold">{{ $b['code'] }}</span>
                        <span>QRIS / Kas / Bank</span>
                    </div>
                    <div class="mt-1 text-sm font-bold text-slate-900">{{ $b['name'] }}</div>
                    <div class="mt-2 text-xl font-extrabold text-brand-700">{{ \App\Support\Money::formatRp($b['current_balance']) }}</div>
                    <div class="mt-1 text-[10px] text-slate-400">Debit: {{ \App\Support\Money::formatRp($b['total_debit']) }} • Kredit: {{ \App\Support\Money::formatRp($b['total_credit']) }}</div>
                </div>
            @endforeach
        </div>
    @else
        <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
            <strong>Info Hak Akses:</strong> Saldo rekening Bank dan Transfer Antar Akun dikelola oleh <strong>Manager / Owner</strong>. Berikut daftar akun metode pembayaran yang aktif untuk transaksi.
        </div>
        <div class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($cashAccounts as $acct)
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs flex items-center justify-between gap-3">
                    <div>
                        <div class="font-mono text-[11px] font-semibold text-slate-500">{{ $acct->code }}</div>
                        <div class="text-sm font-bold text-slate-900">{{ $acct->name }}</div>
                    </div>
                    <span class="rounded-full bg-brand-50 px-2.5 py-0.5 text-[10px] font-semibold text-brand-700 border border-brand-200">Aktif</span>
                </div>
            @endforeach
        </div>
    @endif

    @if ($canTransfer ?? false)
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
            <h2 class="text-sm font-bold text-slate-900 mb-3">Transfer Antar Akun Kas / Bank / QRIS</h2>
            <form method="POST" action="{{ route('finance.transfer') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-5">
                @csrf
                <select name="from_account_id" required class="rounded border border-slate-300 px-2.5 py-2">
                    <option value="">-- Pilih Akun Sumber --</option>
                    @foreach ($cashAccounts as $acct)
                        <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                    @endforeach
                </select>
                <select name="to_account_id" required class="rounded border border-slate-300 px-2.5 py-2">
                    <option value="">-- Pilih Akun Tujuan --</option>
                    @foreach ($cashAccounts as $acct)
                        <option value="{{ $acct->id }}">{{ $acct->code }} — {{ $acct->name }}</option>
                    @endforeach
                </select>
                <input type="number" name="amount" required min="1" placeholder="Nominal (Rp)" class="rounded border border-slate-300 px-2.5 py-2">
                <input type="text" name="notes" placeholder="Catatan..." class="rounded border border-slate-300 px-2.5 py-2">
                <button type="submit" class="cursor-pointer rounded bg-brand-600 px-4 py-2 font-semibold text-white hover:bg-brand-700">Proses Transfer</button>
            </form>
        </div>
    @endif
@endsection
