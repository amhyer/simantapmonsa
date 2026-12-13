@extends('layouts.admin-with-tabs')

@section('title', 'Nilai Kokurikuler - SIMANTAP')

@section('page_title', 'Nilai Kokurikuler')
@section('page_subtitle', 'Penilaian dan deskripsi capaian kegiatan kokurikuler per siswa')

@section('header_actions')
    <a href="{{ route('admin.kokurikuler.kegiatan') }}" class="btn btn-sm btn-ghost"><i class="fas fa-arrow-left"></i> Kegiatan</a>
@endsection

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.kokurikuler.nilai') }}" method="GET" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;align-items:end">
                <div>
                    <label for="fld-nilai-kokurikuler-kegiatan" class="form-label">Kegiatan</label>
                    <select id="fld-nilai-kokurikuler-kegiatan" name="kegiatan_id" class="form-control">
                        @foreach($daftarKegiatan as $k)
                            <option value="{{ $k->id }}" @selected($kegiatan?->id === $k->id)>{{ $k->nama }}{{ $k->kelas ? ' — '.$k->kelas : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-nilai-kokurikuler-kelas" class="form-label">Kelas</label>
                    <select id="fld-nilai-kokurikuler-kelas" name="kelas" class="form-control">
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($kelas === $k)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-nilai-kokurikuler-semester" class="form-label">Semester</label>
                    <select id="fld-nilai-kokurikuler-semester" name="semester" class="form-control">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div>
                    <label for="fld-nilai-kokurikuler-tahun" class="form-label">Tahun Ajaran</label>
                    <input id="fld-nilai-kokurikuler-tahun" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    @if(! $kegiatan)
        <div class="card">
            <div class="card-body" style="text-align:center;padding:28px;color:var(--muted)">
                Belum ada kegiatan kokurikuler aktif. <a href="{{ route('admin.kokurikuler.kegiatan') }}">Tambahkan kegiatan</a> terlebih dahulu.
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 style="margin:0">{{ $kegiatan->nama }}</h3>
                    <small style="color:var(--muted)">
                        {{ $kegiatan->tema?->nama ?? '-' }} &bull; {{ $kelas ?: 'semua kelas' }} &bull; {{ $semester }} {{ $tahunAjaran }}
                    </small>
                </div>
                <span class="tag tag-primary">{{ $siswa->count() }} siswa</span>
            </div>
            <div class="card-body tight">
                <form action="{{ route('admin.kokurikuler.nilai.simpan') }}" method="POST">
                    @csrf
                    <input type="hidden" name="kegiatan_id" value="{{ $kegiatan->id }}">
                    <input type="hidden" name="kelas" value="{{ $kelas }}">
                    <input type="hidden" name="semester" value="{{ $semester }}">
                    <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">

                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:44px">No</th>
                                    <th style="min-width:180px">Siswa</th>
                                    <th style="width:170px">Predikat</th>
                                    <th>Deskripsi Capaian</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($siswa as $i => $s)
                                    @php $rec = $nilai->get($s->id); @endphp
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <b>{{ $s->nama_peserta_didik }}</b>
                                            <div style="font-size:11.5px;color:var(--muted)">{{ $s->nisn ?: $s->nis }}</div>
                                        </td>
                                        <td>
                                            <select name="nilai[{{ $s->id }}][predikat]" class="form-control" aria-label="Predikat {{ $s->nama_peserta_didik }}">
                                                <option value="">— Belum dinilai —</option>
                                                @foreach(['BB' => 'BB (Belum Berkembang)', 'MB' => 'MB (Mulai Berkembang)', 'BSH' => 'BSH (Sesuai Harapan)', 'SB' => 'SB (Sangat Berkembang)'] as $kode => $label)
                                                    <option value="{{ $kode }}" @selected(($rec->predikat ?? '') === $kode)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input type="text" name="nilai[{{ $s->id }}][deskripsi]" value="{{ $rec->deskripsi ?? '' }}" maxlength="500" class="form-control" placeholder="Deskripsi capaian kegiatan...">
                                        </td>
                                    </tr>
                                @empty
                                    <tr class="table-empty"><td colspan="4">Belum ada siswa aktif di kelas ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($siswa->isNotEmpty())
                        <div style="padding:16px;border-top:1px solid var(--line);display:flex;justify-content:flex-end">
                            <button type="submit" class="btn">Simpan Nilai Kokurikuler</button>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px">
            <div class="card-header">
                <h3>Import Nilai Kokurikuler</h3>
                <a href="{{ route('admin.kokurikuler.nilai.template', [
                    'kegiatan_id' => $kegiatan->id,
                    'kelas' => $kelas,
                    'semester' => $semester,
                    'tahun_ajaran' => $tahunAjaran,
                ]) }}" class="btn btn-sm btn-ghost"><i class="fas fa-download"></i> Unduh Template CSV</a>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.kokurikuler.nilai.import') }}" method="POST" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                    @csrf
                    <input type="hidden" name="kegiatan_id" value="{{ $kegiatan->id }}">
                    <input type="hidden" name="kelas" value="{{ $kelas }}">
                    <input type="hidden" name="semester" value="{{ $semester }}">
                    <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                    <div style="flex:1;min-width:240px">
                        <label for="fld-import-nilai-kokurikuler" class="form-label">File CSV</label>
                        <input id="fld-import-nilai-kokurikuler" type="file" name="file" accept=".csv,text/csv" class="form-control" required>
                        <small style="color:var(--muted)">Header: nisn,predikat,deskripsi. Predikat: BB, MB, BSH, atau SB.</small>
                    </div>
                    <button type="submit" class="btn btn-sm">Import Nilai</button>
                </form>
            </div>
        </div>
    @endif
@endsection
