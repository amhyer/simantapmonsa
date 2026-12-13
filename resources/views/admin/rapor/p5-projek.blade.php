@extends('layouts.admin-with-tabs')

@section('title', 'Data Projek P5 - SIMANTAP')

@section('page_title', 'Referensi P5 — Data Projek')
@section('page_subtitle', 'Nomor, nama, deskripsi projek, dan capaian profil yang dikembangkan')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header"><h3>Tambah Projek P5</h3></div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.projek.store') }}" method="POST">
                @csrf
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end">
                    <div>
                        <label for="fld-p5-projek-nomor" class="form-label">Nomor</label>
                        <input id="fld-p5-projek-nomor" type="number" name="nomor" min="1" max="99" value="{{ old('nomor') }}" class="form-control">
                    </div>
                    <div style="grid-column:span 2">
                        <label for="fld-p5-projek-nama" class="form-label">Nama Projek</label>
                        <input id="fld-p5-projek-nama" type="text" name="nama" value="{{ old('nama') }}" class="form-control" maxlength="255" required>
                    </div>
                    <div>
                        <label for="fld-p5-projek-tema" class="form-label">Tema</label>
                        <input id="fld-p5-projek-tema" type="text" name="tema" value="{{ old('tema') }}" class="form-control" maxlength="100" required placeholder="cth: Gaya Hidup Berkelanjutan">
                    </div>
                    <div>
                        <label for="fld-p5-projek-fase" class="form-label">Fase</label>
                        <input id="fld-p5-projek-fase" type="text" name="fase" value="{{ old('fase') }}" class="form-control" maxlength="4" placeholder="cth: B">
                    </div>
                    <div>
                        <label for="fld-p5-projek-kelas" class="form-label">Kelas</label>
                        <input id="fld-p5-projek-kelas" type="text" name="kelas" value="{{ old('kelas') }}" class="form-control" maxlength="50" required placeholder="cth: 4.A">
                    </div>
                    <div>
                        <label for="fld-p5-projek-tanggal-mulai" class="form-label">Tanggal Mulai</label>
                        <input id="fld-p5-projek-tanggal-mulai" type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai') }}" class="form-control" required>
                    </div>
                    <div>
                        <label for="fld-p5-projek-tanggal-selesai" class="form-label">Tanggal Selesai</label>
                        <input id="fld-p5-projek-tanggal-selesai" type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai') }}" class="form-control" required>
                    </div>
                    <div>
                        <label for="fld-p5-projek-koordinator" class="form-label">Koordinator</label>
                        <select id="fld-p5-projek-koordinator" name="koordinator_id" class="form-control">
                            <option value="">— Pilih koordinator —</option>
                            @foreach($guruList as $guru)
                                <option value="{{ $guru->id }}" @selected((string) old('koordinator_id') === (string) $guru->id)>{{ $guru->nama_lengkap }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="grid-column:1/-1">
                        <label for="fld-p5-projek-deskripsi" class="form-label">Deskripsi</label>
                        <textarea id="fld-p5-projek-deskripsi" name="deskripsi" rows="2" class="form-control" maxlength="2000">{{ old('deskripsi') }}</textarea>
                    </div>
                </div>

                <div style="margin-top:14px">
                    <div class="form-label">Capaian Profil (Target Capaian) yang Dikembangkan</div>
                    <div style="max-height:210px;overflow:auto;border:1px solid var(--line);border-radius:8px;padding:10px 12px;background:var(--surface-subtle)">
                        @forelse($targetList as $target)
                            <label style="display:flex;gap:8px;align-items:flex-start;font-size:12.5px;padding:4px 0">
                                <input type="checkbox" name="target_capaian_ids[]" value="{{ $target->id }}" @checked(in_array($target->id, old('target_capaian_ids', [])))>
                                <span>
                                    <b>{{ $target->dimensi }}</b>
                                    <span style="color:var(--muted)">· Fase {{ $target->fase }} · {{ $target->elemen ?: '-' }}{{ $target->sub_elemen ? ' / '.$target->sub_elemen : '' }}</span>
                                </span>
                            </label>
                        @empty
                            <span style="color:var(--muted);font-size:12.5px">Belum ada target capaian. <a href="{{ route('admin.rapor.p5.target') }}">Tambahkan dulu</a>.</span>
                        @endforelse
                    </div>
                </div>

                <div style="margin-top:14px;display:flex;justify-content:flex-end">
                    <button type="submit" class="btn btn-sm">Simpan Projek</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Daftar Projek P5</h3>
            <a href="{{ route('admin.rapor.p5.kelompok') }}" class="btn btn-sm btn-ghost">Kelola Kelompok Projek</a>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:60px">No</th>
                            <th>Nama Projek</th>
                            <th>Tema</th>
                            <th>Fase / Kelas</th>
                            <th>Periode</th>
                            <th>Koordinator</th>
                            <th style="text-align:center">Capaian</th>
                            <th style="width:150px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($projek as $p)
                            <tr>
                                <td>{{ $p->nomor ?? '-' }}</td>
                                <td>
                                    <b>{{ $p->nama }}</b>
                                    @if($p->deskripsi)
                                        <div style="font-size:11.5px;color:var(--muted)">{{ \Illuminate\Support\Str::limit($p->deskripsi, 90) }}</div>
                                    @endif
                                </td>
                                <td>{{ $p->tema ?: '-' }}</td>
                                <td>{{ $p->fase ?: '-' }} / {{ $p->kelas ?: '-' }}</td>
                                <td style="font-size:12px">
                                    {{ $p->tanggal_mulai?->format('d/m/Y') ?? '-' }}
                                    <div style="color:var(--muted)">s.d. {{ $p->tanggal_selesai?->format('d/m/Y') ?? '-' }}</div>
                                </td>
                                <td>{{ $p->koordinator?->nama_lengkap ?? '-' }}</td>
                                <td style="text-align:center"><span class="tag tag-primary">{{ $p->target_capaian_count }}</span></td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.rapor.p5.projek.show', $p) }}" class="btn btn-sm btn-ghost">Detail &amp; Nilai</a>
                                    <form action="{{ route('admin.rapor.p5.projek.destroy', $p) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus projek {{ $p->nama }} beserta nilainya?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="8">Belum ada projek P5.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
