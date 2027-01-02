@extends('layouts.app')

@section('title', 'Data Siswa - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Data Siswa')
@section('page_subtitle', 'Kelola peserta didik di kelas Anda')

@section('header_actions')
    <a href="{{ route('guru.siswa.pungut') }}" class="btn btn-ghost btn-sm" style="color:var(--gold)">
        <i class="fas fa-file-import"></i> Ambil dari Kelas Lain
    </a>
    <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('imporForm').style.display='block'">
        <i class="fas fa-upload"></i> Impor CSV
    </button>
    <a href="{{ route('guru.siswa.unduh') }}" class="btn btn-ghost btn-sm">
        <i class="fas fa-download"></i> Unduh CSV
    </a>
    <a href="{{ route('guru.siswa.create') }}" class="btn btn-primary btn-sm">
        <i class="fas fa-plus"></i> Tambah Siswa
    </a>
@endsection

@section('content')
    <div style="background:var(--ok-soft);border:1px solid var(--ok);border-radius:var(--radius-md);padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div style="display:flex;align-items:center;gap:10px">
            <i class="fas fa-database" style="color:var(--ok);font-size:18px"></i>
            <div>
                <b style="color:var(--text);font-size:13px">Single Source of Truth (Data Terpusat Dapodik)</b>
                <div style="font-size:12px;color:var(--muted)">Data siswa ditarik otomatis dari Dapodik dan langsung tersebar ke seluruh modul (CBT, e-Rapor, Presensi, Analisis). Anda tidak perlu mengunggah ulang data siswa.</div>
            </div>
        </div>
        @if(isset($kelasList) && count($kelasList) > 0)
            <form method="GET" action="{{ route('guru.siswa.index') }}" style="display:flex;align-items:center;gap:8px;margin:0">
                <label for="fld-guru-siswa-kelas" style="font-size:12px;font-weight:600;color:var(--text);white-space:nowrap">Pilih Kelas:</label>
                <select id="fld-guru-siswa-kelas" name="kelas" onchange="this.form.submit()" class="form-control" style="min-width:130px;font-size:12.5px;font-weight:600">
                    @foreach($kelasList as $k)
                        <option value="{{ $k }}" @selected(isset($selectedKelas) && $selectedKelas === $k)>{{ str_starts_with($k, 'Kelas ') ? $k : 'Kelas ' . $k }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    <div id="imporForm" style="display:none;margin-bottom:16px">
        <div class="card">
            <div class="card-body">
                <form action="{{ route('guru.siswa.impor') }}" method="POST">
                    @csrf
                    <div style="margin-bottom:12px">
                        <label class="form-label" for="fld-guru-siswa-csv">Tempel data CSV</label>
                        <textarea id="fld-guru-siswa-csv" name="csv" rows="6" class="form-control w-100" style="font-family:monospace;font-size:13px"
                            placeholder="Nama,NIS,L/P,Kelas&#10;Andi Nurul,2401001,P,V A&#10;Muh. Rizky,2401002,L,V A"></textarea>
                        <div style="font-size:12px;color:var(--muted);margin-top:6px">Format: Nama, NIS, L/P (opsional), Kelas (opsional). Header akan diabaikan.</div>
                    </div>
                    <div style="display:flex;gap:10px">
                        <button type="submit" class="btn btn-primary btn-sm">Impor</button>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('imporForm').style.display='none'">Batal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-users" style="margin-right:8px;color:var(--navy)"></i>Daftar Siswa</h3>
            <span class="tag tag-mut">{{ $siswa->where('aktif', true)->count() }} aktif</span>
        </div>
        <div class="card-body tight">
            @if($siswa->count())
                <div class="table-wrapper" role="region" aria-label="Daftar Siswa" tabindex="0">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>NIS</th>
                                <th style="text-align:center">L/P</th>
                                <th>Kelas</th>
                                <th>Kode Orang Tua</th>
                                <th style="text-align:right">Nilai Akhir</th>
                                <th style="text-align:center">Status</th>
                                <th style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $nilaiService = app(\App\Services\NilaiService::class);
                                $kkmGuru = (int) getKKM(auth()->id());
                            @endphp
                            @foreach($siswa as $s)
                                @php
                                    $na = $nilaiService->hitungNilaiAkhir($s->id);
                                    $predikat = $na['nilai_akhir'] > 0 ? $nilaiService->getPredikat($na['nilai_akhir'], $kkmGuru) : null;
                                @endphp
                                <tr>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:11px">
                                            <span class="avatar">{{ substr($s->nama_peserta_didik, 0, 2) }}</span>
                                            <div>
                                                <b>{{ $s->nama_peserta_didik }}</b>
                                                @if($s->dapodik_id)
                                                    <span class="guru-pill-info" style="font-size:9.5px;padding:1px 6px;margin-left:4px" title="Data dari Dapodik">DAPODIK</span>
                                                @endif
                                                <div style="font-size:12px;color:var(--muted)">{{ $s->aktif ? 'Aktif' : 'Nonaktif' }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>{{ $s->nis }}</td>
                                    <td style="text-align:center">{{ $s->jenis_kelamin }}</td>
                                    <td>{{ $s->kelas }}</td>
                                    <td>
                                        <code class="guru-kbd" style="font-size:12.5px;padding:2px 8px">{{ $s->nama_orang_tua }}</code>
                                    </td>
                                    <td style="text-align:right">
                                        @if($na['nilai_akhir'] > 0)
                                            <b>{{ formatAngka($na['nilai_akhir'], 1) }}</b>
                                        @else
                                            <span style="color:var(--muted)">—</span>
                                        @endif
                                    </td>
                                    <td style="text-align:center">
                                        @if($predikat)
                                            <span class="tag {{ $predikat['kelas'] === 'ok' ? 'tag-ok' : ($predikat['kelas'] === 'warn' ? 'tag-warn' : 'tag-bad') }}">{{ $predikat['huruf'] }}</span>
                                        @else
                                            <span class="tag tag-mut">—</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('guru.siswa.edit', $s) }}" class="btn btn-ghost btn-sm">Ubah</a>
                                        <button type="button" onclick="hapusSiswa('{{ $s->id }}', '{{ addslashes($s->nama_peserta_didik) }}')" class="btn btn-ghost btn-sm" style="color:var(--bad)">Hapus</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon" style="color:var(--navy)"><i class="fas fa-users"></i></div>
                    <h4>Belum ada siswa</h4>
                    <p>Tambahkan siswa satu per satu atau impor dari berkas CSV.</p>
                </div>
            @endif
        </div>
    </div>

    <div class="note" style="margin-top:16px">
        <b>Kode orang tua bersifat pribadi.</b> Bagikan kepada wali murid agar mereka dapat memantau perkembangan anaknya tanpa dapat mengubah data.
    </div>

    <script>
        function hapusSiswa(id, nama) {
            if (confirm(`Apakah yakin ingin menghapus ${nama}?`)) {
                fetch(`/guru/siswa/${id}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                }).then(() => location.reload());
            }
        }
    </script>
@endsection
