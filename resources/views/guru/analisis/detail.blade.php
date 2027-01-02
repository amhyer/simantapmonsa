@extends('layouts.app')

@section('title', 'Analisis Siswa - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Analisis Belajar Siswa')
@section('page_subtitle', $siswa->nama_peserta_didik ?? '-')

@section('content')
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--navy)"></i>Ringkasan {{ $siswa->nama_peserta_didik }}</h3>
        <a href="{{ route('guru.analisis.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <div style="display:flex;gap:14px;align-items:center;margin-bottom:16px">
            <span class="guru-avatar-pill" style="width:42px;height:42px;font-size:14px">{{ substr($siswa->nama_peserta_didik, 0, 2) }}</span>
            <div>
                <div style="font-weight:700;font-size:16px;color:var(--text)">{{ $siswa->nama_peserta_didik }}</div>
                <div style="font-size:13px;color:var(--muted)">NIS: {{ $siswa->nis }} · Kelas: {{ $siswa->kelas }}</div>
            </div>
        </div>
        <div class="grid grid-3">
            <div class="stat-card primary">
                <div class="stat-label">Rata-rata Nilai</div>
                <div class="stat-value">{{ $rataRata }}</div>
            </div>
            <div class="stat-card ok">
                <div class="stat-label">Rata-rata Kuis</div>
                <div class="stat-value">{{ $rataKuis }}</div>
            </div>
            <div class="stat-card gold">
                <div class="stat-label">Total Penilaian</div>
                <div class="stat-value">{{ $nilai->count() + $hasilKuis->count() }}</div>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-header"><h3><i class="fas fa-list-check" style="margin-right:8px;color:var(--navy)"></i>Daftar Nilai</h3></div>
        <div class="card-body tight">
            @if($nilai->count())
                <div class="table-wrapper" role="region" aria-label="Daftar Nilai Siswa" tabindex="0">
                    <table class="table-fit">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis</th>
                                <th>Judul</th>
                                <th style="text-align:center">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($nilai as $n)
                                <tr>
                                    <td style="font-size:12.5px;color:var(--muted)">{{ \Carbon\Carbon::parse($n->tanggal)->format('d/m/Y') }}</td>
                                    <td><span class="guru-pill-info" style="font-size:10.5px">{{ $n->jenis }}</span></td>
                                    <td style="font-size:12.5px">{{ $n->judul_penilaian ?? '-' }}</td>
                                    <td style="text-align:center;font-weight:700">{{ $n->nilai }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state" style="padding:24px">
                    <p style="margin:0">Belum ada nilai</p>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--gold)"></i>Daftar Kuis</h3></div>
        <div class="card-body tight">
            @if($hasilKuis->count())
                <div class="table-wrapper" role="region" aria-label="Daftar Kuis Siswa" tabindex="0">
                    <table class="table-fit">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Kuis</th>
                                <th style="text-align:center">Skor</th>
                                <th style="text-align:center">Benar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($hasilKuis as $h)
                                <tr>
                                    <td style="font-size:12.5px;color:var(--muted)">{{ $h->waktu ? \Carbon\Carbon::parse($h->waktu)->format('d/m/Y H:i') : '-' }}</td>
                                    <td style="font-size:12.5px">{{ $h->kuis?->judul ?? '-' }}</td>
                                    <td style="text-align:center;font-weight:700">{{ $h->skor }}</td>
                                    <td style="text-align:center">{{ $h->benar ?? '-' }}/{{ $h->total ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state" style="padding:24px">
                    <p style="margin:0">Belum ada kuis</p>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
