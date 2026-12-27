<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Keuangan {{ $startDate }} s/d {{ $endDate }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #0f172a; margin: 18px; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        h2 { font-size: 10.5px; margin: 14px 0 5px; border-bottom: 1.5px solid #0f172a; padding-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 6px; }
        th { background: #f1f5f9; text-align: left; }
        .grp td { background: #e2e8f0; font-weight: bold; }
        .sub td { background: #f8fafc; font-weight: bold; }
        .tot td { background: #ecfdf5; font-weight: bold; border-top: 1.5px solid #0f172a; }
        .right { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
    </style>
</head>
<body>
    <h1>{{ $company['name'] ?? 'Synctech Solution' }} — Laporan Keuangan</h1>
    <div style="color:#475569;margin-bottom:10px;">Periode: {{ $startDate }} s/d {{ $endDate }}</div>

    <h2>1. Laporan Laba Rugi</h2>
    <table>
        <thead>
            <tr><th style="width:15%;">Kode</th><th style="width:55%;">Nama Akun</th><th style="width:30%;" class="right">Jumlah (Rp)</th></tr>
        </thead>
        <tbody>
            @foreach (['REVENUE' => ['Pendapatan Usaha', 'Total Pendapatan', $income['total_revenue']], 'COGS' => ['Beban Pokok Penjualan (HPP)', 'Total HPP', $income['total_cogs']], 'EXPENSE' => ['Beban Operasional', 'Total Beban Operasional', $income['total_operating_expense']]] as $grp => [$label, $subLabel, $subVal])
                <tr class="grp"><td colspan="3">{{ $label }}</td></tr>
                @foreach (collect($income['breakdown'] ?? [])->where('account_type', $grp) as $row)
                    @if ((float)$row['balance'] != 0.0)
                        <tr>
                            <td class="mono">{{ $row['account_code'] }}</td>
                            <td>{{ $row['account_name'] }}</td>
                            <td class="right mono">{{ \App\Support\Money::formatRp($row['balance']) }}</td>
                        </tr>
                    @endif
                @endforeach
                <tr class="sub"><td colspan="2">{{ $subLabel }}</td><td class="right mono">{{ \App\Support\Money::formatRp($subVal) }}</td></tr>
                @if ($grp === 'COGS')
                    <tr class="sub"><td colspan="2">Laba Kotor</td><td class="right mono">{{ \App\Support\Money::formatRp($income['gross_profit']) }}</td></tr>
                @endif
            @endforeach
            <tr class="tot"><td colspan="2">Laba (Rugi) Bersih</td><td class="right mono">{{ \App\Support\Money::formatRp($income['net_profit']) }}</td></tr>
        </tbody>
    </table>

    @php
        $totalPasiva = \App\Support\Money::add(
            \App\Support\Money::add($balanceSheet['total_liabilities'], $balanceSheet['total_equity']),
            $balanceSheet['current_period_net_profit']
        );
    @endphp
    <h2>2. Neraca (Per {{ $balanceSheet['as_of_date'] }} — {{ $balanceSheet['is_balanced'] ? 'SEIMBANG' : 'TIDAK SEIMBANG' }})</h2>
    <table>
        <thead>
            <tr><th style="width:15%;">Kode</th><th style="width:55%;">Nama Akun</th><th style="width:30%;" class="right">Saldo (Rp)</th></tr>
        </thead>
        <tbody>
            @foreach (['ASSET' => ['ASET (Aktiva)', 'Total Aset', $balanceSheet['total_assets']], 'LIABILITY' => ['LIABILITAS (Utang)', 'Total Liabilitas', $balanceSheet['total_liabilities']], 'EQUITY' => ['EKUITAS (Modal)', 'Total Ekuitas (sebelum laba berjalan)', $balanceSheet['total_equity']]] as $grp => [$label, $subLabel, $subVal])
                <tr class="grp"><td colspan="3">{{ $label }}</td></tr>
                @foreach (collect($balanceSheet['rows'] ?? [])->where('account_type', $grp) as $row)
                    @if ((float)$row['balance'] != 0.0)
                        <tr>
                            <td class="mono">{{ $row['account_code'] }}</td>
                            <td>{{ $row['account_name'] }}</td>
                            <td class="right mono">{{ \App\Support\Money::formatRp($row['balance']) }}</td>
                        </tr>
                    @endif
                @endforeach
                <tr class="sub"><td colspan="2">{{ $subLabel }}</td><td class="right mono">{{ \App\Support\Money::formatRp($subVal) }}</td></tr>
            @endforeach
            <tr>
                <td class="mono">-</td>
                <td>Laba (Rugi) Periode Berjalan</td>
                <td class="right mono">{{ \App\Support\Money::formatRp($balanceSheet['current_period_net_profit']) }}</td>
            </tr>
            <tr class="tot"><td colspan="2">Total Liabilitas &amp; Ekuitas (Pasiva)</td><td class="right mono">{{ \App\Support\Money::formatRp($totalPasiva) }}</td></tr>
        </tbody>
    </table>

    <h2>3. Arus Kas (Cash Flow)</h2>
    <table>
        <thead>
            <tr><th style="width:15%;">Kode</th><th style="width:31%;">Akun Kas/Bank</th><th style="width:18%;" class="right">Masuk</th><th style="width:18%;" class="right">Keluar</th><th style="width:18%;" class="right">Bersih</th></tr>
        </thead>
        <tbody>
            @foreach ($cashFlow['accounts'] ?? [] as $cf)
                <tr>
                    <td class="mono">{{ $cf['account_code'] }}</td>
                    <td>{{ $cf['account_name'] }}</td>
                    <td class="right mono">{{ \App\Support\Money::formatRp($cf['total_debit']) }}</td>
                    <td class="right mono">{{ \App\Support\Money::formatRp($cf['total_credit']) }}</td>
                    <td class="right mono">{{ \App\Support\Money::formatRp($cf['balance']) }}</td>
                </tr>
            @endforeach
            <tr class="tot">
                <td colspan="2">Total Arus Kas</td>
                <td class="right mono">{{ \App\Support\Money::formatRp($cashFlow['cash_in']) }}</td>
                <td class="right mono">{{ \App\Support\Money::formatRp($cashFlow['cash_out']) }}</td>
                <td class="right mono">{{ \App\Support\Money::formatRp($cashFlow['net_cash_flow']) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
