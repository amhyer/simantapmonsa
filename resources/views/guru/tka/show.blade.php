@extends('layouts.app')

@section('title', 'Detail Dimensi - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Detail Dimensi Profil Lulusan')
@section('page_subtitle', $dimensi->dimensi ?? '-')

@section('content')
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:var(--navy)"></i>Detail Dimensi</h3>
        <a href="{{ route('guru.tka.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <div class="guru-form-grid-2" style="gap:16px">
            <div>
                <div style="font-size:12px;color:var(--muted);margin-bottom:2px">Dimensi</div>
                <div style="font-weight:700;font-size:16px;color:var(--text)">{{ $dimensi->dimensi }}</div>
            </div>
            <div>
                <div style="font-size:12px;color:var(--muted);margin-bottom:2px">Siswa</div>
                <div style="font-weight:700;font-size:16px;color:var(--text)">{{ $dimensi->nama_siswa ?? $dimensi->siswa?->nama_peserta_didik ?? '-' }}</div>
            </div>
            <div>
                <div style="font-size:12px;color:var(--muted);margin-bottom:2px">Skor</div>
                <div style="font-weight:700;font-size:24px;color:var(--navy)">{{ $dimensi->skor }}</div>
            </div>
            <div>
                <div style="font-size:12px;color:var(--muted);margin-bottom:2px">Predikat</div>
                <div style="font-weight:700;font-size:16px;color:var(--text)">{{ $dimensi->predikat ?? '-' }}</div>
            </div>
        </div>
        @if($dimensi->catatan)
            <div style="margin-top:16px">
                <div style="font-size:12px;color:var(--muted);margin-bottom:4px">Catatan</div>
                <div class="guru-surface-box" style="font-size:13px">{{ $dimensi->catatan }}</div>
            </div>
        @endif
    </div>
</div>
@endsection
