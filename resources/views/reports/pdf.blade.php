<!DOCTYPE html>
<html lang="{{ ($locale ?? 'id') === 'en' ? 'en' : 'id' }}">
<head>
  <meta charset="utf-8">
  <title>{{ $report['title'] }} — Jhonlin Magazine</title>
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
    /* Tanggal Cetak Pojok Kanan Atas */
    .print-meta-top {
      text-align: right;
      font-size: 7.5pt;
      color: #4b5563;
      margin-bottom: 4px;
    }
    /* Kop Surat General Instansi */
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
      font-size: 14pt;
      font-weight: bold;
      letter-spacing: 0.6px;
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
    /* Judul Laporan */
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
    /* Ringkasan KPI */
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
    /* Tabel Data Formal Ramah Cetak */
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
      border: 1px solid #374151;
      font-size: 8pt;
    }
    table.data-table td {
      padding: 5px 6px;
      border: 1px solid #9ca3af;
      vertical-align: top;
      word-wrap: break-word;
    }
    table.data-table tbody tr:nth-child(even) {
      background: #fafafa;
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
    /* Tanda Tangan */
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
    $isEn = ($locale ?? 'id') === 'en';
    $logoFile = public_path('images/jhonlinmagz-logo.png');
    $logoDataUri = is_file($logoFile)
      ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoFile))
      : null;
  @endphp

  <div class="print-meta-top">{{ $isEn ? 'Printed' : 'Tanggal Cetak' }}: {{ $report['meta']['printed_at'] }}</div>

  <div class="kop">
    <table class="kop-table">
      <tr>
        <td class="kop-logo-cell">
          @if ($logoDataUri)
            <img src="{{ $logoDataUri }}" alt="JhonlinMagz" class="kop-logo">
          @endif
        </td>
        <td class="kop-text-cell">
          <div class="kop-org">JHONLIN MAGAZINE (JHONLINMAGZ)</div>
          <div class="kop-sub">Media Korporat PT Jhonlin Group</div>
          <div class="kop-addr">
            Jl. Raya Kodeco Km. 1, Ds. Gunung Antasari, Kec. Simpang Empat, Kab. Tanah Bumbu, Kalimantan Selatan 72271
          </div>
        </td>
      </tr>
    </table>
  </div>

  <div class="title-block">
    <div class="report-title">{{ $report['title'] }}</div>
    <div class="report-sub">{{ $report['subtitle'] }}</div>
  </div>

  <table class="kpi-table">
    <tr>
      @foreach ($report['kpis'] as $kpi)
        <td class="kpi-cell">
          <div class="kpi-label">{{ $kpi['label'] }}</div>
          <div class="kpi-val">{{ $kpi['value'] }}</div>
        </td>
      @endforeach
    </tr>
  </table>

  @if (count($report['rows']) === 0)
    <div class="empty-box">
      {{ $isEn ? 'No data matches the selected period and account filter.' : 'Tidak ada data yang sesuai dengan filter periode dan akun yang dipilih.' }}
    </div>
  @else
    <table class="data-table">
      <thead>
        <tr>
          <th class="text-center" style="width: 26px;">No</th>
          @foreach ($report['columns'] as $col)
            <th class="{{ ($col['align'] ?? 'left') === 'right' ? 'text-right' : '' }}">{{ $col['label'] }}</th>
          @endforeach
        </tr>
      </thead>
      <tbody>
        @foreach ($report['rows'] as $idx => $row)
          <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            @foreach ($report['columns'] as $col)
              @php
                $val = $row[$col['key']] ?? '—';
                $isRight = ($col['align'] ?? 'left') === 'right';
                $display = is_int($val) ? number_format($val) : $val;
              @endphp
              <td class="{{ $isRight ? 'text-right' : '' }}">{{ $display }}</td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif

  <table class="sign-table">
    <tr>
      <td>
        {{ $isEn ? 'Prepared by,' : 'Dibuat oleh,' }}<br>{{ $isEn ? 'Editorial Operator' : 'Operator Redaksi' }}
        <div class="sign-space"></div>
        <div class="sign-name">{{ $report['meta']['operator'] }}</div>
      </td>
      <td>
        Tanah Bumbu, {{ now('Asia/Makassar')->format('d F Y') }}<br>{{ $isEn ? 'Approved by, Chief Editor' : 'Mengetahui, Pimpinan Redaksi' }}
        <div class="sign-space"></div>
        <div class="sign-name">( .................................................. )</div>
      </td>
    </tr>
  </table>

  <div class="footer-fixed">
    Jhonlin Magazine (JhonlinMagz) — {{ $report['title'] }}
  </div>

  <script type="text/php">
    if (isset($pdf)) {
      $text = "{{ $isEn ? 'Page {PAGE_NUM} of {PAGE_COUNT}' : 'Halaman {PAGE_NUM} dari {PAGE_COUNT}' }}";
      $size = 7.5;
      $font = $fontMetrics->getFont("DejaVu Sans", "normal");
      $x = $pdf->get_width() - 95;
      $y = $pdf->get_height() - 28;
      $pdf->page_text($x, $y, $text, $font, $size, [0.42, 0.45, 0.50]);
    }
  </script>
</body>
</html>
