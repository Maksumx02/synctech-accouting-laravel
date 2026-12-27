<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tanda Terima {{ $ticket->ticket_number }}</title>
    @php
        $marginMm = (float) ($template['margin_mm'] ?? 7);
        $headerH = (float) ($template['header_height_mm'] ?? 42);
        $footerH = (float) ($template['footer_height_mm'] ?? 34);
        $baseFont = (float) ($template['base_font_px'] ?? 9);
        $accent = $template['accent_color'] ?? '#1e40af';
        $detailRows = [
            ['label' => 'Kelengkapan', 'value' => $ticket->accessories_included ?: '-'],
            ['label' => 'Keluhan Awal', 'value' => $ticket->initial_complaint],
            ['label' => 'Kondisi Fisik Masuk', 'value' => $ticket->physical_condition_notes ?: '-'],
            ['label' => 'Estimasi Selesai', 'value' => $ticket->estimated_duration ?: '-'],
            ['label' => 'Estimasi Biaya', 'value' => \App\Support\Money::formatRp((float)$ticket->estimated_service_fee + (float)$ticket->estimated_part_cost)],
        ];
    @endphp
    <style>
        @page { margin: {{ $marginMm }}mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $baseFont }}px; color: #0f172a; margin: 0; padding: 0; }
        .band { position: relative; width: 100%; overflow: hidden; }
        .el { position: absolute; overflow: hidden; line-height: 1.25; }
        table.items { width: 100%; border-collapse: collapse; margin: 2mm 0; }
        table.items th { background: {{ $accent }}; color: #ffffff; border: 0.5pt solid {{ $accent }}; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; text-align: left; }
        table.items td { border: 0.5pt solid #cbd5e1; padding: 3px 5px; font-size: {{ max(6.5, $baseFont - 0.5) }}px; vertical-align: top; }
        .muted { color: #475569; }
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
                            <div style="font-weight:bold; font-size:1.15em;">{{ $company['name'] ?? 'Synctech Solution' }}</div>
                            @if (!empty($company['tagline']))
                                <div class="muted" style="font-size:0.8em;">{{ $company['tagline'] }}</div>
                            @endif
                            <div class="muted" style="font-size:0.85em;">{{ $company['address'] ?? '' }}@if(!empty($company['city'])), {{ $company['city'] }}@endif</div>
                            <div class="muted" style="font-size:0.82em;">
                                @if(!empty($company['cp1'])) CP: {{ $company['cp1'] }} @endif
                                @if(!empty($company['cp2'])) | {{ $company['cp2'] }} @endif
                            </div>
                            @break
                        @case('doc_qr')
                            @if (!empty($receiptQr))
                                <img src="{{ $receiptQr }}" style="width:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm; height:{{ min((float)($el['w']??16), (float)($el['h']??16)) - 3 }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $ticket->receipt_qr_code }}</div>
                            @endif
                            @break
                        @case('doc_title')
                            <div style="font-weight:bold; color:{{ $accent }};">{{ $el['label'] ?? 'Tanda Terima Servis' }}</div>
                            @break
                        @case('doc_meta')
                            <div>No: <strong>{{ $ticket->ticket_number }}</strong></div>
                            <div>Tgl: {{ $ticket->created_at?->format('d M Y H:i') }}</div>
                            @break
                        @case('customer_qr')
                            @if (!empty($customerQr))
                                <img src="{{ $customerQr }}" style="width:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm; height:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $ticket->customer?->customer_code }}</div>
                            @endif
                            @break
                        @case('customer_info')
                            <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;">
                                <strong>Pelanggan:</strong> {{ $ticket->customer?->full_name }}<br>
                                <span class="muted">{{ $ticket->customer?->customer_code }} • {{ $ticket->customer?->phone }}</span>
                            </div>
                            @break
                        @case('unit_qr')
                            @if (!empty($unitQr))
                                <img src="{{ $unitQr }}" style="width:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm; height:{{ min((float)($el['w']??14), (float)($el['h']??14)) - 3 }}mm;">
                                <div style="font-size:5.5px;" class="muted">{{ $ticket->device?->device_code ?? $ticket->unit_qr_code }}</div>
                            @endif
                            @break
                        @case('unit_info')
                            <div style="background:#f8fafc; border:0.5pt solid #e2e8f0; padding:2px 4px;">
                                <strong>Perangkat:</strong> {{ $ticket->brand?->name }} {{ $ticket->device_model }}<br>
                                <span class="muted">ID: {{ $ticket->device?->device_code ?? $ticket->unit_qr_code }} • SN: {{ $ticket->serial_number ?: '-' }}</span>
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

    {{-- BAND 2: RINCIAN SERVIS --}}
    <table class="items">
        <thead>
            <tr>
                <th style="width:28%;">Keterangan</th>
                <th style="width:72%;">Rincian</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($detailRows as $row)
                <tr>
                    <td><strong>{{ $row['label'] }}</strong></td>
                    <td>{{ $row['value'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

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
                                <img src="{{ $trackingQr }}" style="width:{{ min((float)($el['w']??20), (float)($el['h']??20)) - 4 }}mm; height:{{ min((float)($el['w']??20), (float)($el['h']??20)) - 4 }}mm;">
                                <div style="font-size:6px;">Scan Lacak Progres</div>
                            @endif
                            @break
                        @case('terms')
                        @case('custom_text')
                            <span class="muted">{!! nl2br(e($el['label'] ?? '')) !!}</span>
                            @break
                        @case('signature')
                            @php
                                $sigLabel = strtolower((string) ($el['label'] ?? ''));
                                $sigName = (str_contains($sigLabel, 'diterima') || str_contains($sigLabel, 'penerima') || str_contains($sigLabel, 'admin'))
                                    ? ($ticket->receivedBy?->full_name ?? 'Admin')
                                    : ($ticket->customer?->full_name ?? '....................');
                            @endphp
                            <div>{{ $el['label'] ?? 'Penerima' }}</div>
                            <div style="margin-top:10mm; border-top:0.5pt solid #475569; width:88%; margin-left:auto; margin-right:auto; padding-top:1px; font-size:0.85em;">{{ $sigName }}</div>
                            @break
                    @endswitch
                </div>
            @endif
        @endforeach
    </div>
</body>
</html>
