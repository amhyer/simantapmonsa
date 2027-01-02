@extends('layouts.app')

@section('title', 'Analisis TKA - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Analisis Kesiapan TKA')
@section('page_subtitle', 'Analisis dimensi profil lulusan per siswa')

@section('content')
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--navy)"></i>Ringkasan Analisis</h3>
        <a href="{{ route('guru.tka.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <div class="guru-form-grid-auto">
            <div class="stat-card primary">
                <div class="stat-label">Total Siswa</div>
                <div class="stat-value">{{ count($analisis) }}</div>
            </div>
            <div class="stat-card ok">
                <div class="stat-label">Sangat Baik</div>
                <div class="stat-value">{{ collect($analisis)->where('level_kognitif', 'Sangat Baik')->count() }}</div>
            </div>
            <div class="stat-card primary">
                <div class="stat-label">Baik</div>
                <div class="stat-value">{{ collect($analisis)->where('level_kognitif', 'Baik')->count() }}</div>
            </div>
            <div class="stat-card gold">
                <div class="stat-label">Cukup</div>
                <div class="stat-value">{{ collect($analisis)->where('level_kognitif', 'Cukup')->count() }}</div>
            </div>
            <div class="stat-card bad">
                <div class="stat-label">Perlu Bimbingan</div>
                <div class="stat-value">{{ collect($analisis)->where('level_kognitif', 'Perlu Bimbingan')->count() }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--navy)"></i>Detail Per Siswa</h3></div>
    <div class="card-body tight">
        @if(count($analisis))
            <div class="table-wrapper" role="region" aria-label="Detail Analisis TKA Per Siswa" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="width:48px">No</th>
                            <th>Siswa</th>
                            <th style="text-align:center">Rata Skor</th>
                            <th style="text-align:center">Level Kognitif</th>
                            <th style="text-align:center">Dimensi</th>
                            <th>Kebiasaan Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($analisis as $i => $a)
                            @php
                                $levelPill = match($a['level_kognitif']) {
                                    'Sangat Baik' => 'guru-pill-ok',
                                    'Baik' => 'guru-pill-info',
                                    'Cukup' => 'guru-pill-warn',
                                    default => 'guru-pill-bad',
                                };
                            @endphp
                            <tr>
                                <td style="font-size:12px;color:var(--muted)">{{ $i + 1 }}</td>
                                <td style="font-weight:600;font-size:12.5px">{{ $a['siswa']->nama_peserta_didik }}</td>
                                <td style="text-align:center;font-weight:700">{{ formatAngka($a['rata_skor'], 1) }}</td>
                                <td style="text-align:center"><span class="{{ $levelPill }}">{{ $a['level_kognitif'] }}</span></td>
                                <td style="text-align:center">{{ count($a['dimensi']) }}</td>
                                <td style="font-size:12.5px;color:var(--muted)">{{ $a['kebiasaan'] ? \Carbon\Carbon::parse($a['kebiasaan']->tanggal)->format('d/m/Y') : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--navy)"><i class="fas fa-chart-simple"></i></div>
                <h4>Belum ada data analisis</h4>
            </div>
        @endif
    </div>
</div>
@endsection
