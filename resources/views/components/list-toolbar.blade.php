@props([
    'newLabel' => 'Baru',
    'newClick' => null,
    'showDesign' => false,
    'searchValue' => '',
    'searchPlaceholder' => 'Cari nomor / nama...',
    'actionUrl' => null,
])

<div class="no-print bg-white rounded-xl border border-slate-200 px-3 py-2.5 flex flex-wrap items-center justify-between gap-2 mb-4">
    <div class="flex flex-wrap items-center gap-1.5">
        @if ($newClick)
            <button type="button" @click="{{ $newClick }}"
                    class="cursor-pointer rounded-lg bg-brand-600 hover:bg-brand-700 text-white px-3 py-1.5 text-xs font-semibold flex items-center gap-1.5 transition">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                {{ $newLabel }}
            </button>
        @endif

        <button type="button" onclick="window.print()"
                class="cursor-pointer rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 px-3 py-1.5 text-xs font-medium flex items-center gap-1.5 transition">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Cetak
        </button>

        @if ($showDesign && auth()->user() && \App\Services\RbacPolicy::canManageCompanySettings(auth()->user()->role))
            <a href="{{ route('settings.form-designer') }}"
               class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 px-3 py-1.5 text-xs font-medium flex items-center gap-1.5 transition">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                Desain Formulir
            </a>
        @endif

        <a href="{{ $actionUrl ?? url()->current() }}"
           class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 px-2.5 py-1.5 text-xs font-medium flex items-center gap-1 transition"
           title="Perbarui data">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            Perbarui
        </a>

        {{ $slot }}
    </div>

    <form method="GET" action="{{ $actionUrl ?? url()->current() }}" class="flex items-center gap-1.5 w-full sm:w-auto">
        <div class="relative flex-1 sm:w-64">
            <svg class="h-3.5 w-3.5 text-slate-400 absolute left-2.5 top-2" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input name="q" value="{{ $searchValue }}" placeholder="{{ $searchPlaceholder }}"
                   class="w-full rounded-lg border border-slate-300 pl-8 pr-3 py-1.5 text-xs focus:border-brand-500 focus:outline-none">
        </div>
        <button type="button" @click="$dispatch('synchtech:open-scan')"
                class="cursor-pointer rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 px-2.5 py-1.5 text-xs font-medium flex items-center gap-1 shrink-0 transition"
                title="Scan kode barcode / QR">
            <svg class="h-3.5 w-3.5 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2m0 10v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/></svg>
            <span class="hidden sm:inline">Scan</span>
        </button>
    </form>
</div>
