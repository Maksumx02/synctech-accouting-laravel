@php
    $steps = [
        ['label' => 'Diterima', 'codes' => ['MASUK']],
        ['label' => 'Sedang Dicek', 'codes' => ['DIKERJAKAN', 'DIAGNOSA']],
        ['label' => 'Menunggu Part', 'codes' => ['MENUNGGU_PART']],
        ['label' => 'Perbaikan', 'codes' => ['PERBAIKAN']],
        ['label' => 'Quality Control Akhir', 'codes' => ['RUNNING_TEST']],
        ['label' => 'Selesai Siap Diambil', 'codes' => ['SELESAI']],
        ['label' => 'Sudah Diambil', 'codes' => ['LUNAS']],
    ];
    $currentStepIndex = -1;
    if (!empty($tracking)) {
        foreach ($steps as $idx => $s) {
            if (in_array($tracking['status_code'], $s['codes'], true)) {
                $currentStepIndex = $idx;
                break;
            }
        }
    }
    $uiPrefs = \App\Models\AppSetting::getValue('ui_preferences', ['accent' => 'blue']);
    $theme = $uiPrefs['accent'] ?? 'blue';
    $titleCode = $tracking['ticket_number'] ?? ($invoice?->invoice_number ?? '-');
    $invStatusLabel = $invoice ? match ($invoice->status->value) {
        'PAID' => 'Lunas',
        'UNPAID' => 'Belum Lunas',
        'PARTIAL' => 'Sebagian',
        'VOIDED' => 'Batal',
        default => $invoice->status->value,
    } : null;
    $maskedInvPhone = null;
    if ($invoice?->customer?->phone) {
        $p = $invoice->customer->phone;
        $maskedInvPhone = strlen($p) > 6 ? substr($p, 0, 4).'****'.substr($p, -3) : $p;
    }
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="{{ $theme === 'blue' ? '' : $theme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pelacakan &amp; Garansi {{ $titleCode }} — {{ $company['name'] ?? 'SynchTech Solution' }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-slate-100 min-h-screen py-8 px-4 antialiased">
    <div class="mx-auto max-w-2xl space-y-4">
        <div class="rounded-2xl bg-brand-900 p-6 text-white text-center shadow-lg">
            <div class="text-xs uppercase tracking-widest text-blue-200">{{ $company['name'] ?? 'SynchTech Solution' }}</div>
            <h1 class="mt-1 font-mono text-xl font-bold">{{ $titleCode }}</h1>
            <div class="mt-3 inline-block rounded-full bg-brand-600 px-4 py-1 text-sm font-bold shadow-sm">
                {{ $tracking['status_label'] ?? ('Faktur: '.$invStatusLabel) }}
            </div>
        </div>

        {{-- Stepper Progres 7 Tahap (jika ada tiket servis) --}}
        @if ($tracking && $tracking['status_code'] !== 'BATAL')
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3">Progres Pengerjaan</h2>
                <div class="grid grid-cols-7 gap-1 text-center">
                    @foreach ($steps as $idx => $s)
                        @php
                            $done = $currentStepIndex > $idx;
                            $active = $currentStepIndex === $idx;
                        @endphp
                        <div class="flex flex-col items-center gap-1">
                            <div class="h-6 w-6 rounded-full flex items-center justify-center text-[10px] font-bold
                                {{ $done ? 'bg-emerald-500 text-white' : ($active ? 'bg-brand-600 text-white ring-4 ring-brand-100' : 'bg-slate-200 text-slate-500') }}">
                                {{ $done ? '✓' : ($idx + 1) }}
                            </div>
                            <span class="text-[9px] leading-tight {{ $active ? 'font-bold text-brand-700' : 'text-slate-500' }}">
                                {{ $s['label'] }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($tracking)
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200 text-xs space-y-2.5">
                <div class="flex justify-between"><span class="text-slate-500">Perangkat</span><span class="font-semibold">{{ $tracking['device_brand'] }} {{ $tracking['device_model'] }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Telepon Pelanggan</span><span class="font-mono">{{ $tracking['masked_phone'] }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Keluhan</span><span class="font-medium text-right max-w-xs">{{ $tracking['initial_complaint'] }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Kelengkapan</span><span class="text-right max-w-xs">{{ $tracking['accessories_included'] ?: '-' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Estimasi Selesai</span><span>{{ $tracking['estimated_duration'] ?: '-' }}</span></div>
                @if ($tracking['estimated_total'])
                    <div class="flex justify-between border-t border-slate-100 pt-2"><span class="text-slate-500">Estimasi Biaya</span><span class="font-bold">{{ \App\Support\Money::formatRp($tracking['estimated_total']) }}</span></div>
                @endif
                <div class="flex justify-between"><span class="text-slate-500">DP Sudah Dibayar</span><span class="font-bold text-emerald-700">{{ \App\Support\Money::formatRp($tracking['dp_paid_total']) }}</span></div>
            </div>

            @if (!empty($tracking['approved_parts']))
                <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200 text-xs">
                    <h2 class="font-bold text-slate-900 mb-2">Sparepart Terpasang</h2>
                    <div class="divide-y divide-slate-100">
                        @foreach ($tracking['approved_parts'] as $part)
                            <div class="flex justify-between py-1.5">
                                <span>{{ $part['name'] }} (x{{ $part['quantity'] }})</span>
                                <span class="font-semibold">{{ \App\Support\Money::formatRp($part['sell_price']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif

        {{-- Info Faktur & Status Garansi (otomatis tampil jika sudah diterbitkan nota) --}}
        @if ($invoice)
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200 text-xs space-y-3">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                    <div>
                        <h2 class="font-bold text-slate-900 text-sm">Faktur &amp; Status Garansi</h2>
                        <div class="font-mono text-[11px] text-slate-500">{{ $invoice->invoice_number }} • {{ $invoice->created_at?->format('d M Y') }}</div>
                    </div>
                    <span class="rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $invoice->status->value === 'PAID' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ $invStatusLabel }}
                    </span>
                </div>
                @if (!$tracking && $invoice->customer)
                    <div class="flex justify-between"><span class="text-slate-500">Pelanggan</span><span class="font-semibold">{{ $invoice->customer->full_name }} ({{ $maskedInvPhone }})</span></div>
                @endif
                <div class="divide-y divide-slate-100">
                    @foreach ($invoice->items as $line)
                        @php
                            $exp = $line->warranty_expires_at ? \Carbon\Carbon::parse($line->warranty_expires_at) : null;
                            $hasWarranty = (int) $line->warranty_days > 0 && $exp;
                            $isActive = $hasWarranty && $exp->endOfDay()->isFuture();
                        @endphp
                        <div class="py-2 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-900">{{ $line->description }}</div>
                                <div class="text-[10px] text-slate-500">
                                    Qty {{ $line->quantity }} • {{ \App\Support\Money::formatRp($line->line_total) }}
                                    @if ($hasWarranty)
                                        • s/d {{ $exp->format('d M Y') }}
                                    @endif
                                </div>
                            </div>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold shrink-0 {{ !$hasWarranty ? 'bg-slate-100 text-slate-500' : ($isActive ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-700') }}">
                                {{ !$hasWarranty ? 'Tanpa Garansi' : ($isActive ? 'Garansi Aktif' : 'Berakhir') }}
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-slate-100 pt-2 flex justify-between font-bold text-slate-900">
                    <span>Total Faktur</span>
                    <span>{{ \App\Support\Money::formatRp($invoice->grand_total) }}</span>
                </div>
            </div>
        @endif

        @if ($tracking)
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200 text-xs">
                <h2 class="font-bold text-slate-900 mb-3">Riwayat Progres</h2>
                <ol class="border-l-2 border-brand-100 pl-4 space-y-3">
                    @foreach ($tracking['status_history'] as $h)
                        <li>
                            <div class="font-bold text-slate-900">{{ $h['status_label'] }}</div>
                            @if ($h['notes'])
                                <div class="text-slate-600">{{ $h['notes'] }}</div>
                            @endif
                            <div class="text-[10px] text-slate-400">{{ \Carbon\Carbon::parse($h['changed_at'])->format('d M Y H:i') }}</div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif

        <div class="text-center text-[11px] text-slate-500">
            {{ $company['address'] ?? '' }} • CP: {{ $company['cp1'] ?? '' }}
        </div>
    </div>
</body>
</html>
