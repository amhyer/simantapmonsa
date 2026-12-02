<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judul ?? 'Cetak Kartu Identitas' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm 10mm;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, sans-serif;
            color: #101828;
            font-size: 7pt;
        }
        table.sheet-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5mm 3mm;
        }
        td.card-cell {
            width: 50%;
            vertical-align: top;
            padding: 0;
        }
        .id-card {
            width: 85.6mm;
            height: 54mm;
            border: 0.3mm dashed #98A2B3;
            border-radius: 3mm;
            overflow: hidden;
            background: #FFFFFF;
            page-break-inside: avoid;
        }
        .card-header {
            height: 10.5mm;
            color: #FFFFFF;
            padding: 1.5mm 3mm;
            box-sizing: border-box;
        }
        .card-body {
            height: 37.5mm;
            padding: 1.8mm 3mm;
            box-sizing: border-box;
        }
        .card-footer {
            height: 5.5mm;
            padding: 1mm 3mm;
            font-size: 5.2pt;
            color: #475467;
            box-sizing: border-box;
            border-top: 0.3pt solid #E4E7EC;
        }
        .inner-table {
            width: 100%;
            border-collapse: collapse;
        }
        .photo-box {
            width: 15mm;
            height: 19mm;
            border-radius: 1.5mm;
            overflow: hidden;
            text-align: center;
            vertical-align: middle;
            font-weight: bold;
            font-size: 9pt;
        }
        .qr-box {
            width: 21mm;
            height: 21mm;
            border: 0.5pt solid #E4E7EC;
            padding: 0.8mm;
            background: #FFFFFF;
            text-align: center;
        }
        .rules-list {
            margin: 0;
            padding-left: 3.5mm;
            font-size: 5.2pt;
            line-height: 1.25;
            color: #344054;
        }
        .rules-list li {
            margin-bottom: 0.4mm;
        }
    </style>
</head>
<body>
@php
    $palettes = [
        'violet' => ['bg' => '#5B21B6', 'accent' => '#5B21B6', 'soft' => '#F5F3FF', 'border' => '#DDD6FE'],
        'blue' => ['bg' => '#1D4ED8', 'accent' => '#1D4ED8', 'soft' => '#EFF6FF', 'border' => '#BFDBFE'],
        'emerald' => ['bg' => '#047857', 'accent' => '#047857', 'soft' => '#ECFDF5', 'border' => '#A7F3D0'],
        'amber' => ['bg' => '#B45309', 'accent' => '#B45309', 'soft' => '#FFFBEB', 'border' => '#FDE68A'],
    ];

    $sisiMode = $sisi ?? 'depan';
    $renderItems = [];
    foreach (($cards ?? []) as $card) {
        if ($sisiMode === 'belakang') {
            $renderItems[] = ['side' => 'back', 'card' => $card];
        } elseif ($sisiMode === 'bolak-balik') {
            $renderItems[] = ['side' => 'front', 'card' => $card];
            $renderItems[] = ['side' => 'back', 'card' => $card];
        } else {
            $renderItems[] = ['side' => 'front', 'card' => $card];
        }
    }
    $rows = array_chunk($renderItems, 2);
@endphp

