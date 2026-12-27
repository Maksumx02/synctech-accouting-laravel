@php
    $user = auth()->user();
    $role = $user?->role;
    $auditActive = ($role === \App\Enums\UserRole::DEVELOPER) || session()->has('developer_audit_id');
    $company = \App\Models\AppSetting::getValue('company_profile', ['name' => 'SynchTech Solution']);
    $uiPrefs = \App\Models\AppSetting::getValue('ui_preferences', ['accent' => 'blue', 'sidebar_compact' => false, 'compact_table' => false, 'font_size' => 'normal']);
    $theme = $uiPrefs['accent'] ?? 'blue';
    $fontSize = $uiPrefs['font_size'] ?? 'normal';
    $sidebarCompact = (bool) ($uiPrefs['sidebar_compact'] ?? false);
    $compactTable = (bool) ($uiPrefs['compact_table'] ?? false);
    $reminderSummaryGlobal = $user ? app(\App\Services\ServiceReminderManager::class)->getSummary($user) : ['total' => 0, 'terlambat_count' => 0, 'belum_diambil_count' => 0, 'belum_digarap_count' => 0];
    $nodeOrigin = config('synchtech.node_origin', 'PC');
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="{{ $theme === 'blue' ? '' : $theme }}" data-font="{{ $fontSize === 'large' ? 'large' : 'normal' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — {{ $company['name'] ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased {{ $compactTable ? 'ui-compact' : '' }}"
      x-data="{
        drawerOpen: false,
        bannerDismissed: false,
        scanModal: false,
        scanQuery: '',
        scanResults: [],
        scanLoading: false,
        openScan() {
            this.scanModal = true;
            this.$nextTick(() => this.$refs.scanInput?.focus());
        },
        async runScan() {
            const q = this.scanQuery.trim();
            if (!q) { this.scanResults = []; return; }
            this.scanLoading = true;
            try {
                const res = await fetch(`{{ route('qr.lookup') }}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                this.scanResults = data.results || [];
            } catch (e) {
                this.scanResults = [];
            } finally {
                this.scanLoading = false;
            }
        }
      }"
      @synchtech:open-scan.window="openScan()">

    @php
        $renderSidebarNav = function () use ($company, $user, $role, $reminderSummaryGlobal, $nodeOrigin) {
            ob_start();
    @endphp
        <div class="px-5 py-4 border-b border-white/10 flex items-center gap-2.5">
            @if (!empty($company['logo_path']))
                <img src="{{ asset($company['logo_path']) }}" alt="Logo" class="h-8 w-8 rounded-lg bg-white object-contain p-0.5 shrink-0">
            @else
                <div class="h-8 w-8 rounded-lg bg-white/15 text-white flex items-center justify-center shrink-0">
                    <svg class="h-4.5 w-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                </div>
            @endif
            <div class="min-w-0">
                <p class="text-sm font-bold tracking-tight text-white truncate">{{ $company['name'] ?? 'SynchTech' }}</p>
                <p class="text-[10px] text-blue-200 truncate">Akuntansi &amp; Servis Laptop</p>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto px-2.5 py-3 space-y-1">
            @if ($role === \App\Enums\UserRole::TEKNISI)
                <a href="{{ route('technician.index') }}"
                   class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('technician.*') ? 'bg-brand-600 text-white' : 'text-blue-100 hover:bg-white/10' }}">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>
                    </svg>
                    <span>Dashboard Teknisi</span>
                </a>
                <a href="{{ route('reminders.index') }}"
                   class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('reminders.*') ? 'bg-brand-600 text-white' : 'text-blue-100 hover:bg-white/10' }}">
                    <span class="flex items-center gap-2.5 min-w-0">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span>Pengingat Servis</span>
                    </span>
                    @if ($reminderSummaryGlobal['total'] > 0)
                        <span class="rounded-full bg-rose-500 text-white px-1.5 py-0.5 text-[10px] font-bold leading-none">{{ $reminderSummaryGlobal['total'] }}</span>
                    @endif
                </a>
                <a href="{{ route('catalog.index') }}"
                   class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('catalog.*') ? 'bg-brand-600 text-white' : 'text-blue-100 hover:bg-white/10' }}">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span>Stok Sparepart</span>
                </a>
            @else
            @if ($role && \App\Services\RbacPolicy::canCreateInvoice($role))
                <a href="{{ route('dashboard') }}"
                   class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-brand-600 text-white' : 'text-blue-100 hover:bg-white/10' }}">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>
                    </svg>
                    <span>Dashboard</span>
                </a>
            @endif

            {{-- Servis --}}
            <div x-data="{ open: {{ request()->routeIs('servis.*', 'technician.*', 'reminders.*') ? 'true' : 'true' }} }">
                <button @click="open = !open" type="button"
                        class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('servis.*', 'technician.*', 'reminders.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                    <span class="flex items-center gap-2.5 min-w-0">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                        </svg>
                        <span class="truncate">Servis</span>
                    </span>
                    <span class="flex items-center gap-1.5 shrink-0">
                        @if ($reminderSummaryGlobal['total'] > 0)
                            <span class="rounded-full bg-rose-500 text-white px-1.5 py-0.5 text-[10px] font-bold leading-none">{{ $reminderSummaryGlobal['total'] }}</span>
                        @endif
                        <svg class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </span>
                </button>
                <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                    @if ($role && \App\Services\RbacPolicy::canCreateInvoice($role))
                        <a href="{{ route('servis.index') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('servis.index', 'servis.show', 'servis.sticker') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Tanda Terima Barang
                        </a>
                    @endif
                    <a href="{{ route('reminders.index') }}"
                       class="flex items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('reminders.*') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                        <span>Pengingat Servis</span>
                        @if ($reminderSummaryGlobal['total'] > 0)
                            <span class="rounded-full bg-rose-500 text-white px-1.5 py-0.5 text-[9px] font-bold leading-none">{{ $reminderSummaryGlobal['total'] }}</span>
                        @endif
                    </a>
                    @if ($role && \App\Services\RbacPolicy::canCreateInvoice($role))
                        <a href="{{ route('servis.history') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('servis.history') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            History Barang Servis
                        </a>
                    @endif
                </div>
            </div>

            @if ($role && \App\Services\RbacPolicy::canCreateInvoice($role))
                {{-- Penjualan --}}
                <div x-data="{ open: {{ request()->routeIs('sales.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('sales.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span class="truncate">Penjualan</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('sales.index') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('sales.index') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Daftar Penjualan
                        </a>
                        <a href="{{ route('sales.returns') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('sales.returns') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Retur Penjualan &amp; Garansi
                        </a>
                    </div>
                </div>

                {{-- Pembelian --}}
                <div x-data="{ open: {{ request()->routeIs('purchases.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('purchases.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                            </svg>
                            <span class="truncate">Pembelian</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('purchases.index') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('purchases.index') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Daftar Pembelian
                        </a>
                        <a href="{{ route('purchases.po') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('purchases.po') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Pesanan Pembelian (PO)
                        </a>
                        <a href="{{ route('purchases.returns') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('purchases.returns') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Retur Pembelian
                        </a>
                    </div>
                </div>

                {{-- Pelanggan & Pemasok --}}
                <div x-data="{ open: {{ request()->routeIs('contacts.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('contacts.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                            <span class="truncate">Pelanggan &amp; Pemasok</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('contacts.index', ['tab' => 'customers']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('contacts.*') && request()->query('tab', 'customers') === 'customers' ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Daftar Pelanggan
                        </a>
                        <a href="{{ route('contacts.index', ['tab' => 'suppliers']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('contacts.*') && request()->query('tab') === 'suppliers' ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Daftar Pemasok
                        </a>
                        <a href="{{ route('contacts.index', ['tab' => 'devices']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('contacts.*') && request()->query('tab') === 'devices' ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Unit Terdaftar (DEV)
                        </a>
                    </div>
                </div>

                {{-- Barang & Jasa --}}
                <div x-data="{ open: {{ request()->routeIs('catalog.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('catalog.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            <span class="truncate">Barang &amp; Jasa</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('catalog.index', ['tab' => 'dagang']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('catalog.*') && in_array(request()->query('tab', 'dagang'), ['dagang','jasa','operasional']) ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Daftar Barang &amp; Jasa
                        </a>
                        <a href="{{ route('catalog.index', ['tab' => 'taxonomy']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('catalog.*') && request()->query('tab') === 'taxonomy' ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Kategori &amp; Merk
                        </a>
                        <a href="{{ route('catalog.index', ['tab' => 'opname']) }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('catalog.*') && request()->query('tab') === 'opname' ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Penyesuaian Stok
                        </a>
                    </div>
                </div>

                {{-- Kas & Bank --}}
                <div x-data="{ open: {{ request()->routeIs('finance.*', 'settings.coa') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('finance.*', 'settings.coa') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M5 6h14M4 18h16M6 10v8m4-8v8m4-8v8m4-8v8"/>
                            </svg>
                            <span class="truncate">Kas &amp; Bank</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('finance.accounts') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('finance.accounts') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Saldo &amp; Transfer Kas/Bank
                        </a>
                        <a href="{{ route('finance.payroll') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('finance.payroll') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            Gaji, Honor &amp; Uang Makan
                        </a>
                        @if (\App\Services\RbacPolicy::canManageCoa($role))
                            <a href="{{ route('settings.coa') }}"
                               class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('settings.coa') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                                Daftar Akun (CoA)
                            </a>
                        @endif
                    </div>
                </div>
            @else
                <a href="{{ route('catalog.index') }}"
                   class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('catalog.*') ? 'bg-brand-600 text-white' : 'text-blue-100 hover:bg-white/10' }}">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                    </svg>
                    <span>Barang &amp; Jasa</span>
                </a>
            @endif

            @if ($role && \App\Services\RbacPolicy::canCreateInvoice($role))
                {{-- Laporan --}}
                <div x-data="{ open: {{ request()->routeIs('reports.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('reports.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            <span class="truncate">Laporan</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('reports.index') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('reports.*') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            {{ \App\Services\RbacPolicy::canViewGrossMargin($role) ? 'Laporan Keuangan & Operasional' : (\App\Services\RbacPolicy::canViewAuditLog($role) ? 'Laporan Operasional & Audit' : 'Rekap Setoran Kasir') }}
                        </a>
                    </div>
                </div>
            @endif

            @if ($role && \App\Services\RbacPolicy::canAccessSettings($role))
                {{-- Setting --}}
                <div x-data="{ open: {{ request()->routeIs('settings.*') ? 'true' : 'false' }} }">
                    <button @click="open = !open" type="button"
                            class="w-full cursor-pointer flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs('settings.*') ? 'text-white bg-white/10' : 'text-blue-100 hover:bg-white/10' }}">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                            <span class="truncate">Setting</span>
                        </span>
                        <svg class="h-3.5 w-3.5 transition-transform shrink-0" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" class="mt-0.5 ml-4 pl-3 border-l border-white/15 space-y-0.5">
                        <a href="{{ route('settings.index') }}"
                           class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('settings.index') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                            {{ \App\Services\RbacPolicy::canManageCompanySettings($role) ? 'Perusahaan, Logo & Tampilan' : 'Preferensi Tampilan' }}
                        </a>
                        @if (\App\Services\RbacPolicy::canManageCompanySettings($role))
                            <a href="{{ route('settings.form-designer') }}"
                               class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('settings.form-designer*') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                                Desain Formulir (Drag &amp; Drop)
                            </a>
                        @endif
                        @if (\App\Services\RbacPolicy::canManageUsers($role))
                            <a href="{{ route('settings.users') }}"
                               class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('settings.users') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                                Pengguna (+ User Baru)
                            </a>
                            <a href="{{ route('settings.selftest') }}"
                               class="block rounded-md px-2.5 py-1.5 text-xs font-medium transition {{ request()->routeIs('settings.selftest') ? 'bg-brand-600 text-white' : 'text-blue-200 hover:bg-white/10 hover:text-white' }}">
                                Uji Sistem (Self-Test)
                            </a>
                        @endif
                    </div>
                </div>
            @endif
            @endif
        </nav>

        <div class="p-3.5 border-t border-white/10 space-y-2.5">
            <div class="flex items-center gap-2 text-[11px]">
                <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                <span class="text-blue-100">Online • Node {{ $nodeOrigin }}</span>
            </div>
            <div class="rounded-lg bg-white/10 px-2.5 py-2">
                <p class="text-xs font-semibold text-white truncate">{{ $user?->full_name }}</p>
                <p class="text-[11px] text-blue-200">{{ $role?->label() }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="w-full cursor-pointer flex items-center justify-center gap-2 rounded-lg bg-white/10 hover:bg-rose-600 px-3 py-1.5 text-xs font-medium text-white transition">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    Keluar
                </button>
            </form>
        </div>
    @php
            return ob_get_clean();
        };
        $sidebarHtml = $renderSidebarNav();
    @endphp

    <div class="min-h-screen bg-slate-50 flex">
        {{-- Sidebar Desktop --}}
        <aside class="no-print hidden md:flex md:flex-col bg-brand-900 shrink-0 sticky top-0 h-screen {{ $sidebarCompact ? 'md:w-52' : 'md:w-64' }}">
            {!! $sidebarHtml !!}
        </aside>

        {{-- Drawer Mobile --}}
        <div x-show="drawerOpen" style="display:none;" class="no-print fixed inset-0 z-50 md:hidden flex">
            <div class="fixed inset-0 bg-slate-900/60" @click="drawerOpen = false"></div>
            <aside class="relative w-64 max-w-[80vw] bg-brand-900 flex flex-col h-full z-10 shadow-xl">
                <button type="button" @click="drawerOpen = false" class="absolute top-4 right-3 text-blue-100 hover:text-white p-1" aria-label="Tutup menu">✕</button>
                {!! $sidebarHtml !!}
            </aside>
        </div>

        <div class="flex-1 flex flex-col min-w-0">
            {{-- Top Header --}}
            <header class="no-print bg-white border-b border-slate-200 px-4 md:px-6 py-3.5 flex items-center justify-between gap-4 sticky top-0 z-30">
                <div class="flex items-center gap-3 min-w-0">
                    <button type="button" @click="drawerOpen = true" class="md:hidden rounded-lg border border-slate-200 p-2 text-slate-700 hover:bg-slate-100" aria-label="Buka menu">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div class="min-w-0">
                        <h1 class="text-lg md:text-xl font-bold text-slate-900 truncate">@yield('title', 'Dashboard')</h1>
                        <p class="text-xs text-slate-500 truncate">@yield('subtitle', $company['name'] ?? 'SynchTech Solution Accounting')</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button @click="openScan()" type="button"
                            class="cursor-pointer inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition"
                            title="Scan QR / Cari Cepat">
                        <svg class="h-3.5 w-3.5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2m0 10v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/>
                        </svg>
                        <span class="hidden sm:inline">Scan QR</span>
                    </button>
                    @if ($role && \App\Services\RbacPolicy::canAccessSettings($role))
                        <a href="{{ route('settings.index') }}"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition">
                            <svg class="h-3.5 w-3.5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                            </svg>
                            <span class="hidden sm:inline">Setting</span>
                        </a>
                    @endif
                    <span class="hidden sm:inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        Server {{ $nodeOrigin }}
                    </span>
                </div>
            </header>

            {{-- Bar Mode Audit Khusus Developer --}}
            @if ($auditActive)
                <div class="no-print bg-amber-400 text-amber-950 text-xs font-bold px-4 py-1.5 flex flex-wrap items-center justify-between gap-2">
                    <span>MODE AUDIT DEVELOPER — Lihat halaman riil per role:</span>
                    <div class="flex flex-wrap items-center gap-1">
                        @foreach (\App\Enums\UserRole::cases() as $switchRole)
                            <form method="POST" action="{{ route('audit.switch-role') }}" class="inline">
                                @csrf
                                <input type="hidden" name="role" value="{{ $switchRole->value }}">
                                <button type="submit"
                                    class="cursor-pointer rounded-md px-2.5 py-1 text-[11px] font-bold transition border {{ $role === $switchRole ? 'bg-amber-950 text-amber-50 border-amber-950 shadow-sm' : 'bg-amber-200/90 hover:bg-white text-amber-950 border-amber-600/30' }}">
                                    {{ $switchRole->label() }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Banner Pengingat Servis Proaktif (Dismissible) --}}
            @if ($reminderSummaryGlobal['total'] > 0 && !request()->routeIs('reminders.*'))
                <div x-show="!bannerDismissed" class="no-print bg-rose-50 border-b border-rose-200 px-4 md:px-6 py-2 flex flex-wrap items-center justify-between gap-2 text-xs text-rose-900">
                    <a href="{{ route('reminders.index') }}" class="inline-flex items-center gap-2 font-medium hover:underline">
                        <svg class="h-3.5 w-3.5 text-rose-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span>
                            <strong>{{ $reminderSummaryGlobal['total'] }} pengingat servis:</strong>
                            {{ $reminderSummaryGlobal['belum_digarap_count'] }} belum digarap,
                            {{ $reminderSummaryGlobal['terlambat_count'] }} terlambat,
                            {{ $reminderSummaryGlobal['belum_diambil_count'] }} belum diambil &gt; 7 hari →
                        </span>
                    </a>
                    <button type="button" @click="bannerDismissed = true" class="cursor-pointer text-rose-500 hover:text-rose-800 p-0.5" aria-label="Sembunyikan">✕</button>
                </div>
            @endif

            <main class="flex-1 p-4 md:p-6 max-w-7xl w-full mx-auto">
                @if (session('status'))
                    <div class="no-print mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif
                @if (session('error'))
                    <div class="no-print mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-800">
                        {{ session('error') }}
                    </div>
                @endif
                @if ($errors->any())
                    <div class="no-print mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-800">
                        <div class="font-bold mb-1">Periksa input berikut:</div>
                        <ul class="list-disc pl-5 space-y-0.5">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Modal Scan QR / Cari Cepat --}}
    <div x-show="scanModal" style="display:none;" class="no-print fixed inset-0 z-50 flex items-start justify-center bg-slate-900/60 p-4 pt-20"
         @keydown.escape.window="scanModal = false">
        <div @click.outside="scanModal = false" class="w-full max-w-lg rounded-xl bg-white p-5 shadow-2xl">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-bold text-slate-900">Scan QR / Cari Cepat</h3>
                <button @click="scanModal = false" class="text-slate-500 hover:text-slate-800 cursor-pointer">✕</button>
            </div>
            <div class="flex gap-2">
                <input x-ref="scanInput" x-model="scanQuery" @input.debounce.250ms="runScan()" @keydown.enter.prevent="runScan()"
                       type="text" placeholder="Ketik atau scan kode Tiket, DEV-..., PART-..., WAR-..., SKU, Nama..."
                       class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                <button @click="runScan()" type="button" class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 px-4 py-2 text-xs font-semibold text-white">Cari</button>
            </div>
            <div class="mt-3 max-h-72 overflow-y-auto divide-y divide-slate-100 text-xs">
                <template x-if="scanLoading">
                    <div class="py-4 text-center text-slate-500">Mencari...</div>
                </template>
                <template x-for="r in scanResults" :key="r.type + r.code">
                    <a :href="r.url" class="flex items-center justify-between py-2.5 px-2 hover:bg-slate-50 rounded">
                        <div>
                            <div class="font-semibold text-slate-900" x-text="r.title"></div>
                            <div class="font-mono text-[11px] text-slate-500" x-text="r.code"></div>
                        </div>
                        <span class="rounded bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-700" x-text="r.type"></span>
                    </a>
                </template>
                <template x-if="!scanLoading && scanQuery.trim() !== '' && scanResults.length === 0">
                    <div class="py-4 text-center text-slate-500">Tidak ditemukan data yang cocok.</div>
                </template>
            </div>
        </div>
    </div>
</body>
</html>
