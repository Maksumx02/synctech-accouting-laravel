<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sales Invoice {{ $invoice->invoice_number }}</title>
    @php
        $marginMm = (float) ($template['margin_mm'] ?? 7);
        $headerH = (float) ($template['header_height_mm'] ?? 46);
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
        $bodyH = $paperSize === '80MM' ? 0.0 : max(20.0, $paperH - ($marginMm * 2) - $headerH - $footerH - 5.0);

        $visibleCols = array_values(array_filter($template['table_columns'] ?? [], fn ($c) => !empty($c['visible'])));
        $hasWarrantyCol = collect($visibleCols)->contains(fn ($c) => ($c['key'] ?? '') === 'warranty');
        $isAccurateStyle = $paperSize !== '80MM' && collect($template['table_columns'] ?? [])->contains(fn ($c) => ($c['key'] ?? '') === 'item');
        $variant = (string) ($template['style_variant'] ?? ($paperSize === '80MM' ? 'thermal' : (str_contains(strtolower((string) ($template['id'] ?? '')), 'modern') ? 'modern' : 'accurate')));
        $isModern = $variant === 'modern';

        $ts = array_merge([
            'header_bg' => $isModern ? 'accent' : ($isAccurateStyle ? 'transparent' : '#0f172a'),
            'header_text_color' => ($isModern || ! $isAccurateStyle) ? '#ffffff' : '#111827',
            'header_bold' => $isModern || ! $isAccurateStyle,
            'header_border_top' => false,
            'header_border_bottom' => true,
            'outer_border' => false,
            'row_border' => $isModern || ! $isAccurateStyle,
            'col_border_mode' => 'none',
            'border_color' => $isModern ? '#cbd5e1' : '#111827',
            'border_width_pt' => $isModern ? 0.5 : 0.6,
            'font_size' => $isAccurateStyle ? 8.5 : 7.5,
            'padding_y' => $isModern ? 3.5 : ($isAccurateStyle ? 3 : 2.5),
            'min_body_height_mm' => 0,
        ], is_array($template['table_style'] ?? null) ? $template['table_style'] : []);

        $bWidth = max(0.25, (float) ($ts['border_width_pt'] ?? 0.6));
        $bColorRaw = (string) ($ts['border_color'] ?? '#111827');
        $bColor = $bColorRaw === 'accent' ? $accent : $bColorRaw;
        $bRule = "{$bWidth}pt solid {$bColor}";
        $tblFont = max(6.0, (float) ($ts['font_size'] ?? ($isAccurateStyle ? 8.5 : 7.5)));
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

        $statusVal = $invoice->status->value ?? 'PAID';
        $statusLabel = match ($statusVal) {
            'PAID' => 'Lunas',
            'UNPAID' => 'Belum Lunas',
            'PARTIAL' => 'Sebagian',
            'VOIDED' => 'Batal',
            default => $statusVal,
        };

        $invoiceDate = $invoice->created_at
            ? \Carbon\Carbon::parse($invoice->created_at)->locale('id')->translatedFormat('j M Y')
            : now()->locale('id')->translatedFormat('j M Y');

        $itemsCollection = collect($invoice->items ?? []);
        $subTotal = (float) $itemsCollection->sum(fn ($l) => (float) ($l->line_total ?? 0));
        if ($subTotal <= 0) {
            $subTotal = (float) ($invoice->grand_total ?? 0) + (float) ($invoice->discount_amount ?? 0);
        }
        $maxWarrantyDays = (int) $itemsCollection->max(fn ($l) => (int) ($l->warranty_days ?? 0));
        $discountVal = (float) ($invoice->discount_amount ?? 0);
        $taxVal = (float) ($invoice->tax_amount ?? 0);
        $grandTotalVal = (float) ($invoice->grand_total ?? 0);
        $dpVal = (float) ($invoice->dp_deducted_amount ?? 0);
        $paidVal = (float) ($invoice->paid_amount ?? 0);
        $receivableVal = (float) ($invoice->receivable_amount ?? 0);

        // Siapkan baris tabel dengan informasi Unit Servis langsung di dalam tabel
        $ticketRef = $invoice->ticket ?? null;
        $tUnitName = $ticketRef ? trim((data_get($ticketRef, 'deviceType.name') ?? '').' '.(data_get($ticketRef, 'brand.name') ?? '').' '.(data_get($ticketRef, 'device_model') ?? '')) : '';
        $tUnitCode = $ticketRef ? (data_get($ticketRef, 'device.device_code') ?? data_get($ticketRef, 'unit_qr_code')) : null;
        $tUnitSn = data_get($ticketRef, 'serial_number');
        $tAccessories = data_get($ticketRef, 'accessories_included');
        $unitAttached = false;
        $renderRows = [];
        foreach ($itemsCollection as $line) {
            $isServiceLine = (data_get($line, 'item_type.value') ?? '') === 'SERVICE_FEE';
            $attachHere = $ticketRef && ! $unitAttached && $isServiceLine;
            if ($attachHere) {
                $unitAttached = true;
            }
            $renderRows[] = (object) [
                'id' => data_get($line, 'id'),
                'is_service' => $isServiceLine,
                'is_handover' => false,
                'attach_unit' => $attachHere,
                'item_title' => $attachHere ? ($tUnitName ?: (data_get($line, 'item.name') ?? $line->description)) : (data_get($line, 'item.name') ?? $line->description),
                'item_sub' => $attachHere ? trim(($tUnitCode ?? '').($tUnitSn ? ' • SN: '.$tUnitSn : '')) : (data_get($line, 'item.sku') ?? ''),
                'description' => $line->description,
                'ticket_no' => $attachHere ? (data_get($ticketRef, 'ticket_number') ?? '') : '',
                'accessories' => $attachHere ? ($tAccessories ?: '-') : '',
                'qc_reason' => ($attachHere && ! empty(data_get($ticketRef, 'is_qc_interrupted'))) ? (data_get($ticketRef, 'qc_interruption_reason') ?? '') : '',
                'qty' => $line->quantity,
                'unit_label' => ($isServiceLine || $attachHere) ? 'Unit' : (data_get($line, 'item.unit') ?? 'Pcs'),
                'unit_price' => (float) $line->unit_price,
                'warranty_days' => (int) (data_get($line, 'warranty_days') ?? 0),
                'line_total' => (float) $line->line_total,
            ];
        }
        if ($ticketRef && ! $unitAttached) {
            $renderRows[] = (object) [
                'id' => null,
                'is_service' => false,
                'is_handover' => true,
                'attach_unit' => true,
                'item_title' => $tUnitName ?: 'Unit Servis',
                'item_sub' => trim(($tUnitCode ?? '').($tUnitSn ? ' • SN: '.$tUnitSn : '')),
                'description' => 'Pengambilan Unit Servis',
                'ticket_no' => $ticketRef->ticket_number ?? '',
                'accessories' => $tAccessories ?: '-',
                'qc_reason' => ! empty($ticketRef->is_qc_interrupted) ? ($ticketRef->qc_interruption_reason ?? '') : '',
                'qty' => 1,
                'unit_label' => 'Unit',
                'unit_price' => 0,
                'warranty_days' => 0,
                'line_total' => 0,
            ];
        }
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
            padding: {{ $tblPadY }}px 4px;
            font-size: {{ $tblFont }}px;
            vertical-align: top;
            line-height: 1.3;
        }
        table.items { width: 100%; border-collapse: collapse; margin: 2mm 0; }
        table.items th { padding: {{ $tblPadY }}px 4px; font-size: {{ $tblFont }}px; }
        table.items td { padding: {{ $tblPadY }}px 4px; font-size: {{ $tblFont }}px; vertical-align: top; }
        table.totals { width: 100%; border-collapse: collapse; }
        table.totals td { padding: 1.5px 2px; }
        .muted { color: #374151; }
    </style>
</head>
<body>
    {{-- BAND 1: HEADER (Exact mm coordinates from Form Designer) --}}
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
                            @if ($isModern)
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
                                    @if(!empty($company['npwp'])) <br>NPWP: {{ $company['npwp'] }} @endif
                                </div>
                            @elseif ($isAccurateStyle)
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
                            @else
                                <div style="font-weight:bold; font-size:1.15em; color:{{ $accent }};">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                                @if (!empty($company['tagline']))
                                    <div class="muted" style="font-size:0.8em;">{{ $company['tagline'] }}</div>
                                @endif
                                <div class="muted" style="font-size:0.85em;">{{ $company['address'] ?? '' }}@if(!empty($company['city'])), {{ $company['city'] }}@endif</div>
                                <div class="muted" style="font-size:0.82em;">
                                    @if(!empty($company['cp1'])) CP: {{ $company['cp1'] }} @endif
                                    @if(!empty($company['cp2'])) | {{ $company['cp2'] }} @endif
                                    @if(!empty($company['npwp'])) <br>NPWP: {{ $company['npwp'] }} @endif
                                </div>
                            @endif
                            @break
                        @case('doc_qr')
                            @if (!empty($invoiceQr))
                                <img src="{{ $invoiceQr }}" style="width:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 4) }}mm; height:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 4) }}mm;">
                                <div style="font-size:5.2px; line-height:1.1;" class="muted">{{ $invoice->invoice_number }}</div>
                            @endif
                            @break
                        @case('doc_title')
                            <div style="font-weight:{{ !empty($el['bold']) ? 'bold' : 'normal' }}; color:{{ $accent }}; letter-spacing:0.2px;">{{ $el['label'] ?? 'Sales Invoice' }}</div>
                            @break
                        @case('doc_meta')
                            @if ($isModern)
                                <div>No: <strong>{{ $invoice->invoice_number }}</strong></div>
                                <div>Tgl: {{ $invoiceDate }}</div>
                                <div>Status: <strong style="color:{{ $accent }};">{{ $statusLabel }}</strong></div>
                            @elseif ($isAccurateStyle)
                                <table style="width:100%; border-collapse:collapse; font-size:1em;">
                                    <tr>
                                        <td style="width:38%; padding:1px 0; white-space:nowrap;">Invoice No.</td>
                                        <td style="width:6%; padding:1px 0; text-align:center;">:</td>
                                        <td style="padding:1px 0;">{{ $invoice->invoice_number }}</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:1px 0; white-space:nowrap;">Invoice Date</td>
                                        <td style="padding:1px 0; text-align:center;">:</td>
                                        <td style="padding:1px 0;">{{ $invoiceDate }}</td>
                                    </tr>
                                </table>
                            @else
                                <div>No: <strong>{{ $invoice->invoice_number }}</strong></div>
                                <div>Tgl: {{ $invoice->created_at?->format('d M Y') }}</div>
                                <div>Status: <strong>{{ $statusLabel }}</strong></div>
                            @endif
                            @break
                        @case('customer_qr')
                            @if (!empty($customerQr))
                                <img src="{{ $customerQr }}" style="width:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm; height:{{ max(8, min((float)($el['w']??14), (float)($el['h']??14)) - 3) }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $invoice->customer?->customer_code }}</div>
                            @endif
                            @break
                        @case('customer_info')
                            @if ($isModern)
                                <div style="background:#f8fafc; border:0.5pt solid #cbd5e1; border-left:2.2pt solid {{ $accent }}; padding:3px 6px; line-height:1.35;">
                                    <div style="font-size:0.8em; font-weight:bold; color:{{ $accent }}; text-transform:uppercase;">Kepada / Customer</div>
                                    <div style="font-weight:bold;">{{ $invoice->customer?->full_name }}</div>
                                    <div class="muted" style="font-size:0.86em;">{{ $invoice->customer?->customer_code }}@if(!empty($invoice->customer?->phone)) • {{ $invoice->customer->phone }}@endif</div>
                                    @if(!empty($invoice->customer?->address))
                                        <div class="muted" style="font-size:0.84em;">{{ $invoice->customer->address }}</div>
                                    @endif
                                </div>
                            @elseif ($isAccurateStyle)
                                <table style="width:100%; border-collapse:collapse;">
                                    <tr>
                                        <td style="width:18%; font-weight:bold; padding-bottom:2px; white-space:nowrap;">Customer</td>
                                        <td style="width:4%; font-weight:bold; padding-bottom:2px; text-align:center;">:</td>
                                        <td style="font-weight:bold; padding-bottom:2px;">{{ trim(($invoice->customer?->customer_code ? $invoice->customer->customer_code.' - ' : '').($invoice->customer?->full_name ?? '')) }}</td>
                                    </tr>
                                    <tr>
                                        <td></td>
                                        <td></td>
                                        <td style="border:0.6pt solid #111827; padding:3px 5px; background:#ffffff; line-height:1.35; height:12mm; vertical-align:top;">
                                            <div>{{ $invoice->customer?->full_name }}</div>
                                            @if(!empty($invoice->customer?->address))
                                                <div style="font-size:0.9em;">{{ $invoice->customer->address }}</div>
                                            @endif
                                            @if(!empty($invoice->customer?->phone))
                                                <div style="font-size:0.9em;">{{ $invoice->customer->phone }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @else
                                <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;">
                                    <strong>Kepada:</strong> {{ $invoice->customer?->full_name }}<br>
                                    <span class="muted">{{ $invoice->customer?->customer_code }} • {{ $invoice->customer?->phone }}</span>
                                </div>
                            @endif
                            @break
                        @case('ref_ticket')
                            @if ($invoice->ticket)
                                @php
                                    $tUnitCode = $invoice->ticket->device?->device_code ?? $invoice->ticket->unit_qr_code;
                                    $tUnitName = trim(($invoice->ticket->deviceType?->name ?? '').' '.($invoice->ticket->brand?->name ?? '').' '.($invoice->ticket->device_model ?? ''));
                                @endphp
                                <div style="{{ $isAccurateStyle ? 'background:#ffffff; border:0.6pt solid #111827; padding:2px 5px; line-height:1.3;' : 'background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;' }}">
                                    <strong>Ref Servis:</strong> {{ $invoice->ticket->ticket_number }}<br>
                                    <strong>Unit:</strong> {{ $tUnitName }}
                                    @if ($tUnitCode) <span class="muted">({{ $tUnitCode }}@if($invoice->ticket->serial_number) • SN: {{ $invoice->ticket->serial_number }}@endif)</span> @endif
                                    <br><strong>Kelengkapan:</strong> {{ $invoice->ticket->accessories_included ?: '-' }}
                                    @if (!empty($invoice->ticket->is_qc_interrupted))
                                        <br><span style="color:#b45309; font-weight:bold;">QC Interupsi: {{ $invoice->ticket->qc_interruption_reason }}</span>
                                    @endif
                                </div>
                            @endif
                            @break
                        @case('custom_text')
                            {!! nl2br(e($el['label'] ?? '')) !!}
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>

    {{-- BAND 2: TABEL ITEM DINAMIS (Unit servis terintegrasi langsung di tabel) --}}
    @php $lastColIdx = count($visibleCols) - 1; @endphp
    @if ($isAccurateStyle)
        <div style="min-height: {{ $effectiveBodyH }}mm;">
            <table class="acc-items" style="{{ $tblOuterStyle }}">
                <thead>
                    <tr>
                        @foreach ($visibleCols as $cIdx => $col)
                            @php
                                $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                                $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                                $thStyle = "width:".($col['width_pct'] ?? 15)."%; background:{$hdrBg}; color:{$hdrTxt}; font-weight:{$hdrWeight}; {$hdrBorderTop} {$hdrBorderBottom} {$rightCss}";
                            @endphp
                            <th style="{{ $thStyle }}">{{ $col['label'] ?? $col['key'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($renderRows as $idx => $row)
                        <tr>
                            @foreach ($visibleCols as $cIdx => $col)
                                @php
                                    $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                                    $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                                    $tdStyle = "text-align:".($col['align'] ?? 'left')."; {$tdRowBorder} {$rightCss}";
                                @endphp
                                <td style="{{ $tdStyle }}">
                                    @switch($col['key'])
                                        @case('no') {{ $idx + 1 }} @break
                                        @case('item_qr')
                                            @if ($row->id && !empty($itemQrs[$row->id]))
                                                <img src="{{ $itemQrs[$row->id] }}" style="width:18px; height:18px;">
                                            @elseif ($row->attach_unit && !empty($unitQr))
                                                <img src="{{ $unitQr }}" style="width:18px; height:18px;">
                                            @else
                                                -
                                            @endif
                                            @break
                                        @case('item')
                                            <div>{{ $row->item_title }}</div>
                                            @if (!empty($row->item_sub))
                                                <div class="muted" style="font-size:0.8em;">{{ $row->item_sub }}</div>
                                            @endif
                                            @break
                                        @case('description')
                                            <div>
                                                {{ $row->description }}
                                                @if (!$hasWarrantyCol && $row->warranty_days > 0)
                                                    <span class="muted" style="font-size:0.84em;"> (Garansi {{ $row->warranty_days }} hr)</span>
                                                @endif
                                            </div>
                                            @if ($row->attach_unit)
                                                <div class="muted" style="font-size:0.8em; margin-top:1px;">
                                                    Ref: {{ $row->ticket_no }} • Kelengkapan: {{ $row->accessories }}
                                                </div>
                                                @if (!empty($row->qc_reason))
                                                    <div style="color:#b45309; font-weight:bold; font-size:0.8em;">QC Interupsi: {{ $row->qc_reason }}</div>
                                                @endif
                                            @endif
                                            @break
                                        @case('qty') {{ $row->qty }} @break
                                        @case('unit') {{ $row->unit_label }} @break
                                        @case('price') {{ number_format($row->unit_price, 0, ',', '.') }} @break
                                        @case('warranty') {{ $row->warranty_days > 0 ? $row->warranty_days . ' hr' : '-' }} @break
                                        @case('subtotal') {{ number_format($row->line_total, 0, ',', '.') }} @break
                                    @endswitch
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <table class="items" style="{{ $tblOuterStyle }}">
            <thead>
                <tr>
                    @foreach ($visibleCols as $cIdx => $col)
                        @php
                            $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                            $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                            $thStyle = "width:".($col['width_pct'] ?? 15)."%; text-align:".($col['align'] ?? 'left')."; background:{$hdrBg}; color:{$hdrTxt}; font-weight:{$hdrWeight}; {$hdrBorderTop} {$hdrBorderBottom} {$rightCss}";
                        @endphp
                        <th style="{{ $thStyle }}">{{ $col['label'] ?? $col['key'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($renderRows as $idx => $row)
                    <tr>
                        @foreach ($visibleCols as $cIdx => $col)
                            @php
                                $hasRight = $cIdx < $lastColIdx && ($colBorderMode === 'all' || ($colBorderMode === 'custom' && ! empty($col['border_right'])));
                                $rightCss = $hasRight ? "border-right:{$bRule};" : 'border-right:none;';
                                $tdStyle = "text-align:".($col['align'] ?? 'left')."; {$tdRowBorder} {$rightCss}";
                            @endphp
                            <td style="{{ $tdStyle }}">
                                @switch($col['key'])
                                    @case('no') {{ $idx + 1 }} @break
                                    @case('item_qr')
                                        @if ($row->id && !empty($itemQrs[$row->id]))
                                            <img src="{{ $itemQrs[$row->id] }}" style="width:18px; height:18px;">
                                        @elseif ($row->attach_unit && !empty($unitQr))
                                            <img src="{{ $unitQr }}" style="width:18px; height:18px;">
                                        @else
                                            -
                                        @endif
                                        @break
                                    @case('item')
                                        <div>{{ $row->item_title }}</div>
                                        @if (!empty($row->item_sub))
                                            <div class="muted" style="font-size:0.78em;">{{ $row->item_sub }}</div>
                                        @endif
                                        @break
                                    @case('description')
                                        <div>{{ $row->description }}</div>
                                        @if ($row->attach_unit)
                                            <div class="muted" style="font-size:0.76em;">Unit: {{ $row->item_title }} • {{ $row->accessories }}</div>
                                        @elseif (!empty($row->item_sub))
                                            <div class="muted" style="font-size:0.78em;">{{ $row->item_sub }}</div>
                                        @endif
                                        @break
                                    @case('qty') {{ $row->qty }} @break
                                    @case('unit') {{ $row->unit_label }} @break
                                    @case('price') {{ \App\Support\Money::formatRp($row->unit_price) }} @break
                                    @case('warranty') {{ $row->warranty_days > 0 ? $row->warranty_days . ' hr' : '-' }} @break
                                    @case('subtotal') {{ \App\Support\Money::formatRp($row->line_total) }} @break
                                @endswitch
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- BAND 3: FOOTER (Exact mm coordinates from Form Designer) --}}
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
                        @case('terbilang')
                            <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px; font-style:italic;">
                                <strong>Terbilang:</strong> {{ $terbilang ?? '' }}
                            </div>
                            @break
                        @case('totals_box')
                            @if ($isModern)
                                <table class="totals" style="font-size:1em;">
                                    <tr>
                                        <td style="text-align:right; width:56%; padding:1.5px 4px 1.5px 0;">Sub Total :</td>
                                        <td style="text-align:right; padding:1.5px 0;">{{ number_format($subTotal, 0, ',', '.') }}</td>
                                    </tr>
                                    <tr>
                                        <td style="text-align:right; padding:1.5px 4px 1.5px 0;">Discount :</td>
                                        <td style="text-align:right; padding:1.5px 0;">{{ number_format($discountVal, 0, ',', '.') }}</td>
                                    </tr>
                                    @if ($taxVal > 0 || !empty($invoice->is_pkp))
                                        <tr>
                                            <td style="text-align:right; padding:1.5px 4px 1.5px 0;">PPN 11% :</td>
                                            <td style="text-align:right; padding:1.5px 0;">{{ number_format($taxVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td style="text-align:right; padding:2.5px 4px 1.5px 0; border-top:1pt solid {{ $accent }}; color:{{ $accent }}; font-weight:bold;">Total Invoice :</td>
                                        <td style="text-align:right; padding:2.5px 0 1.5px 0; border-top:1pt solid {{ $accent }}; color:{{ $accent }}; font-weight:bold;">{{ number_format($grandTotalVal, 0, ',', '.') }}</td>
                                    </tr>
                                    @if ($dpVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0;">Potongan DP :</td>
                                            <td style="text-align:right; padding:1px 0;">- {{ number_format($dpVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    @if ($dpVal > 0 || $receivableVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0;">Dibayar :</td>
                                            <td style="text-align:right; padding:1px 0;">{{ number_format($paidVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    @if ($receivableVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0; font-weight:bold;">Sisa Piutang :</td>
                                            <td style="text-align:right; padding:1px 0; font-weight:bold;">{{ number_format($receivableVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                </table>
                            @elseif ($isAccurateStyle)
                                <table class="totals" style="font-size:1em;">
                                    <tr>
                                        <td style="text-align:right; width:56%; padding:1.5px 4px 1.5px 0;">Sub Total :</td>
                                        <td style="text-align:right; padding:1.5px 0;">{{ number_format($subTotal, 0, ',', '.') }}</td>
                                    </tr>
                                    <tr>
                                        <td style="text-align:right; padding:1.5px 4px 1.5px 0;">Discount :</td>
                                        <td style="text-align:right; padding:1.5px 0;">{{ number_format($discountVal, 0, ',', '.') }}</td>
                                    </tr>
                                    @if ($taxVal > 0 || !empty($invoice->is_pkp))
                                        <tr>
                                            <td style="text-align:right; padding:1.5px 4px 1.5px 0;">PPN 11% :</td>
                                            <td style="text-align:right; padding:1.5px 0;">{{ number_format($taxVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    <tr>
                                        <td style="text-align:right; padding:3px 4px 1.5px 0; font-weight:bold;">Total Invoice :</td>
                                        <td style="text-align:right; padding:3px 0 1.5px 0; font-weight:bold;">{{ number_format($grandTotalVal, 0, ',', '.') }}</td>
                                    </tr>
                                    @if ($dpVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0;">Potongan DP :</td>
                                            <td style="text-align:right; padding:1px 0;">- {{ number_format($dpVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    @if ($dpVal > 0 || $receivableVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0;">Dibayar :</td>
                                            <td style="text-align:right; padding:1px 0;">{{ number_format($paidVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                    @if ($receivableVal > 0)
                                        <tr>
                                            <td style="text-align:right; padding:1px 4px 1px 0; font-weight:bold;">Sisa Piutang :</td>
                                            <td style="text-align:right; padding:1px 0; font-weight:bold;">{{ number_format($receivableVal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endif
                                </table>
                            @else
                                <table class="totals">
                                    <tr><td style="text-align:left;">Grand Total</td><td style="text-align:right;"><strong>{{ \App\Support\Money::formatRp($invoice->grand_total) }}</strong></td></tr>
                                    @if ($discountVal > 0)
                                        <tr><td style="text-align:left;">Diskon</td><td style="text-align:right;">- {{ \App\Support\Money::formatRp($invoice->discount_amount) }}</td></tr>
                                    @endif
                                    @if ($taxVal > 0 || !empty($invoice->is_pkp))
                                        <tr><td style="text-align:left;">PPN 11%</td><td style="text-align:right;">{{ \App\Support\Money::formatRp($taxVal) }}</td></tr>
                                    @endif
                                    @if ($dpVal > 0)
                                        <tr><td style="text-align:left;">Potongan DP</td><td style="text-align:right;">- {{ \App\Support\Money::formatRp($invoice->dp_deducted_amount) }}</td></tr>
                                    @endif
                                    <tr><td style="text-align:left; border-top:0.75pt solid #0f172a; padding-top:2px;"><strong>Dibayar</strong></td><td style="text-align:right; border-top:0.75pt solid #0f172a; padding-top:2px;"><strong>{{ \App\Support\Money::formatRp($invoice->paid_amount) }}</strong></td></tr>
                                    @if ($receivableVal > 0)
                                        <tr><td style="text-align:left;">Sisa Piutang</td><td style="text-align:right;"><strong>{{ \App\Support\Money::formatRp($invoice->receivable_amount) }}</strong></td></tr>
                                    @endif
                                </table>
                            @endif
                            @break
                        @case('warranty_qr')
                            @if (!empty($warrantyQr))
                                <img src="{{ $warrantyQr }}" style="width:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 3) }}mm; height:{{ max(8, min((float)($el['w']??16), (float)($el['h']??16)) - 3) }}mm;">
                                <div style="font-size:5.5px;"><strong>{{ $invoice->warranty_qr_code }}</strong></div>
                            @endif
                            @break
                        @case('payment_qris')
                            @if (!empty($qrisBase64))
                                <img src="{{ $qrisBase64 }}" style="max-width:100%; max-height:{{ max(8, (float)($el['h']??16) - 4) }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $company['qris_label'] ?? 'QRIS' }}</div>
                            @endif
                            @break
                        @case('bank_info')
                            @if (!empty($company['bank_name']) || !empty($company['bank_account_no']))
                                <strong>Transfer Bank:</strong><br>
                                {{ $company['bank_name'] ?? '' }} {{ $company['bank_account_no'] ?? '' }}<br>
                                <span class="muted">a.n. {{ $company['bank_account_holder'] ?? ($company['name'] ?? '') }}</span>
                            @endif
                            @break
                        @case('terms')
                            @if ($isModern)
                                <div style="background:#f8fafc; border:0.5pt solid #cbd5e1; border-top:1.5pt solid {{ $accent }}; padding:3px 5px; line-height:1.3;">
                                    <div style="font-weight:bold; color:{{ $accent }}; font-size:0.9em; margin-bottom:1px;">Keterangan</div>
                                    @if(!empty($el['label']))
                                        <div class="muted" style="font-size:0.84em;">{!! nl2br(e($el['label'])) !!}</div>
                                    @endif
                                    @if($maxWarrantyDays > 0)
                                        <div style="font-size:0.88em; margin-top:2px;">Garansi: <strong>{{ $maxWarrantyDays }} Hari</strong></div>
                                    @else
                                        <div style="font-size:0.88em; margin-top:2px;">Garansi _______________ Bulan</div>
                                    @endif
                                </div>
                            @elseif ($isAccurateStyle)
                                @php $boxInnerH = max(10.0, (float) ($el['h'] ?? 22) - 6.0); @endphp
                                <table style="width:100%; border-collapse:collapse; border:0.6pt solid #111827;">
                                    <tr>
                                        <td style="border-bottom:0.6pt solid #111827; padding:2px 5px; font-size:0.95em;">Keterangan:</td>
                                    </tr>
                                    <tr>
                                        <td style="padding:3px 5px; height:{{ $boxInnerH }}mm; vertical-align:bottom; line-height:1.35;">
                                            @if(!empty($el['label']))
                                                <div style="font-size:0.8em; margin-bottom:5px;" class="muted">{!! nl2br(e($el['label'])) !!}</div>
                                            @endif
                                            @if($maxWarrantyDays > 0)
                                                <div style="font-size:0.95em;">Garansi: <strong>{{ $maxWarrantyDays }} Hari</strong></div>
                                            @else
                                                <div style="font-size:0.95em;">Garansi _______________ Bulan</div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @else
                                <span class="muted">{!! nl2br(e($el['label'] ?? '')) !!}</span>
                            @endif
                            @break
                        @case('custom_text')
                            <span class="muted">{!! nl2br(e($el['label'] ?? '')) !!}</span>
                            @break
                        @case('signature')
                            @php
                                $sigLabelRaw = trim((string) ($el['label'] ?? ''));
                                $sigLabelLower = strtolower($sigLabelRaw);
                                $isStatusSig = ($el['id'] ?? '') === 'sig_2' && in_array($sigLabelLower, ['lunas', 'status pembayaran'], true);
                                $sigTopText = $isStatusSig ? $statusLabel : ($sigLabelRaw ?: 'Hormat Kami');
                                $sigName = ($isStatusSig || str_contains($sigLabelLower, 'kami') || str_contains($sigLabelLower, 'admin') || str_contains($sigLabelLower, 'kasir'))
                                    ? ($invoice->creator?->full_name ?? 'Admin')
                                    : ($invoice->customer?->full_name ?? '....................');
                                $sigGap = max(6.0, min(12.0, ((float) ($el['h'] ?? 22)) - 10.0));
                            @endphp
                            <div>{{ $sigTopText }}</div>
                            <div style="margin-top:{{ $sigGap }}mm; border-top:0.6pt solid #111827; width:88%; margin-left:auto; margin-right:auto; padding-top:2px; font-size:0.9em;">{{ $sigName }}</div>
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
