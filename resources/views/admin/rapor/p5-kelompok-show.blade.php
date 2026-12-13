@extends('layouts.admin-with-tabs')

@section('title', 'Anggota Kelompok P5 - SIMANTAP')

@section('page_title', 'Kelompok P5 — ' . $kelompok->nama)
@section('page_subtitle', 'Atur anggota kelompok projek')

@section('header_actions')
    <a href="{{ route('admin.rapor.p5.kelompok') }}" class="btn btn-sm btn-ghost"><i class="fas fa-arrow-left"></i> Daftar Kelompok</a>
@endsection

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Informasi Kelompok</h3>
            <span class="tag tag-primary">{{ $kelompok->anggota->count() }} anggota</span>
        </div>
        <div class="card-body" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;font-size:13px">
            <div><span style="color:var(--muted)">Tingkat</span><div><b>{{ $kelompok->tingkat ?: '-' }}</b></div></div>
            <div><span style="color:var(--muted)">Fase</span><div><b>{{ $kelompok->fase ?: '-' }}</b></div></div>
            <div><span style="color:var(--muted)">Koordinator</span><div><b>{{ $kelompok->koordinator?->nama_lengkap ?? '-' }}</b></div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Pilih Anggota</h3>
            <input type="text" id="cariAnggotaP5" placeholder="Cari nama / NISN..." class="form-control" style="width:230px" oninput="filterAnggotaP5(this.value)">
        </div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.kelompok.anggota', $kelompok) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="table-wrapper" style="max-height:520px;overflow:auto">
                    <table id="tabelAnggotaP5">
                        <thead>
                            <tr>
                                <th style="width:50px;text-align:center"><input type="checkbox" onclick="document.querySelectorAll('#tabelAnggotaP5 .cek-anggota').forEach(c=>c.checked=this.checked)" aria-label="Pilih semua"></th>
                                <th>Nama Siswa</th>
                                <th>NISN / NIS</th>
                                <th>Kelas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($siswa as $s)
                                <tr>
                                    <td style="text-align:center"><input type="checkbox" class="cek-anggota" name="anggota[]" value="{{ $s->id }}" @checked(in_array($s->id, $anggotaIds))></td>
                                    <td><b>{{ $s->nama_peserta_didik }}</b></td>
                                    <td>{{ $s->nisn ?: $s->nis }}</td>
                                    <td>{{ $s->kelas ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr class="table-empty"><td colspan="4">Belum ada siswa aktif.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div style="margin-top:12px;display:flex;justify-content:flex-end">
                    <button type="submit" class="btn">Simpan Anggota</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function filterAnggotaP5(keyword) {
            keyword = keyword.toLowerCase();
            document.querySelectorAll('#tabelAnggotaP5 tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().includes(keyword) ? '' : 'none';
            });
        }
    </script>
@endsection
