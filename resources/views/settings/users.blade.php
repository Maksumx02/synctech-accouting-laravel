@extends('layouts.app')

@section('title', 'Manajemen Akun Pengguna')
@section('subtitle', 'Penambahan & pengelolaan akun karyawan — khusus Manager ke atas')

@section('content')
    <div class="mb-4 flex flex-wrap rounded-lg bg-slate-200 p-1 text-xs font-semibold w-fit gap-0.5">
        <a href="{{ route('settings.index') }}" class="rounded px-3 py-1.5 text-slate-600 hover:bg-white/70 transition">← Pengaturan</a>
        <span class="rounded bg-white px-3 py-1.5 shadow text-slate-900">Pengguna (+ User Baru)</span>
        <a href="{{ route('settings.selftest') }}" class="rounded px-3 py-1.5 text-slate-600 hover:bg-white/70 transition">Uji Sistem</a>
    </div>

    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900">+ Tambah Akun Pengguna Baru</h2>
            <div class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1">
                <img src="{{ route('qr.svg', ['code' => $previewQrToken]) }}" alt="QR Kartu" class="h-10 w-10 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                <div>
                    <div class="text-[10px] font-semibold uppercase text-slate-500">QR Kartu (Auto)</div>
                    <div class="font-mono text-[11px] font-bold text-slate-700">{{ $previewQrToken }}</div>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('settings.users.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-6">
            @csrf
            <input type="hidden" name="qr_card_token" value="{{ $previewQrToken }}">
            <div>
                <label class="mb-1 block font-semibold text-slate-700">Username *</label>
                <input type="text" name="username" required placeholder="contoh: kasir2" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
            </div>
            <div class="sm:col-span-2">
                <label class="mb-1 block font-semibold text-slate-700">Nama Lengkap *</label>
                <input type="text" name="full_name" required placeholder="Nama Karyawan" class="w-full rounded border border-slate-300 px-2.5 py-1.5">
            </div>
            <div>
                <label class="mb-1 block font-semibold text-slate-700">Role *</label>
                <select name="role" required class="w-full rounded border border-slate-300 px-2 py-1.5">
                    <option value="">-- Pilih Role --</option>
                    @foreach ($allowedRoles as $r)
                        <option value="{{ $r->value }}">{{ $r->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block font-semibold text-slate-700">Password</label>
                <input type="text" name="password" value="" placeholder="Kosong = 12345678" minlength="6" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
            <div>
                <label class="mb-1 block font-semibold text-slate-700">PIN (4–6 Digit)</label>
                <input type="text" name="pin" value="" placeholder="Kosong = 123456" minlength="4" maxlength="6" class="w-full rounded border border-slate-300 px-2.5 py-1.5 font-mono">
            </div>
            <div class="sm:col-span-6 flex justify-end">
                <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 px-5 py-2 font-semibold text-white hover:bg-brand-700">
                    Simpan Akun Baru
                </button>
            </div>
        </form>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold text-slate-600">
                    <tr>
                        <th class="px-4 py-3">Pengguna (QR Kartu)</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Reset Password</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($users as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2.5">
                                    <img src="{{ route('qr.svg', ['code' => $u->qr_card_token]) }}" alt="QR" class="h-10 w-10 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                                    <div class="min-w-0">
                                        <div class="font-mono font-bold text-slate-900">{{ $u->username }}</div>
                                        <div class="text-slate-700 truncate">{{ $u->full_name }}</div>
                                        <div class="font-mono text-[10px] text-slate-500">{{ $u->qr_card_token }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <span class="rounded bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-blue-800">{{ $u->role->label() }}</span>
                            </td>
                            <td class="px-4 py-2">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $u->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $u->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <form method="POST" action="{{ route('settings.users.reset-password', $u->id) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <input type="text" name="password" placeholder="Default 12345678" minlength="6" class="w-32 rounded border border-slate-300 px-2 py-1 font-mono text-[11px]">
                                    <button type="submit" class="cursor-pointer rounded bg-slate-800 px-2.5 py-1 text-[11px] font-semibold text-white">Reset</button>
                                </form>
                            </td>
                            <td class="px-4 py-2 text-right">
                                @if ($u->id !== auth()->id())
                                    <form method="POST" action="{{ route('settings.users.toggle', $u->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="cursor-pointer font-semibold {{ $u->is_active ? 'text-rose-600' : 'text-emerald-600' }} hover:underline">
                                            {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="text-slate-400">Akun aktif</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
