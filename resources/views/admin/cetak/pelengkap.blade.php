@extends('layouts.admin-with-tabs')

@section('title', 'Pelengkap Rapor - SIMANTAP')

@section('page_title', 'Pelengkap Rapor')
@section('page_subtitle', 'Ketidakhadiran, catatan, dan data fisik per siswa')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Filter</h3>
            @if($kelas)
                <button class="btn btn-sm" onclick="window.print()">Cetak</button>
            @endif
        </div>
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <input type="hidden" name="semester" value="{{ $semester }}">
                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                <div>
                    <label for="fld-cetak-pelengkap-kelas" class="form-label">Kelas</label>
                    <select id="fld-cetak-pelengkap-kelas" name="kelas" class="form-control">
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-cetak-pelengkap-kertas" class="form-label">Ukuran Kertas</label>
                    <select id="fld-cetak-pelengkap-kertas" name="kertas" class="form-control">
                        <option value="A4" @selected(request('kertas', 'A4') === 'A4')>A4</option>
                        <option value="F4" @selected(request('kertas') === 'F4')>F4 (Folio)</option>
                    </select>
                </div>
                <div>
                    <label for="fld-cetak-pelengkap-ttd" class="form-label">Isi Tanda Tangan</label>
                    <select id="fld-cetak-pelengkap-ttd" name="tampil_ttd" class="form-control">
                        <option value="1" @selected(request('tampil_ttd', '1') === '1')>Isi Tanda Tangan</option>
                        <option value="0" @selected(request('tampil_ttd') === '0')>Tanpa Tanda Tangan</option>
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
            <small style="color:#667085">Rekap kehadiran dihitung dari seluruh periode tercatat. Siswa diambil dari periode {{ $semester }} {{ $tahunAjaran }}.</small>
        </div>
    </div>

    @if($kelas)
        <div class="card">
            <div class="card-header">
                <h3>Pelengkap {{ str_starts_with($kelas, 'Kelas ') ? $kelas : 'Kelas ' . $kelas }}</h3>
                <span class="tag tag-mut">{{ $semester }} {{ $tahunAjaran }} • {{ $siswa->count() }} siswa</span>
            </div>
            <div class="card-body tight">
                @if($siswa->isEmpty())
                    <p style="color:#667085;padding:12px 4px">Belum ada data siswa di kelas ini.</p>
                @else
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th style="text-align:center;width:50px">No</th>
                                    <th>Nama</th>
                                    <th style="text-align:center">Sakit</th>
                                    <th style="text-align:center">Izin</th>
                                    <th style="text-align:center">Alpa</th>
                                    <th>Tinggi / Berat</th>
                                    <th>Catatan Terakhir</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($siswa as $idx => $row)
                                    <tr>
                                        <td style="text-align:center">{{ $idx + 1 }}</td>
                                        <td>{{ $row->nama_peserta_didik }}</td>
                                        <td style="text-align:center">{{ $row->rekap_hadir['S'] }} hari</td>
                                        <td style="text-align:center">{{ $row->rekap_hadir['I'] }} hari</td>
                                        <td style="text-align:center">{{ $row->rekap_hadir['A'] }} hari</td>
                                        <td>{{ $row->tinggi_badan ? $row->tinggi_badan . ' cm' : '-' }} / {{ $row->berat_badan ? $row->berat_badan . ' kg' : '-' }}</td>
                                        <td>{{ $row->catatan_terakhir->catatan ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @endif
@endsection

