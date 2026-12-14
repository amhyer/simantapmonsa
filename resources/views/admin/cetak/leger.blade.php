@extends('layouts.admin-with-tabs')

@section('title', 'Leger Rapor - SIMANTAP')

@section('page_title', 'Leger Rapor')
@section('page_subtitle', 'Rekap nilai akhir semua mapel per kelas')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Filter</h3>
            @if($kelas)
                <div style="display:flex;gap:8px;align-items:center">
                    <button type="button" class="btn btn-sm btn-ghost" onclick="unduhLegerCsv()" style="background:rgba(255,255,255,0.18);color:#fff;border-color:rgba(255,255,255,0.3)">Download Leger (CSV)</button>
                    <button class="btn btn-sm" onclick="window.print()">Cetak</button>
                </div>
            @endif
        </div>
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="fld-cetak-leger-kelas" class="form-label">Kelas</label>
                    <select id="fld-cetak-leger-kelas" name="kelas" class="form-control" onchange="this.form.submit()">
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-cetak-leger-semester" class="form-label">Semester</label>
                    <select id="fld-cetak-leger-semester" name="semester" class="form-control" onchange="this.form.submit()">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div>
                    <label for="fld-cetak-leger-tahun-ajaran" class="form-label">Tahun Ajaran</label>
                    <select id="fld-cetak-leger-tahun-ajaran" name="tahun_ajaran" class="form-control" style="min-width:135px" onchange="this.form.submit()">
                        @foreach($tahunAjaranList as $ta)
                            <option value="{{ $ta }}" @selected($ta === $tahunAjaran)>{{ $ta }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    @if($kelas)
        <div class="card">
            <div class="card-header">
                <h3>Leger {{ str_starts_with($kelas, 'Kelas ') ? $kelas : 'Kelas ' . $kelas }} — {{ $semester }} {{ $tahunAjaran }}</h3>
                <span class="tag tag-mut">{{ $siswa->count() }} siswa &times; {{ $mapel->count() }} mapel</span>
            </div>
            <div class="card-body tight">
                @if($siswa->isEmpty() || $mapel->isEmpty())
                    <p style="color:#667085;padding:12px 4px">Belum ada data nilai rapor untuk filter ini.</p>
                @else
                    <div class="table-wrapper">
                        <table id="tabelLegerRapor">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama</th>
                                    @foreach($mapel as $m)
                                        <th style="text-align:center">{{ $m }}</th>
                                    @endforeach
                                    <th style="text-align:center">Rata-rata</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($siswa as $i => $row)
                                    @php
                                        $baris = array_filter(array_map(fn($m) => $matriks[$row->id][$m] ?? null, $mapel->all()));
                                        $rata = count($baris) ? round(array_sum($baris) / count($baris), 2) : null;
                                    @endphp
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>{{ $row->nama_peserta_didik }}</td>
                                        @foreach($mapel as $m)
                                            <td style="text-align:center">{{ isset($matriks[$row->id][$m]) ? formatAngka((float) $matriks[$row->id][$m], 2, ',', '.') : '-' }}</td>
                                        @endforeach
                                        <td style="text-align:center"><strong>{{ $rata !== null ? formatAngka($rata, 2, ',', '.') : '-' }}</strong></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="card">
            <div class="card-body">
                <p style="color:#667085;padding:12px 4px">Belum ada kelas/rombel untuk periode ini. Tambahkan rombel reguler atau pilih Tahun Ajaran dan Semester lain.</p>
            </div>
        </div>
    @endif
    <script>
        function unduhLegerCsv() {
            const table = document.getElementById('tabelLegerRapor');
            if (!table) return;
            const rows = Array.from(table.querySelectorAll('tr')).map(tr =>
                Array.from(tr.querySelectorAll('th,td')).map(td => '"' + (td.innerText || '').replace(/"/g, '""').trim() + '"').join(',')
            );
            const blob = new Blob(['\uFEFF' + rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'leger-rapor.csv';
            a.click();
        }
    </script>
@endsection

