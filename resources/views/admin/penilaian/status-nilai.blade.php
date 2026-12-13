@extends('layouts.admin-with-tabs')

@section('title', 'Status Kirim Nilai - SIMANTAP')

@section('page_title', 'Status Kirim Nilai')
@section('page_subtitle', 'Pantau nilai yang sudah dikirim guru mapel ke wali kelas per kelas dan mata pelajaran')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="fld-status-nilai-kelas" class="form-label">Kelas</label>
                    <select id="fld-status-nilai-kelas" name="kelas" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" @selected($k === $kelasFilter)>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-status-nilai-guru" class="form-label">Guru</label>
                    <select id="fld-status-nilai-guru" name="guru_id" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua guru</option>
                        @foreach($guruList as $g)
                            <option value="{{ $g->id }}" @selected((int) $guruFilter === (int) $g->id)>{{ $g->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-status-nilai-status" class="form-label">Status</label>
                    <select id="fld-status-nilai-status" name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua status</option>
                        <option value="terkirim" @selected($statusFilter === 'terkirim')>Sudah terkirim</option>
                        <option value="belum" @selected($statusFilter === 'belum')>Belum terkirim</option>
                    </select>
                </div>
                <div>
                    <label for="fld-status-nilai-semester" class="form-label">Semester</label>
                    <select id="fld-status-nilai-semester" name="semester" class="form-control" onchange="this.form.submit()">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div>
                    <label for="fld-status-nilai-tahun" class="form-label">Tahun Ajaran</label>
                    <input id="fld-status-nilai-tahun" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control" style="width:120px">
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
            </form>
        </div>
    </div>

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Total Mapel/Kelas</div>
            <div style="font-size:24px;font-weight:800;color:var(--navy)">{{ $rekap['total'] }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Sudah Terkirim</div>
            <div style="font-size:24px;font-weight:800;color:var(--ok)">{{ $rekap['terkirim'] }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Belum Terkirim</div>
            <div style="font-size:24px;font-weight:800;color:{{ $rekap['belum'] > 0 ? 'var(--bad)' : 'var(--ok)' }}">{{ $rekap['belum'] }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Nilai Lengkap</div>
            <div style="font-size:24px;font-weight:800;color:var(--navy)">{{ $rekap['lengkap'] }}</div>
        </div></div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Status per Guru & Mata Pelajaran</h3>
            <span class="tag tag-mut">{{ $semester }} {{ $tahunAjaran }}</span>
        </div>
        <div class="card-body tight">
            @if($rows->count())
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="min-width:180px">Guru Mapel</th>
                                <th style="min-width:150px">Mata Pelajaran</th>
                                <th style="width:80px">Kelas</th>
                                <th style="width:150px">Kelengkapan Nilai</th>
                                <th style="width:130px">Status</th>
                                <th style="width:150px">Dikirim Pada</th>
                                <th style="width:110px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $r)
                                <tr>
                                    <td><strong>{{ $r['guru']->nama_lengkap ?? 'Guru #'.$r['guru_id'] }}</strong></td>
                                    <td>{{ $r['mata_pelajaran'] }}</td>
                                    <td>{{ $r['kelas'] }}</td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:8px">
                                            <div style="flex:1;height:7px;background:#E4E7EC;border-radius:99px;overflow:hidden">
                                                <div style="height:100%;width:{{ min(100, $r['persen']) }}%;background:{{ $r['persen'] >= 100 ? 'var(--ok)' : 'var(--warn)' }}"></div>
                                            </div>
                                            <span style="font-size:11px;color:var(--muted);white-space:nowrap">{{ $r['terisi'] }}/{{ $r['total'] }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        @if($r['terkirim'])
                                            <span class="tag tag-ok">Sudah terkirim</span>
                                        @else
                                            <span class="tag tag-mut">Belum terkirim</span>
                                        @endif
                                    </td>
                                    <td style="font-size:11.5px">{{ $r['terkirim_at']?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        @if($r['status'])
                                            <form method="POST" action="{{ route('admin.penilaian.status-nilai.batal', $r['status']) }}" onsubmit="return confirm('Buka kembali status kiriman nilai ini?')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm">Buka Kembali</button>
                                            </form>
                                        @else
                                            <span style="font-size:11.5px;color:var(--muted)">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon">📤</div>
                    <h4>Belum ada nilai pada filter ini</h4>
                    <p>Status muncul setelah guru mapel menyimpan nilai e-Rapor.</p>
                </div>
            @endif
        </div>
    </div>
@endsection
