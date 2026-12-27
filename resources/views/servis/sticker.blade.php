<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Stiker QR {{ $deviceCode }}</title>
    <style>
        @page { size: 40mm 25mm; margin: 1mm; }
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 16px;
            display: flex;
            flex-direction: column;
            align-items: center;
            background: #f1f5f9;
        }
        .sticker {
            width: 38mm;
            height: 23mm;
            background: #fff;
            border: 1px dashed #64748b;
            box-sizing: border-box;
            padding: 1.5mm;
            display: flex;
            align-items: center;
            gap: 2mm;
            overflow: hidden;
        }
        .qr {
            width: 19mm;
            height: 19mm;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .qr svg { width: 100%; height: 100%; display: block; }
        .meta {
            flex: 1;
            min-width: 0;
            line-height: 1.15;
            overflow: hidden;
        }
        .brand { font-size: 5.5pt; font-weight: bold; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .code { font-size: 6pt; font-family: monospace; font-weight: bold; margin: 0.8mm 0; word-break: break-all; }
        .unit { font-size: 5pt; color: #334155; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .cust { font-size: 4.5pt; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 0.5mm; }
        .actions { margin-top: 14px; font-size: 12px; text-align: center; }
        .actions button { padding: 7px 16px; background: #1e40af; color: #fff; border: 0; border-radius: 6px; font-weight: bold; cursor: pointer; }
        @media print {
            body { padding: 0; background: #fff; }
            .sticker { border: none; }
            .actions { display: none; }
        }
    </style>
</head>
<body>
    <div class="sticker">
        <div class="qr">{!! $qrSvg !!}</div>
        <div class="meta">
            <div class="brand">{{ $company['name'] ?? 'Synctech Solution' }}</div>
            <div class="code">{{ $deviceCode }}</div>
            <div class="unit">{{ $ticket->brand?->name }} {{ $ticket->device_model }}</div>
            <div class="cust">{{ $ticket->customer?->full_name }}</div>
        </div>
    </div>
    <div class="actions">
        <button onclick="window.print()">Cetak Stiker (40×25mm)</button>
        <div style="color:#64748b; margin-top:6px;">Scan QR pada barang untuk lacak servis &amp; cek garansi.</div>
    </div>
</body>
</html>
