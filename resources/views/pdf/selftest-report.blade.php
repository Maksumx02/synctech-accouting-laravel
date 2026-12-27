<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Uji Sistem SynchTech</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #0f172a; margin: 14px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
        th { background: #f1f5f9; }
        .pass { color: #166534; font-weight: bold; }
        .fail { color: #991b1b; font-weight: bold; }
    </style>
</head>
<body>
    <h1 style="font-size:14px;margin:0;">{{ $company['name'] ?? 'SynchTech Solution' }} — Laporan Uji Sistem Internal (16 Skenario)</h1>
    <div style="color:#475569;">Waktu: {{ $report['executed_at'] }} • Hasil: {{ $report['passed'] }}/{{ $report['total_tests'] }} PASS ({{ $report['total_duration_ms'] }} ms) • DB Terisolasi: SQLite In-Memory</div>
    <table>
        <thead>
            <tr><th style="width:7%;">Kode</th><th style="width:15%;">Modul</th><th style="width:28%;">Skenario</th><th style="width:36%;">Hasil Aktual</th><th style="width:7%;">Status</th><th style="width:7%;">Durasi</th></tr>
        </thead>
        <tbody>
            @foreach ($report['cases'] as $c)
                <tr>
                    <td><strong>{{ $c['code'] }}</strong></td>
                    <td>{{ $c['module'] }}</td>
                    <td>{{ $c['title'] }}</td>
                    <td>{{ $c['actual'] }}</td>
                    <td class="{{ $c['passed'] ? 'pass' : 'fail' }}">{{ $c['passed'] ? 'PASS' : 'FAIL' }}</td>
                    <td>{{ $c['duration_ms'] }} ms</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
