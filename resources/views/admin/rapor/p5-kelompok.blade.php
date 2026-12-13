@extends('layouts.admin-with-tabs')

@section('title', 'Kelompok Projek P5 - SIMANTAP')

@section('page_title', 'Referensi P5 — Kelompok Projek')
@section('page_subtitle', 'Kelompok projek per tingkat/fase beserta koordinator projek')

@section('header_actions')
    <a href="{{ route('admin.rapor.p5.projek') }}" class="btn btn-sm btn-ghost"><i class="fas fa-arrow-left"></i> Data Projek</a>
@endsection

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-header"><h3>Tambah Kelompok Projek</h3></div>
        <div class="card-body">
            <form action="{{ route('admin.rapor.p5.kelompok.store') }}" method="POST" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end">
                @csrf
                <div>
                    <label for="fld-p5-kelompok-nama" class="form-label">Nama Kelompok</label>
                    <input id="fld-p5-kelompok-nama" type="text" name="nama" value="{{ old('nama') }}" class="form-control" maxlength="150" required>
                </div>
                <div>
                    <label for="fld-p5-kelompok-tingkat" class="form-label">Tingkat</label>
                    <input id="fld-p5-kelompok-tingkat" type="text" name="tingkat" value="{{ old('tingkat') }}" class="form-control" maxlength="10" placeholder="cth: 4">
                </div>
                <div>
                    <label for="fld-p5-kelompok-fase" class="form-label">Fase</label>
                    <select id="fld-p5-kelompok-fase" name="fase" class="form-control">
                        <option value="">— Pilih fase —</option>
                        @foreach($faseLabels as $kode => $label)
                            <option value="{{ $kode }}" @selected(old('fase') === $kode)>{{ $kode }} — {{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fld-p5-kelompok-koordinator" class="form-label">Koordinator</label>
                    <select id="fld-p5-kelompok-koordinator" name="koordinator_id" class="form-control">
                        <option value="">— Pilih koordinator —</option>
                        @foreach($guruList as $guru)
                            <option value="{{ $guru->id }}" @selected((string) old('koordinator_id') === (string) $guru->id)>{{ $guru->nama_lengkap }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tambah Kelompok</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Daftar Kelompok Projek</h3></div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width:44px">No</th>
                            <th>Nama Kelompok</th>
                            <th>Tingkat / Fase</th>
                            <th>Koordinator</th>
                            <th style="text-align:center">Anggota</th>
                            <th style="width:180px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($kelompok as $i => $k)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><b>{{ $k->nama }}</b></td>
                                <td>{{ $k->tingkat ?: '-' }} / {{ $k->fase ?: '-' }}</td>
                                <td>{{ $k->koordinator?->nama_lengkap ?? '-' }}</td>
                                <td style="text-align:center"><span class="tag tag-primary">{{ $k->anggota_count }}</span></td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.rapor.p5.kelompok.show', $k) }}" class="btn btn-sm btn-ghost">Atur Anggota</a>
                                    <form action="{{ route('admin.rapor.p5.kelompok.destroy', $k) }}" method="POST" style="display:inline" onsubmit="return confirm('Hapus kelompok {{ $k->nama }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr class="table-empty"><td colspan="6">Belum ada kelompok projek P5.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
