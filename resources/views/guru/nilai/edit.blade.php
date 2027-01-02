@extends('layouts.app')

@section('title', 'Edit Nilai - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Edit Nilai')
@section('page_subtitle', 'Ubah data penilaian')

@section('content')
<div class="card" style="max-width:700px">
    <div class="card-header">
        <h3><i class="fas fa-pen" style="margin-right:8px;color:var(--navy)"></i>Edit Nilai</h3>
        <a href="{{ route('guru.nilai.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('guru.nilai.update', $nilai->id) }}">
            @csrf @method('PUT')
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-edit-siswa-id">Siswa *</label>
                <select id="fld-nilai-edit-siswa-id" name="siswa_id" required class="form-control w-100">
                    @foreach($siswa as $s)
                        <option value="{{ $s->id }}" {{ $nilai->siswa_id == $s->id ? 'selected' : '' }}>{{ $s->nama_peserta_didik }} ({{ $s->kelas }})</option>
                    @endforeach
                </select>
            </div>
            <div class="guru-form-grid-2" style="margin-bottom:14px">
                <div>
                    <label class="form-label" for="fld-nilai-edit-jenis">Jenis *</label>
                    <select id="fld-nilai-edit-jenis" name="jenis" required class="form-control w-100">
                        @foreach(['Tugas','Ulangan Harian','Praktik','PTS','PAS'] as $j)
                            <option value="{{ $j }}" {{ $nilai->jenis == $j ? 'selected' : '' }}>{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-nilai-edit-tanggal">Tanggal *</label>
                    <input id="fld-nilai-edit-tanggal" type="date" name="tanggal" value="{{ $nilai->tanggal }}" required class="form-control w-100">
                </div>
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-edit-judul-penilaian">Judul Penilaian *</label>
                <input id="fld-nilai-edit-judul-penilaian" type="text" name="judul_penilaian" value="{{ $nilai->judul_penilaian }}" required class="form-control w-100">
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-edit-mata-pelajaran">Mata Pelajaran *</label>
                <input id="fld-nilai-edit-mata-pelajaran" type="text" name="mata_pelajaran" value="{{ $nilai->mata_pelajaran }}" required class="form-control w-100">
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-edit-nilai">Nilai (0-100) *</label>
                <input id="fld-nilai-edit-nilai" type="number" name="nilai" value="{{ $nilai->nilai }}" min="0" max="100" required class="form-control w-100">
            </div>
            <div style="display:flex;gap:8px">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Update Nilai</button>
                <a href="{{ route('guru.nilai.index') }}" class="btn btn-ghost btn-sm">Batal</a>
            </div>
        </form>
    </div>
</div>
@endsection
