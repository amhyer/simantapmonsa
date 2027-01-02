@extends('layouts.app')

@section('title', 'Input Nilai Baru - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Input Nilai Baru')
@section('page_subtitle', 'Tambahkan penilaian baru')

@section('content')
<div class="card" style="max-width:700px">
    <div class="card-header">
        <h3><i class="fas fa-pen-to-square" style="margin-right:8px;color:var(--navy)"></i>Form Input Nilai</h3>
        <a href="{{ route('guru.nilai.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('guru.nilai.store') }}">
            @csrf
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-create-siswa-id">Siswa *</label>
                <select id="fld-nilai-create-siswa-id" name="siswa_id" required class="form-control w-100">
                    <option value="">Pilih Siswa</option>
                    @foreach($siswa as $s)
                        <option value="{{ $s->id }}">{{ $s->nama_peserta_didik }} ({{ $s->kelas }})</option>
                    @endforeach
                </select>
                @error('siswa_id') <span class="field-error">{{ $message }}</span> @enderror
            </div>
            <div class="guru-form-grid-2" style="margin-bottom:14px">
                <div>
                    <label class="form-label" for="fld-nilai-create-jenis">Jenis *</label>
                    <select id="fld-nilai-create-jenis" name="jenis" required class="form-control w-100">
                        @foreach(['Tugas','Ulangan Harian','Praktik','PTS','PAS'] as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-nilai-create-tanggal">Tanggal *</label>
                    <input id="fld-nilai-create-tanggal" type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="form-control w-100">
                </div>
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-create-judul-penilaian">Judul Penilaian *</label>
                <input id="fld-nilai-create-judul-penilaian" type="text" name="judul_penilaian" required placeholder="Contoh: Ulangan Harian Bab 1" class="form-control w-100">
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-create-mata-pelajaran">Mata Pelajaran *</label>
                <input id="fld-nilai-create-mata-pelajaran" type="text" name="mata_pelajaran" required placeholder="Contoh: Matematika" class="form-control w-100">
            </div>
            <div style="margin-bottom:14px">
                <label class="form-label" for="fld-nilai-create-nilai">Nilai (0-100) *</label>
                <input id="fld-nilai-create-nilai" type="number" name="nilai" min="0" max="100" required class="form-control w-100">
            </div>
            <div style="display:flex;gap:8px">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Simpan Nilai</button>
                <a href="{{ route('guru.nilai.index') }}" class="btn btn-ghost btn-sm">Batal</a>
            </div>
        </form>
    </div>
</div>
@endsection
