@extends('layouts.app')

@section('title', 'Daftar Nilai - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Daftar Nilai')
@section('page_subtitle', 'Semua penilaian yang sudah diinput')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    <a href="{{ route('guru.input-nilai.index') }}" class="btn btn-sm btn-secondary">
        <i class="fas fa-keyboard"></i> Input Cepat (Per Kelas)
    </a>
    <a href="{{ route('guru.nilai.index') }}" class="btn btn-sm btn-primary">
        <i class="fas fa-list-ul"></i> Daftar &amp; Riwayat Nilai
    </a>
</div>

<div class="grid grid-3" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ $siswa->count() }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $nilai->count() }}</div><div class="stat-label">Total Penilaian</div></div>
    <div class="stat-card ok"><div class="stat-value">{{ $nilai->count() > 0 ? formatAngka($nilai->avg('nilai'), 1) : '0' }}</div><div class="stat-label">Rata-rata Nilai</div></div>
</div>

@php $kkmGuru = (int) getKKM(auth()->id()); @endphp

<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-pen-to-square" style="margin-right:8px;color:var(--navy)"></i>Input Nilai Baru</h3>
    </div>
    <div class="card-body">
        <form id="formNilai">
            @csrf
            <div class="guru-form-grid-3" style="margin-bottom:12px">
                <div>
                    <label class="form-label" for="fld-guru-nilai-siswa-id">Siswa</label>
                    <select id="fld-guru-nilai-siswa-id" name="siswa_id" required class="form-control w-100">
                        <option value="">Pilih Siswa</option>
                        @foreach($siswa as $s)
                            <option value="{{ $s->id }}">{{ $s->nama_peserta_didik }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-guru-nilai-jenis">Jenis</label>
                    <select id="fld-guru-nilai-jenis" name="jenis" required class="form-control w-100">
                        @foreach(['Tugas','Ulangan Harian','Praktik','PTS','PAS'] as $j)
                            <option value="{{ $j }}">{{ $j }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="fld-guru-nilai-tanggal">Tanggal</label>
                    <input id="fld-guru-nilai-tanggal" type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="form-control w-100">
                </div>
            </div>
            <div class="guru-form-grid-3" style="margin-bottom:14px">
                <div>
                    <label class="form-label" for="fld-guru-nilai-judul-penilaian">Judul Penilaian</label>
                    <input id="fld-guru-nilai-judul-penilaian" type="text" name="judul_penilaian" placeholder="Contoh: Ulangan Bab 1" required class="form-control w-100">
                </div>
                <div>
                    <label class="form-label" for="fld-guru-nilai-mata-pelajaran">Mata Pelajaran</label>
                    <input id="fld-guru-nilai-mata-pelajaran" type="text" name="mata_pelajaran" placeholder="Contoh: Matematika" required class="form-control w-100">
                </div>
                <div>
                    <label class="form-label" for="fld-guru-nilai-nilai">Nilai (0-100)</label>
                    <input id="fld-guru-nilai-nilai" type="number" name="nilai" min="0" max="100" required class="form-control w-100">
                </div>
            </div>
            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> Simpan Nilai</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-list-ul" style="margin-right:8px;color:var(--navy)"></i>Riwayat Penilaian</h3>
        <span class="guru-pill-info">KKM: {{ $kkmGuru }}</span>
    </div>
    <div class="card-body tight">
        @if($nilai->count())
            <div class="table-wrapper table-mobile-cards" role="region" aria-label="Riwayat Penilaian" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Siswa</th>
                            <th>Jenis</th>
                            <th>Judul</th>
                            <th style="text-align:center">Nilai</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($nilai as $n)
                            @php
                                $studentName = $n->nama_siswa ?: ($n->siswa?->nama_peserta_didik ?: 'Siswa #'.$n->siswa_id);
                                $gradeDate = \Carbon\Carbon::parse($n->tanggal)->format('d/m/Y');
                                $task = trim((string) $n->judul_penilaian);
                                $assessment = $task !== '' ? $n->jenis.' “'.$task.'”' : $n->jenis.' #'.$n->id;
                                $gradeLabel = $studentName.' — '.$assessment.' ('.$gradeDate.')';
                            @endphp
                            <tr>
                                <td data-label="Tanggal" style="font-size:12.5px;color:var(--muted)">{{ $gradeDate }}</td>
                                <td data-label="Siswa" style="font-weight:600;font-size:12.5px">{{ $studentName }}</td>
                                <td data-label="Jenis"><span class="guru-pill-info">{{ $n->jenis }}</span></td>
                                <td data-label="Judul" style="font-size:12.5px">{{ $n->judul_penilaian ?? '-' }}</td>
                                <td data-label="Nilai" style="text-align:center">
                                    <span class="{{ $n->nilai >= $kkmGuru ? 'guru-pill-ok' : 'guru-pill-bad' }}">{{ $n->nilai }}</span>
                                </td>
                                <td data-label="Aksi" style="text-align:center;white-space:nowrap">
                                    <a href="{{ route('guru.nilai.edit', $n->id) }}" class="btn btn-ghost btn-sm" aria-label="Edit nilai {{ $gradeLabel }}" title="Edit nilai"><i class="fas fa-pen"></i></a>
                                    <form action="{{ route('guru.nilai.destroy', $n->id) }}" method="POST" style="display:inline" data-confirm="Hapus nilai {{ $n->nilai }} untuk {{ $gradeLabel }}? Tindakan ini tidak dapat dibatalkan.">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus nilai {{ $gradeLabel }}" title="Hapus nilai"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--navy)"><i class="fas fa-chart-bar"></i></div>
                <h4>Belum ada penilaian</h4>
                <p>Isi form di atas untuk menambahkan nilai.</p>
            </div>
        @endif
    </div>
</div>

<script>
document.getElementById('formNilai').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    try {
        const r = await fetch('{{ route("guru.nilai.store") }}', {
            method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json'}, body: fd
        });
        if (r.redirected || r.ok) { window.location.reload(); return; }
        let msg = 'Gagal menyimpan nilai.';
        try { const j = await r.json(); if (j.message) msg = j.message; } catch(_) {}
        alert(msg);
    } catch(e) { alert('Gagal menyimpan nilai.'); }
});
</script>
@endsection
