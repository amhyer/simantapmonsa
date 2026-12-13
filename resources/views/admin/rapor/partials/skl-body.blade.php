@php
    $lulus = $kelulusan?->lulus ?? false;
    $namaSekolah = $sekolah->nama_sekolah ?? 'Sekolah Dasar';
@endphp
<div class="skl-page">
    <div class="kop">
        <div class="instansi">PEMERINTAH DAERAH</div>
        <h2>{{ $namaSekolah }}</h2>
        <p>
            @if($sekolah?->alamat){{ $sekolah->alamat }}@endif
            @if($sekolah?->kecamatan), Kec. {{ $sekolah->kecamatan }}@endif
            @if($sekolah?->kota), {{ $sekolah->kota }}@endif
            @if($sekolah?->npsn) &bull; NPSN {{ $sekolah->npsn }}@endif
        </p>
    </div>

    <h3 class="judul">SURAT KETERANGAN LULUS</h3>
    <p class="nomor">Nomor: {{ $kelulusan?->nomor_skl ?: '......................../SKL/'.date('Y') }}</p>

    <p class="pembuka">Yang bertanda tangan di bawah ini Kepala {{ $namaSekolah }}, dengan ini menerangkan bahwa:</p>

    <table class="bio">
        <tr><td style="width:170px">Nama Lengkap</td><td style="width:12px">:</td><td><strong>{{ $siswa->nama_peserta_didik }}</strong></td></tr>
        <tr><td>NIS / NISN</td><td>:</td><td>{{ $siswa->nis ?: '-' }} / {{ $siswa->nisn ?: '-' }}</td></tr>
        <tr><td>Jenis Kelamin</td><td>:</td><td>{{ $siswa->jenis_kelamin === 'P' ? 'Perempuan' : ($siswa->jenis_kelamin === 'L' ? 'Laki-laki' : ($siswa->jenis_kelamin ?? '-')) }}</td></tr>
        <tr><td>Kelas Terakhir</td><td>:</td><td>{{ $siswa->kelas ?: '-' }}</td></tr>
        <tr><td>Tahun Ajaran</td><td>:</td><td>{{ $tahunAjaran }}</td></tr>
    </table>

    <p>
        Berdasarkan hasil penilaian akhir semester dan kriteria kelulusan yang ditetapkan sekolah,
        siswa tersebut di atas dinyatakan:
    </p>
    <p class="status {{ $lulus ? 'lulus' : 'tidak-lulus' }}">{{ $lulus ? 'LULUS' : 'TIDAK LULUS' }}</p>
    <p>
        dari satuan pendidikan {{ $namaSekolah }} pada tahun ajaran {{ $tahunAjaran }}.
        @if($kelulusan?->catatan)
            <br><em>Catatan: {{ $kelulusan->catatan }}</em>
        @endif
    </p>
    <p>Surat keterangan ini dipergunakan sebagaimana mestinya.</p>

    <table class="ttd">
        <tr>
            <td style="width:55%"></td>
            <td>
                {{ $sekolah->kota ?? '................' }}, {{ $kelulusan?->tanggal_skl?->translatedFormat('d F Y') ?? date('d F Y') }}<br>
                Kepala Sekolah
                <div class="ruang"></div>
                <strong><u>{{ $sekolah->kepala_sekolah ?? '..............................' }}</u></strong>
            </td>
        </tr>
    </table>
</div>
