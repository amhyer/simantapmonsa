@extends('layouts.app')

@section('title', 'Kirim Nilai ke Wali Kelas - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Kirim Nilai ke Wali Kelas')
@section('page_subtitle', 'Pastikan nilai satu kelas sudah lengkap, lalu kirim ke wali kelas untuk diolah menjadi rapor')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="fld-kirim-nilai-semester" class="form-label">Semester</label>
                    <select id="fld-kirim-nilai-semester" name="semester" class="form-control" onchange="this.form.submit()">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div>
                    <label for="fld-kirim-nilai-tahun" class="form-label">Tahun Ajaran</label>
                    <input id="fld-kirim-nilai-tahun" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control" style="width:120px">
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
            </form>
        </div>
    </div>

    <div class="grid grid-3" style="margin-bottom:16px">
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Mapel / Kelas</div>
            <div style="font-size:24px;font-weight:800;color:var(--navy)">{{ $rekap['total'] }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Sudah Dikirim</div>
            <div style="font-size:24px;font-weight:800;color:var(--ok)">{{ $rekap['terkirim'] }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Belum Dikirim</div>
            <div style="font-size:24px;font-weight:800;color:{{ $rekap['belum'] > 0 ? 'var(--warn)' : 'var(--ok)' }}">{{ $rekap['belum'] }}</div>
        </div></div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Nilai Saya</h3>
            <span class="tag tag-mut">{{ $semester }} {{ $tahunAjaran }}</span>
        </div>
        <div class="card-body tight">
            @if($rows->count())
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="min-width:150px">Mata Pelajaran</th>
                                <th style="width:80px">Kelas</th>
                                <th style="width:170px">Kelengkapan Nilai</th>
                                <th style="width:130px">Status</th>
                                <th style="width:150px">Dikirim Pada</th>
                                <th style="width:170px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $r)
                                <tr>
                                    <td><strong>{{ $r['mata_pelajaran'] }}</strong></td>
                                    <td>{{ $r['kelas'] }}</td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:8px">
                                            <div style="flex:1;height:7px;background:#E4E7EC;border-radius:99px;overflow:hidden">
                                                <div style="height:100%;width:{{ min(100, $r['persen']) }}%;background:{{ $r['lengkap'] ? 'var(--ok)' : 'var(--warn)' }}"></div>
                                            </div>
                                            <span style="font-size:11px;color:var(--muted);white-space:nowrap">{{ $r['terisi'] }}/{{ $r['total'] }}</span>
                                        </div>
                                        @unless($r['lengkap'])
                                            <div style="font-size:11px;color:var(--bad);margin-top:3px">Lengkapi nilai seluruh siswa terlebih dahulu.</div>
                                        @endunless
                                    </td>
                                    <td>
                                        @if($r['terkirim'])
                                            <span class="tag tag-ok">Sudah terkirim</span>
                                        @else
                                            <span class="tag tag-mut">Draft</span>
                                        @endif
                                    </td>
                                    <td style="font-size:11.5px">{{ $r['terkirim_at']?->format('d/m/Y H:i') ?? '-' }}</td>
                                    <td>
                                        @if($r['terkirim'])
                                            <form method="POST" action="{{ route('guru.status-nilai.batal') }}" onsubmit="return confirm('Batalkan kiriman nilai ini?')">
                                                @csrf
                                                <input type="hidden" name="kelas" value="{{ $r['kelas'] }}">
                                                <input type="hidden" name="mapel" value="{{ $r['mata_pelajaran'] }}">
                                                <input type="hidden" name="semester" value="{{ $semester }}">
                                                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                                                <button type="submit" class="btn btn-sm">Batalkan</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('guru.status-nilai.kirim') }}" onsubmit="return confirm('Kirim nilai {{ $r['mata_pelajaran'] }} kelas {{ $r['kelas'] }} ke wali kelas?')">
                                                @csrf
                                                <input type="hidden" name="kelas" value="{{ $r['kelas'] }}">
                                                <input type="hidden" name="mapel" value="{{ $r['mata_pelajaran'] }}">
                                                <input type="hidden" name="semester" value="{{ $semester }}">
                                                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                                                <button type="submit" class="btn btn-sm btn-primary" @disabled(! $r['lengkap'])>Kirim Nilai</button>
                                            </form>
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
                    <h4>Belum ada nilai tersimpan</h4>
                    <p>Simpan nilai e-Rapor terlebih dahulu melalui menu Input Nilai e-Rapor.</p>
                </div>
            @endif
        </div>
    </div>
@endsection
