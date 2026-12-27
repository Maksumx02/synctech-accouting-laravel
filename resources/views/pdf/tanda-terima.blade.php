<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tanda Terima {{ $ticket->ticket_number }}</title>
    @php
        $marginMm = (float) ($template['margin_mm'] ?? 8);
        $headerH = (float) ($template['header_height_mm'] ?? 42);
        $footerH = (float) ($template['footer_height_mm'] ?? 28);
        $baseFont = (float) ($template['base_font_px'] ?? 9);
        $accent = $template['accent_color'] ?? '#111827';
        $paperSize = strtoupper((string) ($template['paper_size'] ?? 'A5'));
        $orientation = strtolower((string) ($template['orientation'] ?? 'landscape'));
        $paperH = match ($paperSize) {
            '80MM' => 200.0,
            '1_3_A4' => $orientation === 'portrait' ? 210.0 : 99.0,
            'A6' => $orientation === 'portrait' ? 148.0 : 105.0,
            'A4' => $orientation === 'portrait' ? 297.0 : 210.0,
            default => $orientation === 'portrait' ? 210.0 : 148.0,
        };

        $tableCols = collect($template['table_columns'] ?? [])->filter(fn ($c) => ! empty($c['visible']))->values();
        $isLegacyKv = $tableCols->contains(fn ($c) => ($c['key'] ?? '') === 'field');

        $variant = (string) ($template['style_variant'] ?? ($paperSize === '80MM' ? 'thermal' : (str_contains(strtolower((string) ($template['id'] ?? '')), 'modern') ? 'modern' : 'accurate')));
        $isModern = $variant === 'modern';
        $isThermal = $paperSize === '80MM' || $variant === 'thermal';
        $bodyH = $isThermal ? 0.0 : max(20.0, $paperH - ($marginMm * 2) - $headerH - $footerH - 5.0);

        $ts = array_merge([
            'header_bg' => $isModern ? 'accent' : 'transparent',
            'header_text_color' => $isModern ? '#ffffff' : '#111827',
            'header_bold' => $isModern,
            'header_border_top' => false,
            'header_border_bottom' => true,
            'outer_border' => false,
            'row_border' => $isModern,
            'col_border_mode' => 'none',
            'border_color' => $isModern ? '#cbd5e1' : '#111827',
            'border_width_pt' => $isModern ? 0.5 : 0.6,
            'font_size' => 8.5,
            'padding_y' => $isModern ? 3.5 : 3,
            'min_body_height_mm' => 0,
        ], is_array($template['table_style'] ?? null) ? $template['table_style'] : []);

        $bWidth = max(0.25, (float) ($ts['border_width_pt'] ?? 0.6));
        $bColorRaw = (string) ($ts['border_color'] ?? '#111827');
        $bColor = $bColorRaw === 'accent' ? $accent : $bColorRaw;
        $bRule = "{$bWidth}pt solid {$bColor}";
        $tblFont = max(6.0, (float) ($ts['font_size'] ?? max(7.0, $baseFont - 0.5)));
        $tblPadY = max(1.0, (float) ($ts['padding_y'] ?? 3));
        $colBorderMode = (string) ($ts['col_border_mode'] ?? 'none');
        $customBodyH = (float) ($ts['min_body_height_mm'] ?? 0);
        $effectiveBodyH = $customBodyH > 0 ? $customBodyH : $bodyH;
        $tblOuterStyle = ! empty($ts['outer_border']) ? "border:{$bRule};" : 'border:none;';
        $hdrBgRaw = (string) ($ts['header_bg'] ?? 'transparent');
        $hdrBg = $hdrBgRaw === 'accent' ? $accent : $hdrBgRaw;
        $hdrTxt = (string) ($ts['header_text_color'] ?? '#111827');
        $hdrWeight = ! empty($ts['header_bold']) ? 'bold' : 'normal';
        $hdrBorderTop = ! empty($ts['header_border_top']) ? "border-top:{$bRule};" : 'border-top:none;';
        $hdrBorderBottom = ! empty($ts['header_border_bottom']) ? "border-bottom:{$bRule};" : 'border-bottom:none;';
        $tdRowBorder = ! empty($ts['row_border']) ? "border-bottom:{$bRule};" : 'border-bottom:none;';

        $unitName = trim((data_get($ticket, 'deviceType.name') ?? '').' '.(data_get($ticket, 'brand.name') ?? '').' '.(data_get($ticket, 'device_model') ?? ''));
        if ($unitName === '') {
            $unitName = '-';
        }

        $receiveDate = $ticket->created_at
            ? \Carbon\Carbon::parse($ticket->created_at)->locale('id')->translatedFormat('j M Y')
            : now()->locale('id')->translatedFormat('j M Y');

        $deviceCode = data_get($ticket, 'device.device_code') ?? data_get($ticket, 'unit_qr_code');
        $assetLabel = data_get($ticket, 'asset_label') ?? data_get($ticket, 'device.asset_label');
        $unitLeft = data_get($ticket, 'unit_left_at_shop', true);
        $indentPart = data_get($ticket, 'indent_part_name');
        $partReqList = collect(data_get($ticket, 'partRequests', []))->filter(function ($r) {
            $st = data_get($r, 'status');
            $val = $st instanceof \BackedEnum ? $st->value : (string) $st;
            return ! in_array($val, ['REJECTED', 'CANCELLED'], true);
        });
        $activePartOrderLabel = $partReqList
            ->map(fn ($r) => trim((string) data_get($r, 'standardized_part_name')).((int) data_get($r, 'quantity', 1) > 1 ? ' (x'.(int) data_get($r, 'quantity', 1).')' : ''))
            ->filter()
            ->implode(', ');
        if ($activePartOrderLabel === '' && ! empty($indentPart)) {
            $activePartOrderLabel = (string) $indentPart;
        }
        $estServiceFee = (float) data_get($ticket, 'estimated_service_fee', 0);
        $estPartCost = (float) data_get($ticket, 'estimated_part_cost', 0);
        $estTotal = $estServiceFee + $estPartCost;
        $dpNotes = $ticket->downPaymentNotes ?? collect();
        $dpTotal = $dpNotes->filter(function ($d) {
            $st = $d->status ?? null;
            $val = $st instanceof \BackedEnum ? $st->value : (string) $st;
            return ! in_array($val, ['VOID', 'VOIDED'], true);
        })->sum(fn ($d) => (float) ($d->amount ?? 0));

        $hasAccessoriesCol = $tableCols->contains(fn ($c) => ($c['key'] ?? '') === 'accessories');

        $descMeta = [];
        if (! $hasAccessoriesCol) {
            if (! empty($ticket->accessories_included)) {
                $descMeta[] = 'Kelengkapan: '.$ticket->accessories_included;
            }
            if (! empty($ticket->physical_condition_notes)) {
                $descMeta[] = 'Kondisi: '.$ticket->physical_condition_notes;
            }
        }
        if (! empty($ticket->estimated_duration)) {
            $descMeta[] = 'Estimasi Selesai: '.$ticket->estimated_duration;
        }

        $detailRows = [
            ['label' => 'Perangkat / Unit', 'value' => $unitName.($deviceCode ? " ({$deviceCode})" : '')],
            ['label' => 'Status Penitipan', 'value' => $unitLeft ? 'Unit Ditinggal di Toko' : ('Dibawa Pulang'.($indentPart ? " (Indent: {$indentPart})" : ' (Indent Part)'))],
            ['label' => 'Kelengkapan', 'value' => $ticket->accessories_included ?: '-'],
            ['label' => 'Keluhan Awal', 'value' => $ticket->initial_complaint],
            ['label' => 'Kondisi Fisik Masuk', 'value' => $ticket->physical_condition_notes ?: '-'],
            ['label' => 'Estimasi Selesai', 'value' => $ticket->estimated_duration ?: '-'],
            ['label' => 'Estimasi Biaya', 'value' => \App\Support\Money::formatRp($estTotal)],
        ];
    @endphp
    <style>
        @page { margin: {{ $marginMm }}mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $baseFont }}px; color: #111827; margin: 0; padding: 0; }
        .band { position: relative; width: 100%; overflow: hidden; }
        .el { position: absolute; overflow: hidden; line-height: 1.28; }
        table.acc-items { width: 100%; border-collapse: collapse; margin: 1mm 0 2mm 0; }
        table.acc-items th {
            padding: {{ $tblPadY }}px 4px;
            font-size: {{ $tblFont }}px;
            text-align: center;
        }
        table.acc-items td {
            padding: {{ $tblPadY }}px 5px;
            font-size: {{ $tblFont }}px;
            vertical-align: top;
            line-height: 1.35;
        }
        table.items { width: 100%; border-collapse: collapse; margin: 2mm 0; }
        table.items th { background: {{ $accent }}; color: #ffffff; border: 0.5pt solid {{ $accent }}; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; text-align: left; }
        table.items td { border: 0.5pt solid #cbd5e1; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; vertical-align: top; }
        .muted { color: #374151; }
    </style>
</head>
<body>
    {{-- BAND 1: HEADER --}}
    <div class="band" style="height: {{ $headerH }}mm;">
        @foreach (($template['header_elements'] ?? []) as $el)
            @if (!empty($el['visible']))
                @php
                    $style = sprintf(
                        'left:%smm; top:%smm; width:%smm; height:%smm; text-align:%s; font-size:%spx; font-weight:%s;',
                        $el['x'] ?? 0, $el['y'] ?? 0, $el['w'] ?? 20, $el['h'] ?? 10,
                        $el['align'] ?? 'left', $el['font_size'] ?? $baseFont, !empty($el['bold']) ? 'bold' : 'normal'
                    );
                @endphp
                <div class="el" style="{{ $style }}">
                    @switch($el['type'] ?? '')
                        @case('logo')
                            @if (!empty($logoBase64))
                                <img src="{{ $logoBase64 }}" style="max-width:100%; max-height:100%;">
                            @endif
                            @break
                        @case('company_info')
                            @if ($isThermal)
                                <div style="font-weight:bold; font-size:1.15em; color:{{ $accent }};">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                                @if(!empty($company['address']))
                                    <div class="muted" style="font-size:0.86em;">{{ $company['address'] }}</div>
                                @endif
                                @if(!empty($company['cp1']))
                                    <div class="muted" style="font-size:0.84em;">CP: {{ $company['cp1'] }}@if(!empty($company['cp2'])) | {{ $company['cp2'] }}@endif</div>
                                @endif
                            @elseif ($isModern)
                                <div style="font-weight:bold; font-size:1.25em; color:{{ $accent }}; margin-bottom:1px;">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                                @if (!empty($company['tagline']))
                                    <div class="muted" style="font-size:0.8em; margin-bottom:1px;">{{ $company['tagline'] }}</div>
                                @endif
                                @if(!empty($company['address']))
                                    <div class="muted" style="font-size:0.86em;">{{ $company['address'] }}@if(!empty($company['city']) && !str_contains(strtolower((string)$company['address']), strtolower((string)$company['city']))), {{ $company['city'] }}@endif</div>
                                @endif
                                <div class="muted" style="font-size:0.84em;">
                                    @if(!empty($company['cp1'])) CP 1: {{ $company['cp1'] }} @endif
                                    @if(!empty($company['cp2'])) | CP 2: {{ $company['cp2'] }} @endif
                                </div>
                            @else
                                <div style="font-weight:bold; font-size:1.25em; color:{{ $accent }}; margin-bottom:1px;">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                                @if(!empty($company['address']))
                                    <div style="font-size:0.9em;">{{ $company['address'] }}</div>
                                @endif
                                @if(!empty($company['city']) && !str_contains(strtolower((string)($company['address'] ?? '')), strtolower((string)$company['city'])))
                                    <div style="font-size:0.9em;">{{ $company['city'] }}</div>
                                @endif
                                @if(!empty($company['cp1']))
                                    <div style="font-size:0.9em;">CP 1: {{ $company['cp1'] }}</div>
                                @endif
                                @if(!empty($company['cp2']))
                                    <div style="font-size:0.9em;">CP 2: {{ $company['cp2'] }}</div>
                                @endif
                            @endif
                            @break
                        @case('doc_qr')
                            @if (!empty($receiptQr))
                                <img src="{{ $receiptQr }}" style="width:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 4) }}mm; height:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 4) }}mm;">
                                <div style="font-size:5.2px; line-height:1.1;" class="muted">{{ $ticket->ticket_number }}</div>
                            @endif
                            @break
                        @case('doc_title')
                            <div style="font-weight:{{ !empty($el['bold']) ? 'bold' : 'normal' }}; color:{{ $accent }}; letter-spacing:0.2px;">{{ $el['label'] ?? 'Recv.Item' }}</div>
                            @break
                        @case('doc_meta')
                            @if ($isThermal)
                                <div>No: <strong>{{ $ticket->ticket_number }}</strong> • {{ $receiveDate }}</div>
                            @elseif ($isModern)
                                <div>No: <strong>{{ $ticket->ticket_number }}</strong></div>
                                <div>Tgl: {{ $receiveDate }}</div>
                            @else
                                <table style="width:100%; border-collapse:collapse; font-size:1em;">
                                    <tr>
                                        <td style="width:42%; padding:1px 0; white-space:nowrap;">Receipt No.</td>
                                        <td style="width:6%; padding:1px 0; text-align:center;">:</td>
                                        <td style="padding:1px 0;">{{ $ticket->ticket_number }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:1px 0; white-space:nowrap;">Receive Date</td>
                                        <td style="padding:1px 0; text-align:center;">:</td>
                                        <td style="padding:1px 0;">{{ $receiveDate }}</td>
                                    </tr>
                                </table>
                            @endif
                            @break
                        @case('customer_qr')
                            @if (!empty($customerQr))
                                <img src="{{ $customerQr }}" style="width:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm; height:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $ticket->customer?->customer_code }}</div>
                            @endif
                            @break
                        @case('customer_info')
                            @if ($isThermal)
                                <div style="border-top:0.5pt dashed #64748b; padding-top:2px; line-height:1.25;">
                                    <strong>{{ $ticket->customer?->full_name }}</strong>@if(!empty($ticket->customer?->phone)) ({{ $ticket->customer->phone }})@endif
                                    @if(!empty($ticket->customer?->address))
                                        <div class="muted" style="font-size:0.86em;">{{ $ticket->customer->address }}</div>
                                    @endif
                                </div>
                            @elseif ($isModern)
                                <div style="background:#f8fafc; border:0.5pt solid #cbd5e1; border-left:2.2pt solid {{ $accent }}; padding:3px 6px; line-height:1.35;">
                                    <div style="font-size:0.8em; font-weight:bold; color:{{ $accent }}; text-transform:uppercase;">Pelanggan</div>
                                    <div style="font-weight:bold;">{{ $ticket->customer?->full_name }}</div>
                                    <div class="muted" style="font-size:0.86em;">{{ $ticket->customer?->customer_code }}@if(!empty($ticket->customer?->phone)) • {{ $ticket->customer->phone }}@endif</div>
                                    @if(!empty($ticket->customer?->address))
                                        <div class="muted" style="font-size:0.84em;">{{ $ticket->customer->address }}</div>
                                    @endif
                                </div>
                            @else
                                <table style="width:100%; border-collapse:collapse;">
                                    <tr>
                                        <td style="width:19%; vertical-align:top; padding-top:2px; font-size:0.95em; white-space:nowrap;">Customer</td>
                                        <td style="width:4%; vertical-align:top; padding-top:2px; text-align:center;">:</td>
                                        <td style="border:0.6pt solid #111827; padding:2px 5px; background:#ffffff; line-height:1.3;">
                                            <div>{{ $ticket->customer?->full_name }}</div>
                                            @if(!empty($ticket->customer?->address))
                                                <div style="font-size:0.9em;">{{ $ticket->customer->address }}</div>
                                            @endif
                                            @if(!empty($ticket->customer?->phone))
                                                <div style="font-size:0.9em;">{{ $ticket->customer->phone }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endif
                            @break
                        @case('unit_qr')
                            @if (!empty($unitQr))
                                <img src="{{ $unitQr }}" style="width:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm; height:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $deviceCode }}</div>
                            @endif
                            @break
                        @case('unit_info')
                            <div style="background:#f8fafc; border:0.5pt solid #cbd5e1; padding:2px 4px;">
                                <strong>Perangkat:</strong> {{ $ticket->brand?->name }} {{ $ticket->device_model }}<br>
                                <span class="muted">ID: {{ $deviceCode }} • SN: {{ $ticket->serial_number ?: '-' }}</span>
                            </div>
                            @break
                        @case('custom_text')
                            {!! nl2br(e($el['label'] ?? '')) !!}
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>

    {{-- BAND 2: TABEL ITEM (Accurate Recv.Item atau Fallback Legacy) --}}
    @if ($isLegacyKv)
        <table class="items" style="{{ $tblOuterStyle }}">
            <thead>
                <tr>
                    <th style="width:28%; background:{{ $hdrBg === 'transparent' ? $accent : $hdrBg }}; color:{{ $hdrBg === 'transparent' ? '#ffffff' : $hdrTxt }}; font-weight:{{ $hdrWeight }}; {{ $hdrBorderTop }} {{ $hdrBorderBottom }}">Keterangan</th>
                    <th style="width:72%; background:{{ $hdrBg === 'transparent' ? $accent : $hdrBg }}; color:{{ $hdrBg === 'transparent' ? '#ffffff' : $hdrTxt }}; font-weight:{{ $hdrWeight }}; {{ $hdrBorderTop }} {{ $hdrBorderBottom }}">Rincian</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($detailRows as $row)
                    <tr>
                        <td style="{{ $tdRowBorder }}"><strong>{{ $row['label'] }}</strong></td>
                        <td style="{{ $tdRowBorder }}">{{ $row['value'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        @php $lastColIdx = $tableCols->count() - 1; @endphp
        <table class="acc-items" style="{{ $tblOuterStyle }}">
            <thead>
                <tr>
                    @foreach ($tableCols as $cIdx => $col)
                        @php
                            $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                            $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                            $thStyle = "width:".($col['width_pct'] ?? 25)."%; background:{$hdrBg}; color:{$hdrTxt}; font-weight:{$hdrWeight}; {$hdrBorderTop} {$hdrBorderBottom} {$rightCss}";
                        @endphp
                        <th style="{{ $thStyle }}">{{ $col['label'] ?? '' }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <tr>
                    @foreach ($tableCols as $cIdx => $col)
                        @php
                            $key = $col['key'] ?? '';
                            $align = $col['align'] ?? 'left';
                            $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                            $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                            $tdHeightCss = $effectiveBodyH > 0 ? "height:{$effectiveBodyH}mm;" : '';
                            $tdStyle = "{$tdHeightCss} text-align:{$align}; {$tdRowBorder} {$rightCss}";
                        @endphp
                        <td style="{{ $tdStyle }}">
                            @if ($key === 'item')
                                <div style="font-weight:bold;">{{ $unitName }}</div>
                                @if(!empty($deviceCode) || !empty($ticket->serial_number) || !empty($assetLabel))
                                    <div style="font-size:0.8em; margin-top:2px;" class="muted">
                                        {{ $deviceCode }}@if(!empty($ticket->serial_number)) • SN: {{ $ticket->serial_number }}@endif @if(!empty($assetLabel)) • Aset: {{ $assetLabel }}@endif
                                    </div>
                                @endif
                                <div style="font-size:0.78em; margin-top:3px; {{ $unitLeft ? 'color:#374151;' : 'color:#b45309; font-weight:bold;' }}">
                                    @if ($unitLeft)
                                        Unit Ditinggal di Toko
                                    @else
                                        Dibawa Pulang{{ $indentPart ? ' (Indent: '.$indentPart.')' : ' (Indent Part)' }}
                                    @endif
                                </div>
                                @if ($activePartOrderLabel !== '')
                                    <div style="font-size:0.78em; margin-top:2px; color:#b45309; font-weight:bold;">
                                        Order Part: {{ $activePartOrderLabel }}
                                    </div>
                                @endif
                            @elseif ($key === 'accessories')
                                <div style="margin-bottom:2px;"><strong>Kelengkapan:</strong> {{ $ticket->accessories_included ?: '-' }}</div>
                                <div class="muted" style="font-size:0.88em;"><strong>Kondisi:</strong> {{ $ticket->physical_condition_notes ?: '-' }}</div>
                            @elseif ($key === 'description')
                                <div>{{ $ticket->initial_complaint }}</div>
                                @if (!empty($descMeta))
                                    <div style="margin-top:3px; font-size:0.84em;" class="muted">
                                        @foreach ($descMeta as $line)
                                            <div>{{ $line }}</div>
                                        @endforeach
                                    </div>
                                @endif
                            @elseif ($key === 'qty')
                                1
                            @elseif ($key === 'unit')
                                Unit
                            @elseif ($key === 'amount')
                                <div style="font-weight:bold;">{{ $estTotal > 0 ? \App\Support\Money::formatRp($estTotal) : '0' }}</div>
                                @if ($estServiceFee > 0 && $estPartCost > 0)
                                    <div style="font-size:0.78em; margin-top:2px;" class="muted">
                                        Jasa: {{ number_format($estServiceFee, 0, ',', '.') }}<br>
                                        Part: {{ number_format($estPartCost, 0, ',', '.') }}
                                    </div>
                                @endif
                                @if ($dpTotal > 0)
                                    <div style="font-size:0.82em; margin-top:3px; font-weight:bold; color:#047857;">
                                        DP: {{ \App\Support\Money::formatRp($dpTotal) }}
                                    </div>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    @endif

    {{-- BAND 3: FOOTER --}}
    <div class="band" style="height: {{ $footerH }}mm;">
        @foreach (($template['footer_elements'] ?? []) as $el)
            @if (!empty($el['visible']))
                @php
                    $style = sprintf(
                        'left:%smm; top:%smm; width:%smm; height:%smm; text-align:%s; font-size:%spx; font-weight:%s;',
                        $el['x'] ?? 0, $el['y'] ?? 0, $el['w'] ?? 20, $el['h'] ?? 10,
                        $el['align'] ?? 'left', $el['font_size'] ?? $baseFont, !empty($el['bold']) ? 'bold' : 'normal'
                    );
                @endphp
                <div class="el" style="{{ $style }}">
                    @switch($el['type'] ?? '')
                        @case('tracking_qr')
                            @if (!empty($trackingQr))
                                <img src="{{ $trackingQr }}" style="width:{{ max(8, min((float)($el['w']??20), (float)($el['h']??20)) - 4) }}mm; height:{{ max(8, min((float)($el['w']??20), (float)($el['h']??20)) - 4) }}mm;">
                                <div style="font-size:6px;">Scan Lacak Progres</div>
                            @endif
                            @break
                        @case('terms')
                            @if ($isThermal)
                                <div class="muted" style="font-size:0.88em; line-height:1.25; border-top:0.5pt dashed #64748b; padding-top:2px;">{!! nl2br(e($el['label'] ?? '')) !!}</div>
                            @elseif ($isModern)
                                <div style="background:#f8fafc; border:0.5pt solid #cbd5e1; border-top:1.5pt solid {{ $accent }}; padding:3px 5px; line-height:1.3;">
                                    <div style="font-weight:bold; color:{{ $accent }}; font-size:0.92em; margin-bottom:1px;">Keterangan</div>
                                    <div class="muted" style="font-size:0.86em;">{!! nl2br(e($el['label'] ?? '')) !!}</div>
                                </div>
                            @else
                                <table style="width:100%; border-collapse:collapse; border:0.6pt solid #111827;">
                                    <tr>
                                        <td style="border-bottom:0.6pt solid #111827; padding:1.5px 4px; font-weight:bold; font-size:0.95em;">Keterangan</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:3px 4px; font-size:0.88em; line-height:1.3;">{!! nl2br(e($el['label'] ?? '')) !!}</td>
                                    </tr>
                                </table>
                            @endif
                            @break
                        @case('custom_text')
                            <span class="muted">{!! nl2br(e($el['label'] ?? '')) !!}</span>
                            @break
                        @case('signature')
                            @php
                                $sigLabel = strtolower((string) ($el['label'] ?? ''));
                                $sigName = (str_contains($sigLabel, 'diterima') || str_contains($sigLabel, 'penerima') || str_contains($sigLabel, 'admin'))
                                    ? ($ticket->receivedBy?->full_name ?? 'Admin')
                                    : ($ticket->customer?->full_name ?? '....................');
                                $sigGap = max(6.0, min(12.0, ((float) ($el['h'] ?? 22)) - 10.0));
                            @endphp
                            <div>{{ $el['label'] ?? 'Penerima' }}</div>
                            <div style="margin-top:{{ $sigGap }}mm; border-top:0.6pt solid #111827; width:88%; margin-left:auto; margin-right:auto; padding-top:2px; font-size:0.88em;">{{ $sigName }}</div>
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
