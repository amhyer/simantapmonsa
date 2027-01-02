@extends('layouts.app')

@section('title', 'Kelas Digital')
@section('page_title', 'Kelas Digital (E-Learning)')
@section('page_subtitle', 'Susun modul Pembelajaran Mendalam, pertemuan, konten multimedia, tugas, dan pantau progress belajar siswa.')
@section('sidebar') @include('guru.partials.sidebar') @endsection

@section('header_actions')
    <a href="{{ route('guru.materi.index') }}" class="btn btn-outline btn-sm">Materi Ajar</a>
    <a href="{{ route('guru.kuis.index') }}" class="btn btn-outline btn-sm">Kuis &amp; Soal</a>
    <a href="{{ route('guru.kelas-digital.create') }}" class="btn btn-primary btn-sm">+ Buat Kelas Digital</a>
@endsection

@section('content')

@if($kelasList->isEmpty())
    <div class="card">
        <div class="card-body">
            <div class="empty-state">
                <div class="empty-state-icon"><x-lucide-school class="w-10 h-10" /></div>
                <div class="empty-state-title">Belum ada Kelas Digital</div>
                <div class="empty-state-desc">Buat kelas digital pertama Anda untuk mengelompokkan modul, materi, kuis, dan tugas per rombel &amp; mata pelajaran.</div>
                <a href="{{ route('guru.kelas-digital.create') }}" class="btn btn-primary" style="margin-top:1rem">+ Buat Kelas Digital Pertama</a>
            </div>
        </div>
    </div>
@else
    @php
        $totalKelas = $kelasList->count();
        $totalAktif = $kelasList->where('aktif', true)->count();
        $totalModul = (int) $kelasList->sum('modul_count');
        $totalTugas = (int) $kelasList->sum('tugas_count');
    @endphp

    <div class="grid grid-3" style="margin-bottom:20px">
        <div class="stat-card primary">
            <i class="fas fa-chalkboard stat-icon"></i>
            <div class="stat-label">Total Kelas</div>
            <div class="stat-value">{{ $totalKelas }}</div>
            <div class="stat-change">kelas digital dikelola</div>
        </div>
        <div class="stat-card ok">
            <i class="fas fa-circle-check stat-icon"></i>
            <div class="stat-label">Kelas Aktif</div>
            <div class="stat-value">{{ $totalAktif }}</div>
            <div class="stat-change">{{ $totalKelas - $totalAktif }} arsip</div>
        </div>
        <div class="stat-card gold">
            <i class="fas fa-layer-group stat-icon"></i>
            <div class="stat-label">Total Modul &amp; Tugas</div>
            <div class="stat-value">{{ $totalModul + $totalTugas }}</div>
            <div class="stat-change">{{ $totalModul }} modul · {{ $totalTugas }} tugas</div>
        </div>
    </div>

    <div class="kelas-digital-grid">
        @foreach($kelasList as $kelas)
            <div class="card kelas-digital-card">
                <div class="card-body">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;margin-bottom:8px">
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <span class="tag tag-primary">{{ $kelas->mata_pelajaran }}</span>
                            <span class="tag tag-mut">{{ $kelas->rombel?->nama_rombel ?? $kelas->kelas }}</span>
                        </div>
                        <span class="tag {{ $kelas->aktif ? 'tag-ok' : 'tag-gold' }}">
                            {{ $kelas->aktif ? 'Aktif' : 'Arsip' }}
                        </span>
                    </div>

                    <h3 class="kelas-digital-title">
                        <a href="{{ route('guru.kelas-digital.show', $kelas) }}">
                            {{ $kelas->nama_kelas }}
                        </a>
                    </h3>

                    @if($kelas->deskripsi)
                        <p class="kelas-digital-desc">
                            {{ \Illuminate\Support\Str::limit($kelas->deskripsi, 120) }}
                        </p>
                    @endif

                    <div class="kelas-digital-meta">
                        <span><strong>{{ $kelas->modul_count }}</strong> Modul</span>
                        <span><strong>{{ $kelas->tugas_count }}</strong> Tugas</span>
                        <span>Kode: <code>{{ $kelas->kode_kelas }}</code></span>
                    </div>
                </div>

                <div class="kelas-digital-footer">
                    <a href="{{ route('guru.kelas-digital.show', $kelas) }}" class="btn btn-primary btn-sm">Kelola Kelas</a>
                    <div style="display:flex;gap:6px">
                        <a href="{{ route('guru.kelas-digital.edit', $kelas) }}" class="btn btn-outline btn-sm">Ubah</a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
