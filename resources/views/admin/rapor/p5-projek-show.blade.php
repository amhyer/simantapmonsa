@extends('layouts.admin-with-tabs')

@section('title', 'Detail Projek P5 - SIMANTAP')

@section('page_title', 'Projek P5 — ' . $projek->nama)
@section('page_subtitle', 'Capaian profil projek dan penilaian per sub-elemen')

@section('header_actions')
    <a href="{{ route('admin.rapor.p5.projek') }}" class="btn btn-sm btn-ghost"><i class="fas fa-arrow-left"></i> Daftar Projek</a>
@endsection

@section('content')
    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Kelas</div><div class="value">{{ $projek->kelas ?: '-' }}</div></div>
        <div class="stat ok"><div class="label">Siswa</div><div class="value">{{ $siswa->count() }}</div></div>
        <div class="stat gold"><div class="label">Capaian Profil</div><div class="value">{{ $projek->targetCapaian->count() }}</div></div>
        <div class="stat"><div class="label">Periode</div><div class="value" style="font-size:15px">{{ $semester }} {{ $tahunAjaran }}</div></div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Informasi Projek</h3>
            <span class="tag tag-muted">{{ $projek->tema ?: '-' }}</span>
        </div>
        <div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;font-size:13px">
                <div><span style="color:var(--muted)">Nomor</span><div><b>{{ $projek->nomor ?? '-' }}</b></div></div>
                <div><span style="color:var(--muted)">Fase</span><div><b>{{ $projek->fase ?: '-' }}</b></div></div>
                <div><span style="color:var(--muted)">Koordinator</span><div><b>{{ $projek->koordinator?->nama_lengkap ?? '-' }}</b></div></div>
                <div><span style="color:var(--muted)">Tanggal</span><div><b>{{ $projek->tanggal_mulai?->format('d/m/Y') ?? '-' }} — {{ $projek->tanggal_selesai?->format('d/m/Y') ?? '-' }}</b></div></div>
            </div>
            @if($projek->deskripsi)
                <p style="margin-top:12px;color:var(--text)">{{ $projek->deskripsi }}</p>
            @endif
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Capaian Profil Projek</h3>
            <span class="tag tag-mut">Centang target capaian yang dikembangkan</span>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.projek.nilai', $projek) }}" method="POST">
                @csrf
                <input type="hidden" name="semester" value="{{ $semester }}">
                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                <div style="max-height:260px;overflow:auto;border:1px solid var(--line);border-radius:8px;padding:10px 12px;background:var(--surface-subtle)">
                    @forelse($semuaTarget as $target)
                        <label style="display:flex;gap:8px;align-items:flex-start;font-size:12.5px;padding:4px 0">
                            <input type="checkbox" name="target_capaian_ids[]" value="{{ $target->id }}" @checked($projek->targetCapaian->contains('id', $target->id))>
                            <span>
                                <b>{{ $target->dimensi }}</b>
                                <span style="color:var(--muted)">· Fase {{ $target->fase }} · {{ $target->elemen ?: '-' }}{{ $target->sub_elemen ? ' / '.$target->sub_elemen : '' }}</span>
                            </span>
                        </label>
                    @empty
                        <span style="color:var(--muted);font-size:12.5px">Belum ada target capaian. <a href="{{ route('admin.rapor.p5.target') }}">Tambahkan dulu</a>.</span>
                    @endforelse
                </div>
                <div style="margin-top:12px;display:flex;justify-content:flex-end">
                    <button type="submit" class="btn btn-sm">Simpan Capaian Profil</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Import Nilai P5</h3>
            <a href="{{ route('admin.rapor.p5.projek.template', ['projek' => $projek, 'semester' => $semester, 'tahun_ajaran' => $tahunAjaran]) }}" class="btn btn-sm btn-ghost">
                <i class="fas fa-download"></i> Unduh Template CSV
            </a>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.projek.import', $projek) }}" method="POST" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                @csrf
                <input type="hidden" name="semester" value="{{ $semester }}">
                <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">
                <div style="flex:1;min-width:240px">
                    <label for="fld-p5-import-file" class="form-label">File CSV</label>
                    <input id="fld-p5-import-file" type="file" name="file" accept=".csv,text/csv" class="form-control" required>
                    <small style="color:var(--muted)">Header: nisn,dimensi,elemen,sub_elemen,predikat,deskripsi. Predikat: BB, MB, BSH, atau SB.</small>
                </div>
                <button type="submit" class="btn btn-sm">Import Nilai</button>
            </form>
        </div>
    </div>

    @if($projek->targetCapaian->isEmpty())
        <div class="card">
            <div class="card-body" style="text-align:center;color:var(--muted);padding:28px">
                Pilih dan simpan capaian profil projek terlebih dahulu sebelum mengisi nilai per sub-elemen.
            </div>
        </div>
    @else
        <form action="{{ route('admin.rapor.p5.projek.nilai', $projek) }}" method="POST">
            @csrf
            <input type="hidden" name="semester" value="{{ $semester }}">
            <input type="hidden" name="tahun_ajaran" value="{{ $tahunAjaran }}">

            @foreach($projek->targetCapaian as $target)
                <div class="card" style="margin-bottom:16px">
                    <div class="card-header">
                        <div>
                            <h3 style="margin:0">{{ $target->dimensi }}</h3>
                            <small style="color:var(--muted)">
                                Fase {{ $target->fase }} · {{ $target->elemen ?: '-' }}{{ $target->sub_elemen ? ' / '.$target->sub_elemen : '' }}
                            </small>
                        </div>
                        <span class="tag tag-primary">{{ $siswa->count() }} siswa</span>
                    </div>
                    <div class="card-body tight">
                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:44px">No</th>
                                        <th style="min-width:180px">Siswa</th>
                                        <th style="width:170px">Predikat</th>
                                        <th>Deskripsi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($siswa as $i => $s)
                                        @php $rec = $nilai->get($target->id)?->get($s->id); @endphp
                                        <tr>
                                            <td>{{ $i + 1 }}</td>
                                            <td>
                                                <b>{{ $s->nama_peserta_didik }}</b>
                                                <div style="font-size:11.5px;color:var(--muted)">{{ $s->nisn ?: $s->nis }}</div>
                                            </td>
                                            <td>
                                                <select name="nilai[{{ $target->id }}][{{ $s->id }}][predikat]" class="form-control" aria-label="Predikat {{ $s->nama_peserta_didik }}">
                                                    <option value="">— Belum dinilai —</option>
                                                    @foreach(['BB' => 'BB (Belum Berkembang)', 'MB' => 'MB (Mulai Berkembang)', 'BSH' => 'BSH (Sesuai Harapan)', 'SB' => 'SB (Sangat Berkembang)'] as $kode => $label)
                                                        <option value="{{ $kode }}" @selected(($rec->predikat ?? '') === $kode)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <input type="text" name="nilai[{{ $target->id }}][{{ $s->id }}][deskripsi]" value="{{ $rec->deskripsi ?? '' }}" maxlength="500" class="form-control" placeholder="Deskripsi capaian sub-elemen...">
                                            </td>
                                        </tr>
                                    @empty
                                        <tr class="table-empty"><td colspan="4">Belum ada siswa aktif di kelas ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach

            @if($siswa->isNotEmpty())
                <div style="display:flex;justify-content:flex-end;margin-bottom:24px">
                    <button type="submit" class="btn">Simpan Nilai P5</button>
                </div>
            @endif
        </form>
    @endif
@endsection
