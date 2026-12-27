@extends('layouts.app')

@section('title', 'Dashboard & Lembar Kerja Teknisi')
@section('subtitle', 'Pengambilan pekerjaan/tiket, diagnosa board-level, pemasangan part & SOP Running Test')

@section('content')
<div x-data="{ scanFilter: '' }">
    {{-- Scan / Cari Cepat QR Unit --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xs">
        <svg class="h-4 w-4 text-brand-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2m0 10v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/>
        </svg>
        <input type="text" x-model="scanFilter" placeholder="Scan QR Stiker Unit (DEV-...) / No. Tiket / Merk / Model..."
               class="flex-1 min-w-[220px] rounded-lg border border-slate-300 px-3 py-1.5 text-xs focus:border-brand-500 focus:outline-none">
        <button type="button" x-show="scanFilter" @click="scanFilter = ''" class="cursor-pointer rounded border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</button>
    </div>

    {{-- KPI Khusus Teknisi (Tanpa Data Keuangan/Admin) --}}
    <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-brand-200 bg-brand-900 p-4 text-white">
            <p class="text-xs text-blue-200">Bursa Antrean (Siap Diambil)</p>
            <p class="mt-1 text-2xl font-bold">{{ $techStats['open_pool_count'] ?? $openPool->count() }}</p>
            <p class="mt-0.5 text-[11px] text-blue-200">status MASUK</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Sedang Dikerjakan</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">{{ $techStats['my_active_count'] ?? $myTickets->count() }}</p>
            <p class="mt-0.5 text-[11px] text-slate-500">pekerjaan aktif</p>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-xs text-amber-800">Menunggu Part</p>
            <p class="mt-1 text-2xl font-bold text-amber-700">{{ $techStats['waiting_part_count'] ?? 0 }}</p>
            <p class="mt-0.5 text-[11px] text-amber-700">order / indent</p>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
            <p class="text-xs text-emerald-800">Selesai Hari Ini</p>
            <p class="mt-1 text-2xl font-bold text-emerald-700">{{ $techStats['done_today_count'] ?? 0 }}</p>
            <p class="mt-0.5 text-[11px] text-emerald-700">lolos QC</p>
        </div>
    </div>

    {{-- Bursa Pengambilan Pekerjaan / Tiket --}}
    <div class="mb-6 rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-slate-900">Bursa Pengambilan Pekerjaan / Tiket (Status: MASUK)</h2>
            <span class="rounded-full bg-brand-50 border border-brand-200 px-2.5 py-0.5 text-[11px] font-bold text-brand-700">{{ $openPool->count() }} tersedia</span>
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
            @forelse ($openPool as $t)
                @php $poolHay = strtolower($t->ticket_number.' '.($t->device?->device_code ?? '').' '.($t->brand?->name ?? '').' '.$t->device_model); @endphp
                <div x-show="!scanFilter.trim() || @js($poolHay).includes(scanFilter.trim().toLowerCase())"
                     class="rounded-lg border border-slate-200 p-3 text-xs flex flex-col justify-between gap-2">
                    <div class="flex items-start gap-2.5">
                        @php $poolQr = $t->device?->device_code ?? $t->receipt_qr_code ?: $t->ticket_number; @endphp
                        <img src="{{ route('qr.svg', ['code' => $poolQr]) }}" alt="QR" class="h-9 w-9 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-slate-900">{{ $t->ticket_number }}</div>
                            <div class="font-mono text-[10px] text-slate-500">{{ $t->device?->device_code }}</div>
                            <div class="font-semibold text-slate-800">{{ $t->brand?->name }} {{ $t->device_model }}</div>
                            <div class="text-slate-600 mt-1">{{ $t->initial_complaint }}</div>
                            <div class="text-[10px] text-slate-500 mt-1"><strong>Kelengkapan:</strong> {{ $t->accessories_included ?: '-' }}</div>
                            <div class="text-[10px] text-slate-500"><strong>Kondisi:</strong> {{ $t->physical_condition_notes ?: '-' }}</div>
                            @if ($t->estimated_duration)
                                <div class="text-[10px] text-brand-700 mt-0.5"><strong>Target:</strong> {{ $t->estimated_duration }}</div>
                            @endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('technician.claim', $t->id) }}">
                        @csrf
                        <button type="submit" class="w-full cursor-pointer rounded bg-brand-600 py-1.5 font-semibold text-white hover:bg-brand-700">
                            Ambil / Klaim Pekerjaan
                        </button>
                    </form>
                </div>
            @empty
                <p class="text-xs text-slate-400">Tidak ada tiket menunggu di bursa antrean.</p>
            @endforelse
        </div>
    </div>

    {{-- Pekerjaan Saya (Sedang Dikerjakan) --}}
    <div class="mb-2 text-sm font-bold text-slate-900">Pekerjaan Saya (Sedang Dikerjakan)</div>
    <div class="space-y-4">
        @forelse ($myTickets as $t)
            @php
                $myHay = strtolower($t->ticket_number.' '.($t->device?->device_code ?? '').' '.($t->brand?->name ?? '').' '.$t->device_model);
                $prevHistory = $t->device_id ? ($deviceHistories->get($t->device_id) ?? collect())->where('id', '!=', $t->id)->values() : collect();
            @endphp
            <div x-show="!scanFilter.trim() || @js($myHay).includes(scanFilter.trim().toLowerCase())"
                 class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs text-xs" x-data="{ tab: 'diagnosa' }">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3 mb-3">
                    <div class="flex items-start gap-2.5">
                        @php $myQr = $t->device?->device_code ?? $t->receipt_qr_code ?: $t->ticket_number; @endphp
                        <img src="{{ route('qr.svg', ['code' => $myQr]) }}" alt="QR" class="h-10 w-10 rounded border border-slate-200 bg-white p-0.5 shrink-0">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-bold text-slate-900">{{ $t->ticket_number }}</span>
                                <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $t->status->badgeClass() }}">{{ $t->status->adminLabel() }}</span>
                                <span class="font-mono text-[10px] text-slate-500">{{ $t->device?->device_code }}</span>
                            </div>
                            <div class="text-slate-700 mt-0.5"><strong>{{ $t->brand?->name }} {{ $t->device_model }}</strong> — {{ $t->initial_complaint }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                <strong>Kelengkapan:</strong> {{ $t->accessories_included ?: '-' }} •
                                <strong>Kondisi Masuk:</strong> {{ $t->physical_condition_notes ?: '-' }}
                            </div>
                            @if ($prevHistory->isNotEmpty())
                                <div class="mt-1.5 rounded bg-amber-50 border border-amber-200 px-2 py-1 text-[10px] text-amber-900">
                                    <strong>Riwayat Unit Sebelumnya ({{ $prevHistory->count() }}x):</strong>
                                    @foreach ($prevHistory->take(3) as $ph)
                                        <span class="mr-2">{{ $ph->created_at?->format('d M Y') }}: {{ $ph->diagnosis_action ?: $ph->initial_complaint }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="flex gap-1.5 shrink-0">
                        <button type="button" @click="tab = 'diagnosa'" :class="tab==='diagnosa' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'" class="cursor-pointer rounded px-2.5 py-1 font-semibold">Diagnosa</button>
                        <button type="button" @click="tab = 'part'" :class="tab==='part' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'" class="cursor-pointer rounded px-2.5 py-1 font-semibold">Part</button>
                        <button type="button" @click="tab = 'qc'" :class="tab==='qc' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'" class="cursor-pointer rounded px-2.5 py-1 font-semibold">QC / Selesai</button>
                    </div>
                </div>

                {{-- Diagnosa --}}
                <form x-show="tab==='diagnosa'" method="POST" action="{{ route('technician.diagnosis', $t->id) }}" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    @csrf
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Kerusakan *</label>
                        <select name="diagnosis_damage" required class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Kerusakan --</option>
                            @foreach (['Short 19V/3V-5V','No Power / Mati Total','No Display','BIOS/EC Corrupt','Keyboard Error','LCD Pecah/Garis','Baterai Drop','Engsel/Casing'] as $opt)
                                <option value="{{ $opt }}" @selected($t->diagnosis_damage === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Tindakan *</label>
                        <select name="diagnosis_action" required class="w-full rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Tindakan --</option>
                            @foreach (['Ganti IC, Jumper Jalur','Reball / Reflow','Flash BIOS/EC','Ganti Sparepart','Pembersihan & Repaste','Servis Jalur Charging'] as $opt)
                                <option value="{{ $opt }}" @selected($t->diagnosis_action === $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Kode Lokasi IC *</label>
                        <input type="text" name="diagnosis_ic_location" required value="{{ $t->diagnosis_ic_location }}" placeholder="mis. PU401 / U21 / Non-IC"
                               class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                    <div class="sm:col-span-2">
                        <input type="text" name="diagnosis_notes" value="{{ $t->diagnosis_notes }}" placeholder="Catatan teknis tambahan..."
                               class="w-full rounded border border-slate-300 px-2.5 py-1.5">
                    </div>
                    <button type="submit" class="cursor-pointer rounded bg-blue-600 px-3 py-1.5 font-semibold text-white hover:bg-blue-700">Simpan Diagnosa</button>
                </form>

                {{-- Part: Reserve / Request --}}
                <div x-show="tab==='part'" style="display:none;" class="space-y-3">
                    <form method="POST" action="{{ route('technician.reserve-part', $t->id) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2 rounded bg-slate-50 p-3">
                        @csrf
                        <input type="text" name="qr_code" placeholder="Scan QR PART-... (opsional)" class="rounded border border-slate-300 bg-white px-2 py-1.5">
                        <select name="item_id" class="rounded border border-slate-300 bg-white px-2 py-1.5">
                            <option value="">-- Atau pilih stok gudang --</option>
                            @foreach ($spareparts as $sp)
                                <option value="{{ $sp->id }}">{{ $sp->standardized_name }} (Avail: {{ $sp->stock_available }})</option>
                            @endforeach
                        </select>
                        <input type="number" name="quantity" value="" placeholder="Qty (mis. 1)" min="1" class="rounded border border-slate-300 bg-white px-2 py-1.5">
                        <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-3 py-1.5 font-semibold text-white">Pasang / Reserve</button>
                    </form>

                    @if ($t->partUsages->where('usage_status.value', '!=', 'UNRESERVED')->isNotEmpty())
                        <div class="space-y-1">
                            @foreach ($t->partUsages as $u)
                                @if ($u->usage_status->value !== 'UNRESERVED')
                                    <div class="flex items-center justify-between gap-2 rounded border border-slate-200 px-3 py-1.5">
                                        <div class="flex items-center gap-2 min-w-0">
                                            @if ($u->item?->sku)
                                                <img src="{{ route('qr.svg', ['code' => $u->item->sku]) }}" alt="QR" class="h-6 w-6 rounded border bg-white p-0.5 shrink-0">
                                            @endif
                                            <span class="truncate">{{ $u->item?->standardized_name }} (x{{ $u->quantity }}) — <strong>{{ $u->usage_status->value }}</strong></span>
                                        </div>
                                        @if (in_array($u->usage_status->value, ['RESERVED','INSTALLED']))
                                            <form method="POST" action="{{ route('technician.unreserve', $u->id) }}" class="flex gap-1 shrink-0">
                                                @csrf
                                                <input type="text" name="reason" required placeholder="Alasan batal" class="rounded border border-slate-300 px-2 py-0.5 text-[11px]">
                                                <button type="submit" class="cursor-pointer rounded bg-rose-600 px-2 py-0.5 text-[11px] font-semibold text-white">Batal Pasang</button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('technician.request-part', $t->id) }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2 border-t border-slate-100 pt-3">
                        @csrf
                        <select name="category_id" required class="rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Kategori --</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                        <select name="brand_id" class="rounded border border-slate-300 px-2 py-1.5">
                            <option value="">-- Pilih Merk / Universal --</option>
                            @foreach ($brands as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="series_spec" required placeholder="Seri / Spek part yang diminta" class="rounded border border-slate-300 px-2 py-1.5">
                        <input type="number" name="quantity" value="" placeholder="Qty (mis. 1)" required min="1" class="rounded border border-slate-300 px-2 py-1.5">
                        <button type="submit" class="sm:col-span-4 cursor-pointer rounded bg-amber-600 px-3 py-1.5 font-semibold text-white">Ajukan Request Part (ke Admin / SPV)</button>
                    </form>
                </div>

                {{-- QC / Running Test / Selesai --}}
                <div x-show="tab==='qc'" style="display:none;" class="flex flex-wrap gap-2 items-center">
                    <form method="POST" action="{{ route('technician.running-test', $t->id) }}">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded bg-indigo-600 px-4 py-2 font-semibold text-white hover:bg-indigo-700">Mulai Running Test (QC)</button>
                    </form>
                    <form method="POST" action="{{ route('technician.finish', $t->id) }}">
                        @csrf
                        <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-4 py-2 font-semibold text-white hover:bg-emerald-700">Lolos QC → Selesai</button>
                    </form>
                    <form method="POST" action="{{ route('technician.finish', $t->id) }}" class="flex gap-1.5 ml-auto">
                        @csrf
                        <input type="hidden" name="is_interrupted" value="1">
                        <input type="text" name="interruption_reason" required placeholder="Alasan interupsi urgent..." class="rounded border border-amber-300 px-2.5 py-1.5">
                        <button type="submit" class="cursor-pointer rounded bg-amber-600 px-3 py-1.5 font-semibold text-white">Interupsi Selesai</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-slate-200 bg-white p-8 text-center text-xs text-slate-400">
                Belum ada tiket yang sedang dikerjakan. Ambil tiket dari bursa antrean di atas.
            </div>
        @endforelse
    </div>
</div>
@endsection
