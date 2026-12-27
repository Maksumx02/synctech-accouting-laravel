<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Sales Invoice {{ $invoice->invoice_number }}</title>
    @php
        $marginMm = (float) ($template['margin_mm'] ?? 7);
        $headerH = (float) ($template['header_height_mm'] ?? 42);
        $footerH = (float) ($template['footer_height_mm'] ?? 42);
        $baseFont = (float) ($template['base_font_px'] ?? 9);
        $accent = $template['accent_color'] ?? '#1e40af';
        $visibleCols = array_values(array_filter($template['table_columns'] ?? [], fn ($c) => !empty($c['visible'])));
        $statusVal = $invoice->status->value ?? 'PAID';
        $statusLabel = match ($statusVal) {
            'PAID' => 'Lunas',
            'UNPAID' => 'Belum Lunas',
            'PARTIAL' => 'Sebagian',
            'VOIDED' => 'Batal',
            default => $statusVal,
        };
    @endphp
    <style>
        @page { margin: {{ $marginMm }}mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $baseFont }}px; color: #0f172a; margin: 0; padding: 0; }
        .band { position: relative; width: 100%; overflow: hidden; }
        .el { position: absolute; overflow: hidden; line-height: 1.25; }
        table.items { width: 100%; border-collapse: collapse; margin: 2mm 0; }
        table.items th { background: {{ $accent }}; color: #ffffff; border: 0.5pt solid {{ $accent }}; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; }
        table.items td { border: 0.5pt solid #cbd5e1; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; vertical-align: middle; }
        table.totals { width: 100%; border-collapse: collapse; }
        table.totals td { padding: 1.5px 2px; }
        .muted { color: #475569; }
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
                            <div style="font-weight:bold; font-size:1.15em;">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                            @if (!empty($company['tagline']))
                                <div class="muted" style="font-size:0.8em;">{{ $company['tagline'] }}</div>
                            @endif
                            <div class="muted" style="font-size:0.85em;">{{ $company['address'] ?? '' }}@if(!empty($company['city'])), {{ $company['city'] }}@endif</div>
                            <div class="muted" style="font-size:0.82em;">
                                @if(!empty($company['cp1'])) CP: {{ $company['cp1'] }} @endif
                                @if(!empty($company['cp2'])) | {{ $company['cp2'] }} @endif
                                @if(!empty($company['npwp'])) <br>NPWP: {{ $company['npwp'] }} @endif
                            </div>
                            @break
                        @case('doc_qr')
                            @if (!empty($invoiceQr))
                                <img src="{{ $invoiceQr }}" style="width:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm; height:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $el['label'] ?? 'QR Faktur' }}</div>
                            @endif
                            @break
                        @case('doc_title')
                            <div style="font-weight:bold; color:{{ $accent }};">{{ $el['label'] ?? 'Sales Invoice' }}</div>
                            @break
                        @case('doc_meta')
                            <div>No: <strong>{{ $invoice->invoice_number }}</strong></div>
                            <div>Tgl: {{ $invoice->created_at?->format('d M Y') }}</div>
                            <div>Status: <strong>{{ $statusLabel }}</strong></div>
                            @break
                        @case('customer_qr')
                            @if (!empty($customerQr))
                                <img src="{{ $customerQr }}" style="width:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm; height:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $invoice->customer?->customer_code }}</div>
                            @endif
                            @break
                        @case('customer_info')
                            <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;">
                                <strong>Kepada:</strong> {{ $invoice->customer?->full_name }}<br>
                                <span class="muted">{{ $invoice->customer?->customer_code }} • {{ $invoice->customer?->phone }}</span>
                            </div>
                            @break
                        @case('ref_ticket')
                            @if ($invoice->ticket)
                                @php
                                    $tUnitCode = $invoice->ticket->device?->device_code ?? $invoice->ticket->unit_qr_code;
                                    $tUnitName = trim(($invoice->ticket->deviceType?->name ?? '').' '.($invoice->ticket->brand?->name ?? '').' '.($invoice->ticket->device_model ?? ''));
                                @endphp
                                <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;">
                                    <strong>Ref Servis:</strong> {{ $invoice->ticket->ticket_number }}<br>
                                    <strong>Unit:</strong> {{ $tUnitName }}
                                    @if ($tUnitCode) <span class="muted">({{ $tUnitCode }}@if($invoice->ticket->serial_number) • SN: {{ $invoice->ticket->serial_number }}@endif)</span> @endif
                                    <br><strong>Kelengkapan Diserahkan:</strong> {{ $invoice->ticket->accessories_included ?: '-' }}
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

    {{-- BAND 2: TABEL ITEM DINAMIS --}}
    <table class="items">
        <thead>
            <tr>
                @foreach ($visibleCols as $col)
                    <th style="width:{{ $col['width_pct'] ?? 15 }}%; text-align:{{ $col['align'] ?? 'left' }};">{{ $col['label'] ?? $col['key'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $idx => $line)
                <tr>
                    @foreach ($visibleCols as $col)
                        <td style="text-align:{{ $col['align'] ?? 'left' }};">
                            @switch($col['key'])
                                @case('no') {{ $idx + 1 }} @break
                                @case('item_qr')
                                    @if (!empty($itemQrs[$line->id]))
                                        <img src="{{ $itemQrs[$line->id] }}" style="width:18px; height:18px;">
                                    @elseif (($line->item_type?->value ?? '') === 'SERVICE_FEE' && !empty($unitQr))
                                        <img src="{{ $unitQr }}" style="width:18px; height:18px;">
                                    @else
                                        -
                                    @endif
                                    @break
                                @case('description')
                                    <div>{{ $line->description }}</div>
                                    @if (!empty($line->item?->sku))
                                        <div class="muted" style="font-size:0.78em;">{{ $line->item->sku }}</div>
                                    @endif
                                    @break
                                @case('qty') {{ $line->quantity }} @break
                                @case('price') {{ \App\Support\Money::formatRp($line->unit_price) }} @break
                                @case('warranty') {{ $line->warranty_days > 0 ? $line->warranty_days . ' hr' : '-' }} @break
                                @case('subtotal') {{ \App\Support\Money::formatRp($line->line_total) }} @break
                            @endswitch
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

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
                            <table class="totals">
                                <tr><td style="text-align:left;">Grand Total</td><td style="text-align:right;"><strong>{{ \App\Support\Money::formatRp($invoice->grand_total) }}</strong></td></tr>
                                @if ((float)$invoice->discount_amount > 0)
                                    <tr><td style="text-align:left;">Diskon</td><td style="text-align:right;">- {{ \App\Support\Money::formatRp($invoice->discount_amount) }}</td></tr>
                                @endif
                                @if ((float)$invoice->dp_deducted_amount > 0)
                                    <tr><td style="text-align:left;">Potongan DP</td><td style="text-align:right;">- {{ \App\Support\Money::formatRp($invoice->dp_deducted_amount) }}</td></tr>
                                @endif
                                <tr><td style="text-align:left; border-top:0.75pt solid #0f172a; padding-top:2px;"><strong>Dibayar</strong></td><td style="text-align:right; border-top:0.75pt solid #0f172a; padding-top:2px;"><strong>{{ \App\Support\Money::formatRp($invoice->paid_amount) }}</strong></td></tr>
                                @if ((float)$invoice->receivable_amount > 0)
                                    <tr><td style="text-align:left;">Sisa Piutang</td><td style="text-align:right;"><strong>{{ \App\Support\Money::formatRp($invoice->receivable_amount) }}</strong></td></tr>
                                @endif
                            </table>
                            @break
                        @case('warranty_qr')
                            @if (!empty($warrantyQr))
                                <img src="{{ $warrantyQr }}" style="width:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm; height:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm;">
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
                        @case('custom_text')
                            <span class="muted">{!! nl2br(e($el['label'] ?? '')) !!}</span>
                            @break
                        @case('signature')
                            @php
                                $sigLabel = strtolower((string) ($el['label'] ?? ''));
                                $sigName = (str_contains($sigLabel, 'kami') || str_contains($sigLabel, 'admin') || str_contains($sigLabel, 'kasir'))
                                    ? ($invoice->creator?->full_name ?? 'Admin')
                                    : ($invoice->customer?->full_name ?? '....................');
                            @endphp
                            <div>{{ $el['label'] ?? 'Hormat Kami' }}</div>
                            <div style="margin-top:6mm; border-top:0.5pt solid #475569; width:85%; margin-left:auto; margin-right:auto; padding-top:1px; font-size:0.85em;">{{ $sigName }}</div>
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
