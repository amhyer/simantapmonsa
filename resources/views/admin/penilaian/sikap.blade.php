@extends('layouts.admin-with-tabs')

@section('title', 'Statistik P3 - SIMANTAP')

@section('page_title', 'Statistik P3 (Profil Pelajar Pancasila)')
@section('page_subtitle', 'Sebaran predikat sikap spiritual & sosial per kelas dalam satu semester')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.penilaian.sikap') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="min-width:180px">
                    <label for="fld-statistik-p3-kelas" class="form-label">Kelas</label>
                    <select id="fld-statistik-p3-kelas" name="kelas" class="form-control">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($kelasFilter === $k)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="min-width:150px">
                    <label for="fld-statistik-p3-semester" class="form-label">Semester</label>
                    <select id="fld-statistik-p3-semester" name="semester" class="form-control">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div style="min-width:150px">
                    <label for="fld-statistik-p3-tahun-ajaran" class="form-label">Tahun Ajaran</label>
                    <input id="fld-statistik-p3-tahun-ajaran" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                    @if($kelasFilter !== '')
                        <a href="{{ route('admin.penilaian.sikap', ['semester' => $semester, 'tahun_ajaran' => $tahunAjaran]) }}" class="btn btn-sm btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Siswa dinilai</div><div class="value">{{ $rekap['dinilai'] }} / {{ $rekap['total'] }}</div></div>
        <div class="stat ok"><div class="label">Kelengkapan sikap</div><div class="value">{{ $rekap['persen'] }}%</div></div>
        <div class="stat gold"><div class="label">Predikat Sangat Baik</div><div class="value">{{ $rekap['sangat_baik'] }}</div></div>
        <div class="stat"><div class="label">Kelas terdata</div><div class="value">{{ $perKelas->count() }}</div></div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Sebaran Predikat Sikap</h3>
            <span class="tag tag-primary">{{ $semester }} {{ $tahunAjaran }}</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Predikat</th>
                            <th style="text-align:right">Spiritual</th>
                            <th style="text-align:right">Sosial</th>
                            <th style="text-align:right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($predikatList as $predikat)
                            @php $item = $sebaran[$predikat]; @endphp
                            <tr>
                                <td><b>{{ $predikat }}</b></td>
                                <td style="text-align:right">{{ $item['spiritual'] }}</td>
                                <td style="text-align:right">{{ $item['sosial'] }}</td>
                                <td style="text-align:right"><b>{{ $item['spiritual'] + $item['sosial'] }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Rekap per Kelas</h3>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Kelas</th>
                            <th style="text-align:right">Siswa</th>
                            <th style="text-align:right">Sudah Dinilai</th>
                            <th style="text-align:right">Kelengkapan</th>
                            <th style="text-align:right">Spiritual Baik+</th>
                            <th style="text-align:right">Sosial Baik+</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($perKelas as $row)
                            <tr>
                                <td><b>{{ $row['kelas'] }}</b></td>
                                <td style="text-align:right">{{ $row['total'] }}</td>
                                <td style="text-align:right">{{ $row['dinilai'] }}</td>
                                <td style="text-align:right">
                                    <span class="tag {{ $row['persen'] >= 100 ? 'tag-ok' : ($row['persen'] >= 50 ? 'tag-warn' : 'tag-bad') }}">{{ $row['persen'] }}%</span>
                                </td>
                                <td style="text-align:right">{{ $row['spiritual_baik'] }}</td>
                                <td style="text-align:right">{{ $row['sosial_baik'] }}</td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="6">Belum ada data sikap pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Rincian Sikap per Siswa</h3>
            <span class="tag tag-mut">{{ $rows->count() }} data</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Siswa</th>
                            <th>Kelas</th>
                            <th>Spiritual</th>
                            <th>Sosial</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $i => $row)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>
                                    <b>{{ $row->siswa?->nama_peserta_didik ?? '-' }}</b>
                                    <div style="font-size:11.5px;color:var(--muted)">{{ $row->siswa?->nisn ?: $row->siswa?->nis }}</div>
                                </td>
                                <td>{{ $row->siswa?->kelas ?? '-' }}</td>
                                <td>
                                    <b>{{ $row->spiritual_predikat ?? '-' }}</b>
                                    @if($row->spiritual_deskripsi)
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $row->spiritual_deskripsi }}</div>
                                    @endif
                                </td>
                                <td>
                                    <b>{{ $row->sosial_predikat ?? '-' }}</b>
                                    @if($row->sosial_deskripsi)
                                        <div style="font-size:11.5px;color:var(--muted)">{{ $row->sosial_deskripsi }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="5">Belum ada sikap yang diisi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
