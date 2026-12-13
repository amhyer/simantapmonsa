<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>SKL Kelas {{ $siswa->first()?->kelas ?? '' }} - {{ $tahunAjaran }}</title>
    <style>
        @page { size: A4; margin: 2cm; }
        body { font-family: "Times New Roman", Times, serif; color: #000; margin: 24px; font-size: 14px; }
        .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 18px; }
        .kop .instansi { font-size: 13px; letter-spacing: 1px; }
        .kop h2 { margin: 4px 0; font-size: 20px; text-transform: uppercase; }
        .kop p { margin: 0; font-size: 12px; }
        .judul { text-align: center; text-decoration: underline; font-size: 17px; letter-spacing: 1px; margin: 14px 0 2px; }
        .nomor { text-align: center; margin: 0 0 22px; }
        .pembuka { margin-bottom: 10px; }
        table.bio { width: 100%; margin: 10px 0 16px; font-size: 14px; }
        table.bio td { padding: 3px 4px; vertical-align: top; }
        :root { --bad: #B42318; }
        .status { text-align: center; font-size: 26px; font-weight: bold; letter-spacing: 4px; margin: 14px 0; border: 2px solid #000; padding: 8px; }
        .status.tidak-lulus { color: var(--bad); }
        table.ttd { width: 100%; margin-top: 40px; font-size: 14px; }
        table.ttd td { vertical-align: top; text-align: center; }
        .ruang { height: 72px; }
        .skl-page { page-break-after: always; }
        .skl-page:last-child { page-break-after: auto; }
        @media print { .no-print { display: none !important; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom:14px">
        <button onclick="window.print()" style="padding:7px 14px;cursor:pointer">Cetak / Simpan PDF</button>
        <a href="{{ route('admin.rapor.kelulusan', ['tahun_ajaran' => $tahunAjaran]) }}" style="margin-left:8px">Kembali</a>
    </div>

    @php
        $siswaLulus = $siswa->filter(fn ($s) => ($kelulusan->get($s->id)?->lulus) === true);
    @endphp

    @if($siswaLulus->isEmpty())
        <p style="text-align:center;color:var(--bad);font-size:15px">
            Belum ada siswa berstatus <b>LULUS</b> pada kelas ini untuk tahun ajaran {{ $tahunAjaran }}.
        </p>
    @else
        @foreach($siswaLulus as $s)
            @include('admin.rapor.partials.skl-body', [
                'siswa' => $s,
                'sekolah' => $sekolah,
                'kelulusan' => $kelulusan->get($s->id),
                'tahunAjaran' => $tahunAjaran,
            ])
        @endforeach
    @endif
</body>
</html>
