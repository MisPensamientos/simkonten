<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }} — Kantor Imigrasi Kelas I TPI Banjarmasin</title>
    <style>
        @page {
            margin: 16mm 14mm 18mm 14mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            font-size: 9pt;
            color: #111827;
            line-height: 1.4;
            margin: 0;
        }
        .print-meta-top {
            text-align: right;
            font-size: 7.5pt;
            color: #4b5563;
            margin-bottom: 4px;
        }
        .kop {
            border-bottom: 3px double #111827;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-logo-cell {
            width: 68px;
            vertical-align: middle;
            padding-right: 12px;
        }
        .kop-logo {
            width: 58px;
            height: 58px;
            display: block;
            border-radius: 4px;
        }
        .kop-text-cell {
            text-align: center;
            vertical-align: middle;
            padding-right: 68px;
        }
        .kop-org {
            font-size: 13.5pt;
            font-weight: bold;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #111827;
        }
        .kop-sub {
            font-size: 9.5pt;
            font-weight: bold;
            color: #1f2937;
            margin-top: 2px;
        }
        .kop-addr {
            font-size: 8pt;
            color: #374151;
            margin-top: 3px;
        }
        .title-block {
            text-align: center;
            margin-bottom: 12px;
        }
        .report-title {
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 3px 0;
        }
        .report-sub {
            font-size: 8.5pt;
            color: #4b5563;
            margin: 0;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .kpi-cell {
            width: 25%;
            border: 1px solid #9ca3af;
            padding: 7px 9px;
            background: #ffffff;
        }
        .kpi-label {
            font-size: 7.5pt;
            color: #4b5563;
            text-transform: uppercase;
        }
        .kpi-val {
            font-size: 12.5pt;
            font-weight: bold;
            margin-top: 2px;
            color: #111827;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            margin-bottom: 16px;
        }
        table.data-table thead {
            display: table-header-group;
        }
        table.data-table th {
            background: #f3f4f6;
            color: #111827;
            font-weight: bold;
            text-align: left;
            padding: 6px 6px;
            border: 1px solid #1f2937;
            font-size: 8pt;
        }
        table.data-table td {
            padding: 5px 6px;
            border: 1px solid #1f2937;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.data-table tbody tr:nth-child(even) {
            background: #fafafa;
        }
        table.data-table tr.totals-row td {
            background: #f3f4f6;
            font-weight: bold;
            color: #111827;
            border: 1px solid #1f2937;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .empty-box {
            border: 1px dashed #9ca3af;
            padding: 18px;
            text-align: center;
            color: #6b7280;
            font-size: 9pt;
            margin-bottom: 16px;
        }
        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
            page-break-inside: avoid;
        }
        .sign-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 9pt;
        }
        .sign-space {
            height: 50px;
        }
        .sign-name {
            font-weight: bold;
            text-decoration: underline;
        }
        .footer-fixed {
            position: fixed;
            bottom: -11mm;
            left: 0;
            right: 0;
            font-size: 7.5pt;
            color: #6b7280;
            border-top: 1px solid #d1d5db;
            padding-top: 4px;
        }
    </style>
</head>
<body>
    @php
        $logoFile = public_path('images/logo-imigrasi-banjarmasin.jpg');
        $logoDataUri = is_file($logoFile)
            ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($logoFile))
            : null;
    @endphp

    <div class="print-meta-top">Tanggal Cetak: {{ $report['meta']['printed_at'] }}</div>

    <div class="kop">
        <table class="kop-table">
            <tr>
                <td class="kop-logo-cell">
                    @if ($logoDataUri)
                        <img src="{{ $logoDataUri }}" alt="Logo Imigrasi Banjarmasin" class="kop-logo">
                    @endif
                </td>
                <td class="kop-text-cell">
                    <div class="kop-org">KANTOR IMIGRASI KELAS I TPI BANJARMASIN</div>
                    <div class="kop-sub">Kementerian Imigrasi dan Pemasyarakatan Republik Indonesia</div>
                    <div class="kop-addr">
                        Jl. A. Yani Km. 22, Kel. Landasan Ulin Tengah, Kec. Liang Anggang, Kota Banjarbaru, Kalimantan Selatan 70723 · banjarmasin.imigrasi.go.id
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="title-block">
        <div class="report-title">{{ $report['title'] }}</div>
        <div class="report-sub">{{ $report['subtitle'] }}</div>
    </div>

    @if (count($report['rows']) === 0)
        <div class="empty-box">
            Tidak ada data yang sesuai dengan filter yang dipilih.
        </div>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 26px;">No</th>
                    @foreach ($report['columns'] as $col)
                        <th class="{{ ($col['align'] ?? 'left') === 'right' ? 'text-right' : (($col['align'] ?? 'left') === 'center' ? 'text-center' : '') }}">
                            {{ $col['label'] }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($report['rows'] as $idx => $row)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        @foreach ($report['columns'] as $col)
                            @php
                                $val = $row[$col['key']] ?? '-';
                                $align = $col['align'] ?? 'left';
                                $display = is_int($val) ? number_format($val, 0, ',', '.') : ($val !== '' ? $val : '-');
                            @endphp
                            <td class="{{ $align === 'right' ? 'text-right' : ($align === 'center' ? 'text-center' : '') }}">
                                {{ $display }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                @if (! empty($report['totals_row']))
                    <tr class="totals-row">
                        <td colspan="{{ $report['totals_row']['colspan'] }}" class="text-right">
                            {{ $report['totals_row']['label'] }}
                        </td>
                        @foreach ($report['totals_row']['cells'] as $tcell)
                            @php $tAlign = $tcell['align'] ?? 'right'; @endphp
                            <td class="{{ $tAlign === 'right' ? 'text-right' : ($tAlign === 'center' ? 'text-center' : '') }}">
                                {{ $tcell['value'] }}
                            </td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endif

    <table class="sign-table">
        <tr>
            <td>
                Dibuat oleh,<br>Administrator SIMKONTEN
                <div class="sign-space"></div>
                <div class="sign-name">{{ $report['meta']['operator'] }}</div>
            </td>
            <td>
                Banjarbaru, {{ $report['meta']['printed_date'] }}<br>Mengetahui, Kepala Seksi TIKIM
                <div class="sign-space"></div>
                <div class="sign-name">( .................................................. )</div>
            </td>
        </tr>
    </table>

    <div class="footer-fixed">
        Kantor Imigrasi Kelas I TPI Banjarmasin &mdash; {{ $report['title'] }}
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $text = "Halaman {PAGE_NUM} dari {PAGE_COUNT}";
            $size = 7.5;
            $font = $fontMetrics->getFont("DejaVu Sans", "normal");
            $x = $pdf->get_width() - 95;
            $y = $pdf->get_height() - 28;
            $pdf->page_text($x, $y, $text, $font, $size, [0.42, 0.45, 0.50]);
        }
    </script>
</body>
</html>
