@extends('layouts.admin-with-tabs')

@section('title', 'Kelulusan & SKL - SIMANTAP')

@section('page_title', 'Kelulusan & Surat Keterangan Lulus')
@section('page_subtitle', 'Tetapkan status kelulusan per siswa dan cetak SKL per siswa maupun per kelas')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.rapor.kelulusan') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="min-width:160px">
                    <label for="fld-kelulusan-tahun" class="form-label">Tahun Ajaran</label>
                    <input id="fld-kelulusan-tahun" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control">
                </div>
                <div style="min-width:160px">
                    <label for="fld-kelulusan-kelas" class="form-label">Kelas</label>
                    <select id="fld-kelulusan-kelas" name="kelas" class="form-control">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($kelasFilter === $k)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:200px">
                    <label for="fld-kelulusan-cari" class="form-label">Cari Siswa</label>
                    <input id="fld-kelulusan-cari" type="text" name="q" value="{{ $cari }}" class="form-control" placeholder="Nama / NIS / NISN">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                    @if($kelasFilter !== '' && $kelasFilter !== null)
                        <a href="{{ route('admin.rapor.kelulusan.skl-kelas', ['tahun_ajaran' => $tahunAjaran, 'kelas' => $kelasFilter]) }}" class="btn btn-sm btn-ghost" target="_blank">
                            <i class="fas fa-print"></i> Cetak SKL Kelas
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Total siswa</div><div class="value">{{ $rekap['total'] }}</div></div>
        <div class="stat ok"><div class="label">Lulus</div><div class="value">{{ $rekap['lulus'] }}</div></div>
        <div class="stat gold"><div class="label">Belum ditetapkan</div><div class="value">{{ $rekap['belum'] }}</div></div>
        <div class="stat"><div class="label">Tidak lulus</div><div class="value">{{ $rekap['tidak_lulus'] }}</div></div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Status Kelulusan {{ $tahunAjaran }}</h3>
            <span class="tag tag-mut">{{ $siswa->count() }} siswa</span>
        </div>
        <div class="card-body tight">
            <form action="{{ route('admin.rapor.kelulusan.simpan') }}" method="POST">
                @csrf
                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:44px">No</th>
                                <th>Siswa</th>
                                <th>Kelas</th>
                                <th style="width:90px;text-align:center">Lulus</th>
                                <th style="width:170px">Nomor SKL</th>
                                <th style="width:150px">Tanggal SKL</th>
                                <th>Catatan</th>
                                <th style="width:110px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($siswa as $i => $s)
                                @php $rec = $kelulusan->get($s->id); @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        <b>{{ $s->nama_peserta_didik }}</b>
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $s->nisn ?: $s->nis }}</div>
                                    </td>
                                    <td>{{ $s->kelas ?: '-' }}</td>
                                    <td style="text-align:center">
                                        <input type="hidden" name="lulus[{{ $s->id }}]" value="0">
                                        <input type="checkbox" name="lulus[{{ $s->id }}]" value="1" @checked($rec?->lulus) aria-label="Lulus {{ $s->nama_peserta_didik }}">
                                    </td>
                                    <td>
                                        <input type="text" name="nomor_skl[{{ $s->id }}]" value="{{ $rec->nomor_skl ?? '' }}" maxlength="100" class="form-control" placeholder="Nomor SKL">
                                    </td>
                                    <td>
                                        <input type="date" name="tanggal_skl[{{ $s->id }}]" value="{{ $rec?->tanggal_skl?->format('Y-m-d') }}" class="form-control">
                                    </td>
                                    <td>
                                        <input type="text" name="catatan[{{ $s->id }}]" value="{{ $rec->catatan ?? '' }}" maxlength="500" class="form-control" placeholder="Catatan (opsional)">
                                    </td>
                                    <td>
                                        <a href="{{ route('admin.rapor.kelulusan.skl', ['siswa' => $s, 'tahun_ajaran' => $tahunAjaran]) }}" class="btn btn-sm btn-ghost" target="_blank">Cetak SKL</a>
                                    </td>
                                </tr>
                            @empty
                                <tr class="table-empty"><td colspan="8">Belum ada siswa aktif sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($siswa->isNotEmpty())
                    <div style="padding:16px;border-top:1px solid var(--line);display:flex;justify-content:flex-end">
                        <button type="submit" class="btn">Simpan Status Kelulusan</button>
                    </div>
                @endif
            </form>
        </div>
    </div>
@endsection
