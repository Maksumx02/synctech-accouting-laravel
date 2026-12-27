@extends('layouts.app')

@section('title', 'Pengaturan')
@section('subtitle', 'Profil lengkap perusahaan (logo, NPWP, bank, QRIS), preferensi tampilan & desain formulir')

@section('content')
<div x-data="{ tab: '{{ ($canManageCompany ?? true) ? 'company' : 'ui' }}' }" class="space-y-4 text-xs">
    <div class="flex flex-wrap rounded-lg bg-slate-200 p-1 font-semibold w-fit gap-0.5">
        @if ($canManageCompany ?? true)
            <button type="button" @click="tab='company'" :class="tab==='company' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Perusahaan &amp; Logo</button>
            <a href="{{ route('settings.form-designer') }}" class="rounded px-3 py-1.5 text-brand-700 hover:bg-white/70 transition">Desain Formulir (Drag &amp; Drop)</a>
        @endif
        <button type="button" @click="tab='ui'" :class="tab==='ui' ? 'bg-white shadow text-slate-900' : 'text-slate-600'" class="cursor-pointer rounded px-3 py-1.5">Tampilan</button>
        @if (\App\Services\RbacPolicy::canManageUsers(auth()->user()->role))
            <a href="{{ route('settings.users') }}" class="rounded px-3 py-1.5 text-slate-700 hover:bg-white/70 transition">Pengguna (+ User Baru)</a>
            <a href="{{ route('settings.selftest') }}" class="rounded px-3 py-1.5 text-slate-600 hover:bg-white/70 transition">Uji Sistem</a>
        @endif
    </div>

    @if ($canManageCompany ?? true)
        <form x-show="tab==='company'" method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="max-w-4xl space-y-4">
            @csrf
            <input type="hidden" name="section" value="company">

            {{-- Identitas & Logo Perusahaan --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div class="border-b border-slate-100 pb-2">
                    <h2 class="text-sm font-bold text-slate-900">Identitas &amp; Logo Perusahaan</h2>
                    <p class="text-[11px] text-slate-500">Digunakan otomatis pada sidebar, halaman login, Tanda Terima, Faktur Penjualan &amp; Laporan PDF.</p>
                </div>

                <div class="flex flex-wrap items-center gap-4 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="h-16 w-16 rounded-lg border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                        @if (!empty($company['logo_path']))
                            <img src="{{ asset($company['logo_path']) }}" alt="Logo Perusahaan" class="h-full w-full object-contain">
                        @else
                            <span class="text-[10px] text-slate-400 text-center px-1">Belum ada Logo</span>
                        @endif
                    </div>
                    <div class="space-y-1.5">
                        <label class="block font-semibold text-slate-700">Upload Logo Perusahaan (PNG/JPG/WebP, maks. 2 MB)</label>
                        <input type="file" name="logo_file" accept="image/png,image/jpeg,image/webp" class="text-[11px] text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-brand-600 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-white hover:file:bg-brand-700">
                        @if (!empty($company['logo_path']))
                            <label class="flex items-center gap-1.5 text-[11px] text-rose-700 cursor-pointer">
                                <input type="checkbox" name="remove_logo" value="1"> Hapus logo saat ini
                            </label>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block font-semibold">Nama Perusahaan *</label>
                        <input type="text" name="name" value="{{ $company['name'] ?? '' }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">NPWP / NIB (Opsional)</label>
                        <input type="text" name="npwp" value="{{ $company['npwp'] ?? '' }}" placeholder="00.000.000.0-000.000" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block font-semibold">Tagline / Bidang Usaha</label>
                        <input type="text" name="tagline" value="{{ $company['tagline'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block font-semibold">Alamat Lengkap *</label>
                        <input type="text" name="address" value="{{ $company['address'] ?? '' }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">Kota</label>
                        <input type="text" name="city" value="{{ $company['city'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">Email Perusahaan</label>
                        <input type="email" name="email" value="{{ $company['email'] ?? '' }}" placeholder="admin@toko.com" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">No. HP / WhatsApp 1</label>
                        <input type="text" name="cp1" value="{{ $company['cp1'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">No. HP / WhatsApp 2</label>
                        <input type="text" name="cp2" value="{{ $company['cp2'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block font-semibold">Website / Sosmed</label>
                        <input type="text" name="website" value="{{ $company['website'] ?? '' }}" placeholder="https://..." class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                </div>
            </div>

            {{-- Rekening Bank & QRIS Pembayaran --}}
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-4">
                <div class="border-b border-slate-100 pb-2">
                    <h2 class="text-sm font-bold text-slate-900">Rekening Bank &amp; QRIS Pembayaran</h2>
                    <p class="text-[11px] text-slate-500">Akan ditampilkan pada elemen Rekening Bank &amp; QRIS di Desain Formulir (Nota / Faktur).</p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block font-semibold">Nama Bank</label>
                        <input type="text" name="bank_name" value="{{ $company['bank_name'] ?? '' }}" placeholder="BCA / Mandiri / BRI" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">No. Rekening</label>
                        <input type="text" name="bank_account_no" value="{{ $company['bank_account_no'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold">Atas Nama</label>
                        <input type="text" name="bank_account_holder" value="{{ $company['bank_account_holder'] ?? '' }}" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4 rounded-lg border border-slate-200 bg-slate-50 p-3">
                    <div class="h-20 w-20 rounded-lg border border-slate-200 bg-white flex items-center justify-center overflow-hidden shrink-0">
                        @if (!empty($company['qris_image_path']))
                            <img src="{{ asset($company['qris_image_path']) }}" alt="QRIS Pembayaran" class="h-full w-full object-contain">
                        @else
                            <span class="text-[10px] text-slate-400 text-center px-1">Belum ada QRIS</span>
                        @endif
                    </div>
                    <div class="space-y-1.5 flex-1 min-w-[220px]">
                        <div class="max-w-xs">
                            <label class="mb-1 block font-semibold text-slate-700">Label QRIS</label>
                            <input type="text" name="qris_label" value="{{ $company['qris_label'] ?? 'QRIS Pembayaran' }}" class="w-full rounded border border-slate-300 bg-white px-2.5 py-1">
                        </div>
                        <label class="block font-semibold text-slate-700">Upload Gambar QRIS Asli (PNG/JPG/WebP, maks. 2 MB)</label>
                        <input type="file" name="qris_file" accept="image/png,image/jpeg,image/webp" class="text-[11px] text-slate-600 file:mr-2 file:rounded file:border-0 file:bg-slate-800 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-white hover:file:bg-slate-900">
                        @if (!empty($company['qris_image_path']))
                            <label class="flex items-center gap-1.5 text-[11px] text-rose-700 cursor-pointer">
                                <input type="checkbox" name="remove_qris" value="1"> Hapus gambar QRIS saat ini
                            </label>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
                    <a href="{{ route('settings.form-designer') }}" class="rounded-lg border border-brand-300 bg-brand-50 hover:bg-brand-100 px-4 py-2 font-semibold text-brand-700">Buka Desain Formulir (Drag &amp; Drop) →</a>
                    <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-5 py-2 font-semibold text-white">Simpan Profil Perusahaan</button>
                </div>
            </div>
        </form>
    @endif

    <form x-show="tab==='ui'" {{ ($canManageCompany ?? true) ? 'style="display:none;"' : '' }} method="POST" action="{{ route('settings.update') }}" class="max-w-xl rounded-xl border border-slate-200 bg-white p-5 shadow-xs space-y-3">
        @csrf
        <input type="hidden" name="section" value="ui">
        <div>
            <label class="mb-1 block font-semibold">Tema Warna</label>
            <select name="accent" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                <option value="blue" @selected(($uiPreferences['accent'] ?? 'blue') === 'blue')>Biru Accurate (Default)</option>
                <option value="emerald" @selected(($uiPreferences['accent'] ?? '') === 'emerald')>Hijau Emerald</option>
                <option value="indigo" @selected(($uiPreferences['accent'] ?? '') === 'indigo')>Indigo Modern</option>
                <option value="slate" @selected(($uiPreferences['accent'] ?? '') === 'slate')>Slate Minimal</option>
            </select>
        </div>
        <div>
            <label class="mb-1 block font-semibold">Ukuran Huruf</label>
            <select name="font_size" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                <option value="normal" @selected(($uiPreferences['font_size'] ?? 'normal') === 'normal')>Normal (16px)</option>
                <option value="large" @selected(($uiPreferences['font_size'] ?? '') === 'large')>Besar (17px)</option>
            </select>
        </div>
        <label class="flex items-center gap-2">
            <input type="checkbox" name="sidebar_compact" value="1" @checked($uiPreferences['sidebar_compact'] ?? false)>
            <span>Mode sidebar ringkas</span>
        </label>
        <label class="flex items-center gap-2">
            <input type="checkbox" name="compact_table" value="1" @checked($uiPreferences['compact_table'] ?? false)>
            <span>Mode tabel ringkas</span>
        </label>
        <button type="submit" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 font-semibold text-white">Simpan Tampilan</button>
    </form>
</div>
@endsection
