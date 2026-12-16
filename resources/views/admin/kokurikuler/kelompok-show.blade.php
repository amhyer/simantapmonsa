@extends('layouts.admin-with-tabs')

@section('title', 'Data Anggota Kelompok - SIMANTAP')

@section('page_title', 'Data Anggota Kelompok: ' . $kelompok->nama)
@section('page_subtitle', ($kelompok->kegiatan?->nama ?? '-') . ' · ' . ($kelompok->kegiatan?->tema?->nama ?? '-'))

@section('header_actions')
    <a href="{{ route('admin.kokurikuler.kelompok') }}" class="btn btn-sm btn-ghost">← Kembali</a>
@endsection

@section('content')
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <h3>Data Anggota Kelompok ({{ count($anggotaIds) }} siswa terpilih)</h3>
            @if(count($anggotaIds) > 0)
                <form action="{{ route('admin.kokurikuler.anggota.update', $kelompok) }}" method="POST" style="margin:0" onsubmit="return confirm('Hapus semua anggota dari kelompok ini?')">
                    @csrf
                    @method('PUT')
                    <button type="submit" class="btn btn-sm" style="background:var(--bad);border-color:var(--bad);color:#fff">
                        <i class="fas fa-trash"></i> Hapus Semua Anggota
                    </button>
                </form>
            @endif
        </div>
        <div class="card-body">
            <form action="{{ route('admin.kokurikuler.anggota.update', $kelompok) }}" method="POST">
                @csrf
                @method('PUT')
                <div style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:12px">
                    <div style="min-width:200px">
                        <label for="filterKelasReguler" class="form-label">Pilih Kelas Reguler</label>
                        <select id="filterKelasReguler" class="form-control" onchange="filterAnggota()">
                            <option value="">Semua Kelas</option>
                            @foreach(($kelasList ?? collect()) as $k)
                                <option value="{{ $k }}">{{ $k }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="flex:1;min-width:200px">
                        <label for="searchAnggota" class="form-label">Cari Siswa (Nama / NISN)</label>
                        <input type="search" id="searchAnggota" placeholder="Cari nama, NIS, atau NISN..." class="form-control" oninput="filterAnggota()">
                    </div>
                    <button type="button" class="btn btn-sm btn-ghost" onclick="pilihSemuaTerlihat(true)">+ Tambahkan Semua Kelas Ini</button>
                    <button type="button" class="btn btn-sm btn-ghost" onclick="pilihSemuaTerlihat(false)">Kosongkan Pilihan Terlihat</button>
                </div>

                <div id="daftarAnggota" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:8px;max-height:440px;overflow-y:auto;border:1px solid #E4E7EC;border-radius:8px;padding:12px">
                    @foreach($siswa as $s)
                        <label data-kelas="{{ $s->kelas ?? '' }}" style="display:flex;align-items:center;gap:8px;font-size:13px;padding:6px 8px;border-radius:6px;cursor:pointer" onmouseover="this.style.background='#F6F8FB'" onmouseout="this.style.background=''">
                            <input type="checkbox" name="anggota[]" value="{{ $s->id }}" {{ in_array($s->id, $anggotaIds) ? 'checked' : '' }}>
                            <span><b>{{ $s->nama_peserta_didik }}</b> <span style="color:#667085">({{ $s->nisn ?: $s->nis }} · {{ $s->kelas ?? '-' }})</span></span>
                        </label>
                    @endforeach
                </div>
                <div style="margin-top:14px;display:flex;justify-content:flex-end">
                    <button type="submit" class="btn btn-sm btn-primary">Simpan Anggota</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function filterAnggota() {
            const kelas = (document.getElementById('filterKelasReguler')?.value || '').toLowerCase();
            const keyword = (document.getElementById('searchAnggota')?.value || '').toLowerCase().trim();
            document.querySelectorAll('#daftarAnggota label').forEach(function (row) {
                const rowKelas = (row.getAttribute('data-kelas') || '').toLowerCase();
                const matchKelas = !kelas || rowKelas === kelas;
                const matchKey = !keyword || row.textContent.toLowerCase().includes(keyword);
                row.style.display = (matchKelas && matchKey) ? 'flex' : 'none';
            });
        }
        function pilihSemuaTerlihat(checked) {
            document.querySelectorAll('#daftarAnggota label').forEach(function (row) {
                if (row.style.display !== 'none') {
                    const cb = row.querySelector('input[type="checkbox"]');
                    if (cb) cb.checked = checked;
                }
            });
        }
    </script>
@endsection
