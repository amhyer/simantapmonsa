@extends('layouts.app')

@section('title', 'Detail Kebiasaan - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Detail Kebiasaan Siswa')
@section('page_subtitle', $siswa->nama_peserta_didik ?? '-')

@section('content')
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:var(--navy)"></i>Kebiasaan {{ $siswa->nama_peserta_didik }}</h3>
        <a href="{{ route('guru.kebiasaan.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
    <div class="card-body">
        <div style="display:flex;gap:14px;align-items:center">
            <span class="guru-avatar-pill" style="width:42px;height:42px;font-size:14px">{{ substr($siswa->nama_peserta_didik, 0, 2) }}</span>
            <div>
                <div style="font-weight:700;font-size:16px;color:var(--text)">{{ $siswa->nama_peserta_didik }}</div>
                <div style="font-size:13px;color:var(--muted)">NIS: {{ $siswa->nis }} · Kelas: {{ $siswa->kelas }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--navy)"></i>Riwayat 7 Kebiasaan</h3></div>
    <div class="card-body tight">
        @if($kebiasaan->count())
            <div class="table-wrapper" role="region" aria-label="Riwayat 7 Kebiasaan Siswa" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th style="text-align:center">Bangun Pagi</th>
                            <th style="text-align:center">Beribadah</th>
                            <th style="text-align:center">Olahraga</th>
                            <th style="text-align:center">Makan Sehat</th>
                            <th style="text-align:center">Belajar</th>
                            <th style="text-align:center">Masyarakat</th>
                            <th style="text-align:center">Tidur Cepat</th>
                            <th style="text-align:center">Rata</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($kebiasaan as $k)
                            @php
                                $fields = ['bangun_pagi','beribadah','berolahraga','makan_sehat','gemar_belajar','bermasyarakat','tidur_cepat'];
                                $values = collect($fields)->map(fn($f) => $k->$f)->filter();
                                $rata = $values->count() ? $values->avg() : 0;
                            @endphp
                            <tr>
                                <td style="font-size:12.5px;font-weight:600">{{ \Carbon\Carbon::parse($k->tanggal)->format('d/m/Y') }}</td>
                                @foreach($fields as $f)
                                    <td style="text-align:center">
                                        @if($k->$f)
                                            <span class="predikat-badge {{ $k->$f >= 3 ? 'predikat-A' : ($k->$f >= 2 ? 'predikat-C' : 'predikat-D') }}">{{ $k->$f }}</span>
                                        @else
                                            <span style="color:var(--muted)">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td style="text-align:center;font-weight:700">{{ formatAngka($rata, 1) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--navy)"><i class="fas fa-clipboard-list"></i></div>
                <h4>Belum ada data kebiasaan</h4>
            </div>
        @endif
    </div>
</div>
@endsection
