@extends('layouts.app')

@section('title', 'Catatan Wali & Sikap Siswa - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Catatan Wali Kelas & Sikap Siswa')
@section('page_subtitle', 'Isi catatan wali kelas per semester serta sikap spiritual dan sosial (P3) kelas binaan')

@section('content')
    @if($terkunci)
        <div class="alert alert-warning" style="margin-bottom:16px">
            <i class="fas fa-lock"></i> Semester {{ $semester }} {{ $tahunAjaran }} sedang dikunci. Catatan hanya dapat dilihat.
        </div>
    @endif

    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="fld-walas-catatan-kelas" class="form-label">Kelas Binaan</label>
                    <select id="fld-walas-catatan-kelas" name="kelas" class="form-control" onchange="this.form.submit()">
                        @forelse($kelasList as $k)
                            <option value="{{ $k }}" @selected($k === $kelas)>{{ $k }}</option>
                        @empty
                            <option value="">Belum ada kelas</option>
                        @endforelse
                    </select>
                </div>
                <div>
                    <label for="fld-walas-catatan-semester" class="form-label">Semester</label>
                    <select id="fld-walas-catatan-semester" name="semester" class="form-control" onchange="this.form.submit()">
                        <option value="Ganjil" @selected($semester === 'Ganjil')>Ganjil</option>
                        <option value="Genap" @selected($semester === 'Genap')>Genap</option>
                    </select>
                </div>
                <div>
                    <label for="fld-walas-catatan-tahun" class="form-label">Tahun Ajaran</label>
                    <input id="fld-walas-catatan-tahun" type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" maxlength="9" class="form-control" style="width:120px">
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
            </form>
        </div>
    </div>

    <div class="grid grid-3" style="margin-bottom:16px">
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Siswa Kelas {{ $kelas ?: '-' }}</div>
            <div style="font-size:24px;font-weight:800;color:var(--navy)">{{ $siswa->count() }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Belum Ada Catatan</div>
            <div style="font-size:24px;font-weight:800;color:{{ $tanpaCatatan > 0 ? 'var(--bad)' : 'var(--ok)' }}">{{ $tanpaCatatan }}</div>
        </div></div>
        <div class="card"><div class="card-body" style="text-align:center">
            <div style="font-size:12px;color:var(--muted);font-weight:700">Periode</div>
            <div style="font-size:16px;font-weight:800;color:var(--navy);margin-top:6px">{{ $semester }} {{ $tahunAjaran }}</div>
        </div></div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Catatan & Sikap — Kelas {{ $kelas ?: '-' }}</h3>
            <span class="tag tag-mut">{{ $siswa->count() }} siswa</span>
        </div>
        <div class="card-body tight">
            <form method="POST" action="{{ route('guru.walas.catatan-sikap.simpan') }}">
                @csrf
                <input type="hidden" name="kelas" value="{{ $kelas }}">
                <input type="hidden" name="semester" value="{{ $semester }}">
                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th style="width:44px">No</th>
                                <th style="min-width:190px">Nama Peserta Didik</th>
                                <th style="min-width:260px">Catatan Wali Kelas</th>
                                <th style="min-width:190px">Sikap Spiritual</th>
                                <th style="min-width:190px">Sikap Sosial</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($siswa as $i => $s)
                                @php
                                    $cat = $catatan->get($s->id);
                                    $sik = $sikap->get($s->id);
                                @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        <strong>{{ $s->nama_peserta_didik }}</strong>
                                        <div style="font-size:11px;color:var(--muted)">NISN: {{ $s->nisn ?? $s->nis ?? '-' }}</div>
                                    </td>
                                    <td>
                                        <textarea name="catatan[{{ $s->id }}]" rows="3" maxlength="1000" class="form-control" @disabled($terkunci)
                                                  placeholder="Catatan perkembangan belajar dan karakter siswa...">{{ $cat->catatan ?? '' }}</textarea>
                                    </td>
                                    <td>
                                        <select name="sikap[{{ $s->id }}][spiritual_predikat]" class="form-control" @disabled($terkunci)>
                                            <option value="">-- Belum dinilai --</option>
                                            @foreach($predikatList as $p)
                                                <option value="{{ $p }}" @selected(($sik->spiritual_predikat ?? '') === $p)>{{ $p }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="sikap[{{ $s->id }}][spiritual_deskripsi]" value="{{ $sik->spiritual_deskripsi ?? '' }}"
                                               class="form-control" maxlength="500" placeholder="Deskripsi sikap spiritual" style="margin-top:6px" @disabled($terkunci)>
                                    </td>
                                    <td>
                                        <select name="sikap[{{ $s->id }}][sosial_predikat]" class="form-control" @disabled($terkunci)>
                                            <option value="">-- Belum dinilai --</option>
                                            @foreach($predikatList as $p)
                                                <option value="{{ $p }}" @selected(($sik->sosial_predikat ?? '') === $p)>{{ $p }}</option>
                                            @endforeach
                                        </select>
                                        <input type="text" name="sikap[{{ $s->id }}][sosial_deskripsi]" value="{{ $sik->sosial_deskripsi ?? '' }}"
                                               class="form-control" maxlength="500" placeholder="Deskripsi sikap sosial" style="margin-top:6px" @disabled($terkunci)>
                                    </td>
                                </tr>
                            @empty
                                <tr class="table-empty">
                                    <td colspan="5" style="padding:20px;text-align:center;color:var(--muted)">Belum ada data siswa di kelas binaan ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($siswa->isNotEmpty() && ! $terkunci)
                    <div style="padding:16px;border-top:1px solid #E4E7EC;display:flex;justify-content:flex-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Simpan Catatan & Sikap
                        </button>
                    </div>
                @endif
            </form>
        </div>
    </div>
@endsection
