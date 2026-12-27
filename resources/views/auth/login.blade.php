@php
    $hasSettingsTable = \Illuminate\Support\Facades\Schema::hasTable('app_settings');
    $company = $hasSettingsTable
        ? \App\Models\AppSetting::getValue('company_profile', ['name' => 'SynchTech Solution'])
        : ['name' => 'SynchTech Solution'];
    $uiPrefs = $hasSettingsTable
        ? \App\Models\AppSetting::getValue('ui_preferences', ['accent' => 'blue'])
        : ['accent' => 'blue'];
    $theme = $uiPrefs['accent'] ?? 'blue';
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="{{ $theme === 'blue' ? '' : $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk — {{ $company['name'] ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gradient-to-br from-brand-900 via-brand-700 to-slate-900 flex items-center justify-center p-4 antialiased">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden"
         x-data="{
            tab: '{{ session('login_tab', 'password') }}',
            qrToken: '{{ old('qr_card_token', '') }}',
            qrInfo: null,
            qrError: '',
            qrLoading: false,
            pin: '',
            appendDigit(d) {
                if (this.pin.length < 6) this.pin += d;
            },
            async lookupQr() {
                this.qrError = '';
                this.qrInfo = null;
                if (!this.qrToken.trim()) {
                    this.qrError = 'Masukkan atau scan token kartu QR terlebih dahulu.';
                    return;
                }
                this.qrLoading = true;
                try {
                    const res = await fetch('{{ route('login.qr-lookup') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify({ qr_card_token: this.qrToken.trim() }),
                    });
                    const data = await res.json();
                    if (!res.ok || !data.found) {
                        this.qrError = data.message || 'Kartu QR tidak ditemukan.';
                    } else {
                        this.qrInfo = data;
                        this.pin = '';
                    }
                } catch (e) {
                    this.qrError = 'Gagal memeriksa kartu QR.';
                } finally {
                    this.qrLoading = false;
                }
            }
         }">
        <div class="px-6 py-6 bg-slate-50 border-b border-slate-200 text-center">
            @if (!empty($company['logo_path']))
                <img src="{{ asset($company['logo_path']) }}" alt="Logo" class="mx-auto mb-2 h-12 w-12 rounded-xl border border-slate-200 bg-white object-contain p-1">
            @else
                <div class="mx-auto mb-2 h-11 w-11 rounded-xl bg-brand-600 text-white flex items-center justify-center">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                </div>
            @endif
            <h1 class="text-xl font-bold text-slate-900">{{ $company['name'] ?? 'SynchTech Solution' }}</h1>
            <p class="text-xs text-slate-500">Sistem Akuntansi &amp; Manajemen Servis Laptop</p>
        </div>

        <div class="grid grid-cols-2 border-b border-slate-200 text-sm font-medium">
            <button type="button" @click="tab = 'password'; qrError = ''"
                    :class="tab === 'password' ? 'text-brand-600 border-b-2 border-brand-600 bg-brand-50/50' : 'text-slate-500 hover:text-slate-700'"
                    class="cursor-pointer py-3 flex items-center justify-center gap-2 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
                Akun &amp; Password
            </button>
            <button type="button" @click="tab = 'qr'"
                    :class="tab === 'qr' ? 'text-brand-600 border-b-2 border-brand-600 bg-brand-50/50' : 'text-slate-500 hover:text-slate-700'"
                    class="cursor-pointer py-3 flex items-center justify-center gap-2 transition">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 4h6v6H3V4zm12 0h6v6h-6V4zM3 14h6v6H3v-6zm12 0h3v3h-3v-3zm3 3h3v3h-3v-3zm-3 3h3"/>
                </svg>
                Kartu QR + PIN
            </button>
        </div>

        <div class="p-6">
            @error('username')
                <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700">{{ $message }}</div>
            @enderror
            @error('pin')
                <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700">{{ $message }}</div>
            @enderror

            {{-- Tab 1: Password --}}
            <form x-show="tab === 'password'" method="POST" action="{{ route('login.password') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="username" class="block text-xs font-medium text-slate-700 mb-1">Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus
                           autocomplete="username" placeholder="mis. kasir / teknisi1 / owner"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                </div>
                <div>
                    <label for="password" class="block text-xs font-medium text-slate-700 mb-1">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="••••••••"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                </div>
                <button type="submit"
                        class="w-full cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 text-white py-2.5 text-sm font-semibold transition">
                    Masuk Sistem
                </button>
            </form>

            {{-- Tab 2: QR + Keypad PIN --}}
            <div x-show="tab === 'qr'" style="display:none;" class="space-y-4">
                <div x-show="qrError" x-text="qrError" class="rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-700"></div>

                <form x-show="!qrInfo" @submit.prevent="lookupQr()" class="space-y-4">
                    <p class="text-xs text-slate-600">
                        Pindai QR Kartu Akun User (scanner 2D atau tempel token). Login selalu mewajibkan input PIN 4–6 digit.
                    </p>
                    <div>
                        <label for="qr_card_token" class="block text-xs font-medium text-slate-700 mb-1">Token Kartu QR</label>
                        <input id="qr_card_token" type="text" x-model="qrToken" required placeholder="Arahkan scanner ke kartu QR..."
                               class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm font-mono focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                    </div>
                    <button type="submit" :disabled="qrLoading"
                            class="w-full cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 disabled:opacity-60 text-white py-2.5 text-sm font-semibold transition">
                        <span x-text="qrLoading ? 'Mencari Akun...' : 'Lanjut Input PIN'"></span>
                    </button>
                </form>

                <form x-show="qrInfo" method="POST" action="{{ route('login.qr-pin') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="qr_card_token" :value="qrToken">
                    <div class="rounded-lg bg-brand-50 border border-brand-100 p-3 text-center">
                        <p class="text-sm font-bold text-brand-900" x-text="qrInfo?.full_name"></p>
                        <p class="text-xs text-brand-700">
                            @<span x-text="qrInfo?.username"></span> • <span x-text="qrInfo?.role_label"></span>
                        </p>
                    </div>
                    <div class="text-center">
                        <input type="password" name="pin" x-model="pin" readonly placeholder="••••••"
                               class="w-48 text-center tracking-[0.6em] text-xl font-bold rounded-lg border border-slate-300 py-2 bg-slate-50">
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach (['1','2','3','4','5','6','7','8','9'] as $d)
                            <button type="button" @click="appendDigit('{{ $d }}')"
                                    class="cursor-pointer rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 py-3 text-lg font-semibold">
                                {{ $d }}
                            </button>
                        @endforeach
                        <button type="button" @click="pin = pin.slice(0, -1)"
                                class="cursor-pointer rounded-lg border border-slate-200 bg-amber-50 hover:bg-amber-100 py-3 text-xs font-semibold text-amber-800">
                            Hapus
                        </button>
                        <button type="button" @click="appendDigit('0')"
                                class="cursor-pointer rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 py-3 text-lg font-semibold">
                            0
                        </button>
                        <button type="button" @click="qrInfo = null; pin = ''"
                                class="cursor-pointer rounded-lg border border-slate-200 bg-rose-50 hover:bg-rose-100 py-3 text-xs font-semibold text-rose-700">
                            Ganti
                        </button>
                    </div>
                    <button type="submit" :disabled="pin.length < 4"
                            class="w-full cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 disabled:opacity-60 text-white py-2.5 text-sm font-semibold transition">
                        Konfirmasi PIN &amp; Masuk
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
