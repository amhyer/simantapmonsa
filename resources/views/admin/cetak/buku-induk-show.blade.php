<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buku Induk Siswa - {{ $siswa->nama_peserta_didik }}</title>
    <style>
        @page { size: A4; margin: 1.5cm; }
        body { font-family: "Times New Roman", Times, serif; color: #000; margin: 28px; }
        .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 16px; }
        .kop h2 { margin: 0; font-size: 19px; text-transform: uppercase; }
        table.bio { width: 100%; font-size: 13px; margin-bottom: 16px; }
        table.bio td { padding: 3px 6px; }
        table.nilai { width: 100%; border-collapse: collapse; font-size: 12.5px; margin-bottom: 16px; }
        table.nilai th, table.nilai td { border: 1px solid #000; padding: 5px 8px; }
        table.nilai th { background: #f0f0f0; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:14px">
        <button onclick="window.print()" style="padding:7px 14px;cursor:pointer">Cetak / Simpan PDF</button>
        <a href="{{ route('admin.cetak.nilai') }}" style="margin-left:8px">Kembali</a>
    </div>

    @include('admin.cetak.partials.buku-induk-body', [
        'siswa' => $siswa,
        'sekolah' => $sekolah,
        'riwayatNilai' => $riwayatNilai,
    ])
</body>
</html>