<table class="sheet-grid">
    @foreach($rows as $pair)
        <tr>
            @foreach($pair as $item)
                @php
                    $card = $item['card'];
                    $side = $item['side'];
                    $theme = $palettes[$card['tema'] ?? 'blue'] ?? $palettes['blue'];
                @endphp
                <td class="card-cell">
                    @if($side === 'front')
                        <div class="id-card">
                            <div class="card-header" style="background:{{ $theme['bg'] }};">
                                <table class="inner-table">
                                    <tr>
                                        <td>
                                            <div style="font-size:5.8pt;font-weight:bold;text-transform:uppercase;letter-spacing:0.4pt;">{{ $card['badge'] }}</div>
                                            <div style="font-size:7.6pt;font-weight:bold;margin-top:0.3mm;">{{ $card['sekolah']['nama'] ?? 'SIMANTAP Sekolah' }}</div>
                                            <div style="font-size:5.4pt;">NPSN: {{ $card['sekolah']['npsn'] ?? '-' }} · {{ $card['sekolah']['kota'] ?? '-' }}</div>
                                        </td>
                                        <td style="width:7mm;text-align:right;vertical-align:middle;">
                                            <div style="width:6.5mm;height:6.5mm;line-height:6.5mm;text-align:center;border:0.5pt solid #FFFFFF;border-radius:1.5mm;font-size:6pt;font-weight:bold;">SM</div>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="card-body">
                                <table class="inner-table">
                                    <tr>
                                        <td style="vertical-align:top;padding-right:2mm;">
                                            <table class="inner-table">
                                                <tr>
                                                    <td style="width:16mm;vertical-align:top;">
                                                        @if(!empty($card['foto_data_uri']))
                                                            <img src="{{ $card['foto_data_uri'] }}" alt="Foto" style="width:15mm;height:19mm;object-fit:cover;border:0.5pt solid {{ $theme['border'] }};border-radius:1.5mm;">
                                                        @else
                                                            <div class="photo-box" style="background:{{ $theme['soft'] }};color:{{ $theme['accent'] }};border:0.5pt solid {{ $theme['border'] }};line-height:19mm;">
                                                                {{ $card['inisial'] ?? 'ID' }}
                                                            </div>
                                                        @endif
                                                    </td>
                                                    <td style="vertical-align:top;padding-left:2mm;">
                                                        <div style="font-size:7.6pt;font-weight:bold;line-height:1.2;color:#101828;">{{ $card['nama'] }}</div>
                                                        <div style="margin-top:1mm;">
                                                            <span style="display:inline-block;padding:0.4mm 1.5mm;border-radius:3mm;background:{{ $theme['soft'] }};color:{{ $theme['accent'] }};font-size:5.4pt;font-weight:bold;">
                                                                {{ $card['kode_kartu'] }}
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </table>

                                            <table class="inner-table" style="margin-top:1.5mm;border-top:0.4pt dashed #E4E7EC;padding-top:1mm;">
                                                <tr>
                                                    <td style="width:52%;padding-top:1mm;">
                                                        <div style="font-size:4.8pt;color:#667085;text-transform:uppercase;">{{ $card['nomor_induk_label'] }}</div>
                                                        <div style="font-size:5.8pt;font-weight:bold;color:#1D2939;">{{ $card['nomor_induk'] }}</div>
                                                    </td>
                                                    <td style="width:48%;padding-top:1mm;">
                                                        <div style="font-size:4.8pt;color:#667085;text-transform:uppercase;">{{ $card['unit_label'] }}</div>
                                                        <div style="font-size:5.8pt;font-weight:bold;color:#1D2939;">{{ $card['unit'] }}</div>
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>

                                        <td style="width:23mm;text-align:center;vertical-align:middle;">
                                            @if(!empty($card['qr_data_uri']))
                                                <div class="qr-box">
                                                    <img src="{{ $card['qr_data_uri'] }}" alt="QR" style="width:20mm;height:20mm;">
                                                </div>
                                                <div style="font-size:4.8pt;font-weight:bold;color:#475467;margin-top:0.6mm;">SCAN ABSENSI</div>
                                            @elseif(!empty($card['eksternal_terhubung']))
                                                <div class="qr-box" style="background:#F9FAFB;border-style:dashed;">
                                                    <div style="font-size:5.4pt;font-weight:bold;color:#027A48;margin-top:6mm;">Kartu Fisik</div>
                                                    <div style="font-size:4.8pt;color:#667085;">Terkoneksi</div>
                                                </div>
                                            @else
                                                <div class="qr-box" style="background:#FEF3F2;border-style:dashed;border-color:#FECDCA;">
                                                    <div style="font-size:5pt;color:#B42318;margin-top:7mm;">Belum Terbit</div>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="card-footer" style="background:{{ $theme['soft'] }};border-top-color:{{ $theme['border'] }};">
                                <table class="inner-table">
                                    <tr>
                                        <td>{{ \Illuminate\Support\Str::limit((string) ($card['instruksi_scan'] ?? 'Kartu identitas resmi presensi SIMANTAP.'), 52) }}</td>
                                        <td style="text-align:right;font-weight:bold;color:{{ $theme['accent'] }};width:18mm;">ISO 7810 ID-1</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    @else
                        <div class="id-card">
                            <div class="card-header" style="background:{{ $theme['bg'] }};height:8mm;">
                                <table class="inner-table">
                                    <tr>
                                        <td>
                                            <div style="font-size:5.5pt;font-weight:bold;text-transform:uppercase;">TATA TERTIB &amp; KETENTUAN KARTU</div>
                                            <div style="font-size:6pt;">{{ $card['sekolah']['nama'] ?? 'SIMANTAP Sekolah' }}</div>
                                        </td>
                                        <td style="text-align:right;width:18mm;font-size:4.8pt;font-weight:bold;">SISI BELAKANG</td>
                                    </tr>
                                </table>
                            </div>

                            <div class="card-body" style="height:40mm;">
                                <ol class="rules-list">
                                    <li>Kartu identitas resmi bukti presensi &amp; keanggotaan sah di <strong>{{ $card['sekolah']['nama'] ?? 'sekolah' }}</strong>.</li>
                                    <li>Wajib dibawa setiap hari masuk &amp; digunakan untuk scan absensi.</li>
                                    <li>Dilarang merusak, meminjamkan, atau memindahtangankan kartu kepada pihak lain.</li>
                                    <li>Jika kartu hilang/rusak, segera lapor ke admin / TU sekolah.</li>
                                    <li>Penemu kartu dimohon mengembalikan ke alamat sekolah di bawah ini.</li>
                                </ol>

                                <table class="inner-table" style="margin-top:1.5mm;border-top:0.4pt dashed #E4E7EC;">
                                    <tr>
                                        <td style="width:58%;padding-top:1mm;font-size:4.8pt;color:#475467;vertical-align:top;">
                                            <div style="font-weight:bold;color:#1D2939;">Alamat &amp; Kontak:</div>
                                            <div>{{ \Illuminate\Support\Str::limit((string) ($card['sekolah']['alamat'] ?? '-'), 42) }}</div>
                                            <div>{{ $card['sekolah']['kota'] ?? '-' }}</div>
                                        </td>
                                        <td style="width:42%;padding-top:1mm;text-align:center;font-size:4.8pt;vertical-align:top;">
                                            <div>{{ $card['sekolah']['kota'] ?? 'Makassar' }}, {{ now()->translatedFormat('M Y') }}</div>
                                            <div style="font-weight:bold;">Kepala Sekolah,</div>
                                            <div style="height:4mm;"></div>
                                            <div style="font-weight:bold;text-decoration:underline;">{{ $card['sekolah']['kepala_sekolah'] ?? 'Kepala Sekolah' }}</div>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div class="card-footer" style="background:{{ $theme['soft'] }};border-top-color:{{ $theme['border'] }};">
                                <table class="inner-table">
                                    <tr>
                                        <td style="font-weight:bold;color:{{ $theme['accent'] }};">{{ $card['kode_kartu'] }}</td>
                                        <td style="text-align:right;color:#667085;">85.6 × 54 mm</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    @endif
                </td>
            @endforeach
            @if(count($pair) === 1)
                <td class="card-cell"></td>
            @endif
        </tr>
    @endforeach
</table>
</body>
</html>
