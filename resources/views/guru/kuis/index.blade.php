@extends('layouts.app')

@section('title', 'Kuis & Soal - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Kuis & Soal')
@section('page_subtitle', 'Kelola asesmen pembelajaran')

@section('header_actions')
    <a href="{{ route('guru.kuis.create') }}" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Buat kuis</a>
@endsection

@section('content')
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--navy)"></i>Daftar Kuis</h3>
            <span class="tag tag-mut">{{ $kuis->count() }} total</span>
        </div>
        <div class="card-body tight">
            @if($kuis->count())
                <div class="table-wrapper" role="region" aria-label="Daftar Kuis" tabindex="0">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr>
                                <th>Judul</th>
                                <th>Jenis</th>
                                <th style="text-align:center">Soal</th>
                                <th style="text-align:center">Status</th>
                                <th style="text-align:center">Dikerjakan</th>
                                <th style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($kuis as $k)
                                <tr>
                                    <td>
                                        <b>{{ $k->judul }}</b>
                                        <div style="font-size:12px;color:var(--muted)">{{ \Carbon\Carbon::parse($k->tanggal)->translatedFormat('d M Y') }}</div>
                                    </td>
                                    <td><span class="tag tag-gold">{{ $k->jenis }}</span></td>
                                    <td style="text-align:center">{{ $k->jumlah_soal }}</td>
                                    <td style="text-align:center">
                                        @if($k->aktif)
                                            <span class="tag tag-ok">Aktif</span>
                                        @else
                                            <span class="tag tag-mut">Tutup</span>
                                        @endif
                                    </td>
                                    <td style="text-align:center">{{ $k->hasilKuis->count() }}/{{ $siswaCount }}</td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('guru.kuis.hasil', $k) }}" class="btn btn-ghost btn-sm">Hasil</a>
                                        <a href="{{ route('guru.kuis.edit', $k) }}" class="btn btn-ghost btn-sm">Ubah</a>
                                        <form action="{{ route('guru.kuis.toggle', $k) }}" method="POST" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm">{{ $k->aktif ? 'Tutup' : 'Buka' }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon" style="color:var(--navy)"><i class="fas fa-clipboard-list"></i></div>
                    <h4>Belum ada kuis</h4>
                    <p>Buat kuis untuk mengevaluasi pemahaman siswa Anda.</p>
                </div>
            @endif
        </div>
    </div>
@endsection
