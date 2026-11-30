@extends('layouts.app')

@section('title', 'Monitoring Kesiapan & Backup Sekolah - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Monitoring Kesiapan & Backup Lintas Sekolah')
@section('page_subtitle', 'Pantau kelengkapan data Dapodik, progres nilai e-Rapor, dan keamanan cadangan data setiap sekolah')

@section('header_actions')
    <a href="{{ route('superadmin.notifications.index') }}" class="btn btn-sm btn-ghost" style="border:1px solid #C7D2FE;color:#4338CA">
        <i class="fas fa-bullhorn"></i> Kirim Imbauan ke Sekolah
    </a>
@endsection

@section('content')
<style>
    :root {
        --navy: #4338CA;
        --navy-light: #6366F1;
        --navy-dark: #312E81;
    }
</style>

<div class="grid grid-4" style="margin-bottom:20px;align-items:stretch">
    <div class="stat-card" style="border-left:4px solid #4338CA">
        <i class="fas fa-school stat-icon" style="color:#4338CA"></i>
        <div class="stat-label">Total Sekolah Dipantau</div>
        <div class="stat-value" style="color:#4338CA">{{ number_format($summary['total']) }}</div>
        <div class="stat-change">{{ number_format($summary['sudah_sinkron']) }} sekolah sudah berisi data</div>
    </div>
    <div class="stat-card ok">
        <i class="fas fa-shield-check stat-icon"></i>
        <div class="stat-label">Sudah Punya Backup</div>
        <div class="stat-value">{{ number_format($summary['sudah_backup']) }}</div>
        <div class="stat-change">tersimpan terisolasi per sekolah</div>
    </div>
    <div class="stat-card {{ $summary['belum_backup'] > 0 ? 'warn' : 'ok' }}">
        <i class="fas fa-database stat-icon"></i>
        <div class="stat-label">Belum Pernah Backup</div>
        <div class="stat-value">{{ number_format($summary['belum_backup']) }}</div>
        <div class="stat-change">bisa dibantu backup 1-klik di bawah</div>
    </div>
    <div class="stat-card gold">
        <i class="fas fa-file-signature stat-icon"></i>
        <div class="stat-label">Total Nilai e-Rapor Masuk</div>
        <div class="stat-value">{{ number_format($summary['total_nilai_rapor']) }}</div>
        <div class="stat-change">akumulasi lintas sekolah</div>
    </div>
</div>

<div class="card">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <h3><i class="fas fa-heartbeat" style="margin-right:8px;color:#4338CA"></i>Matriks Kesiapan Akademik &amp; Cadangan Data Sekolah</h3>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
            <a href="{{ route('superadmin.monitoring.index', ['filter' => 'all']) }}" class="btn btn-xs {{ $filter === 'all' ? 'btn-primary' : 'btn-ghost' }}">Semua ({{ $summary['total'] }})</a>
            <a href="{{ route('superadmin.monitoring.index', ['filter' => 'no_backup']) }}" class="btn btn-xs {{ $filter === 'no_backup' ? 'btn-warn' : 'btn-ghost' }}">Belum Backup ({{ $summary['belum_backup'] }})</a>
            <a href="{{ route('superadmin.monitoring.index', ['filter' => 'empty_data']) }}" class="btn btn-xs {{ $filter === 'empty_data' ? 'btn-primary' : 'btn-ghost' }}">Data Kosong</a>
        </div>
    </div>
    <div class="card-body tight">
        @if(count($rows) > 0)
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 14px;text-align:left">Sekolah &amp; Kepala Sekolah</th>
                            <th style="padding:10px 12px;text-align:center">Data Pokok</th>
                            <th style="padding:10px 12px;text-align:center">Nilai Rapor</th>
                            <th style="padding:10px 12px;text-align:center">Sinkron Terakhir</th>
                            <th style="padding:10px 12px;text-align:center">Status Backup</th>
                            <th style="padding:10px 12px;text-align:center">Skor Kesiapan</th>
                            <th style="padding:10px 14px;text-align:center">Pendampingan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $r)
                            @php $t = $r['tenant']; @endphp
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:10px 14px">
                                    <div style="font-weight:700">
                                        <a href="{{ route('superadmin.tenants.show', $t->uuid) }}" style="color:#4338CA;text-decoration:none">{{ $t->nama_sekolah }}</a>
                                    </div>
                                    <div style="font-size:11.5px;color:var(--muted)">
                                        NPSN: <code>{{ $t->npsn }}</code> &bull; Kepsek: {{ $r['kepsek'] ?: 'Belum diisi' }}
                                    </div>
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    <b>{{ number_format($r['siswa']) }}</b> Siswa &bull; <b>{{ number_format($r['ptk']) }}</b> PTK
                                    <div style="font-size:11px;color:var(--muted)">{{ number_format($r['rombel']) }} Rombel</div>
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    @if($r['nilai'] > 0)
                                        <span class="tag tag-ok">{{ number_format($r['nilai']) }} nilai</span>
                                    @else
                                        <span class="tag tag-mut">Belum ada</span>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap;font-size:12px">
                                    @if($r['last_sync'])
                                        <div style="font-weight:600;color:#027A48">{{ $r['last_sync']->created_at?->diffForHumans() }}</div>
                                        <div style="font-size:11px;color:var(--muted)">{{ $r['last_sync']->berhasil }} OK / {{ $r['last_sync']->gagal }} gagal</div>
                                    @else
                                        <span style="color:var(--muted)">Belum sinkron</span>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    @if($r['backup_count'] > 0)
                                        <span class="tag tag-ok"><i class="fas fa-check"></i> {{ $r['backup_count'] }} arsip</span>
                                        <div style="font-size:11px;color:var(--muted);margin-top:2px">{{ $r['last_backup_human'] }}</div>
                                    @else
                                        <span class="tag tag-warn">Belum ada backup</span>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;text-align:center;min-width:110px">
                                    <div style="font-weight:800;font-size:12.5px;color:{{ $r['score'] >= 80 ? 'var(--ok)' : ($r['score'] >= 40 ? '#B45309' : 'var(--muted)') }}">{{ $r['score'] }}%</div>
                                    <div style="width:80px;background:#E4E7EC;border-radius:99px;height:6px;margin:4px auto 0;overflow:hidden">
                                        <div style="width:{{ $r['score'] }}%;height:100%;background:{{ $r['score'] >= 80 ? 'var(--ok)' : ($r['score'] >= 40 ? '#F59E0B' : '#94A3B8') }}"></div>
                                    </div>
                                </td>
                                <td style="padding:10px 14px;text-align:center;white-space:nowrap">
                                    <div style="display:inline-flex;gap:5px;align-items:center">
                                        <form method="POST" action="{{ route('superadmin.monitoring.backup', $t->uuid) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs" style="background:#ECFDF5;border-color:#A7F3D0;color:#065F46;font-weight:700" title="Bantu buatkan cadangan data JSON untuk sekolah ini">
                                                <i class="fas fa-database"></i> Backup
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('superadmin.tenants.impersonate', $t->uuid) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs" style="background:#EEF2FF;border-color:#C7D2FE;color:#4338CA;font-weight:700" title="Masuk ke Dasbor Sekolah">
                                                <i class="fas fa-sign-in-alt"></i> Masuk
                                            </button>
                                        </form>
                                        <a href="{{ route('superadmin.notifications.index', ['tenant_id' => $t->id]) }}" class="btn btn-ghost btn-xs" title="Kirim Pesan ke Sekolah Ini">
                                            <i class="fas fa-paper-plane"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state" style="padding:32px">
                <h4>Tidak ada sekolah pada kategori filter ini</h4>
            </div>
        @endif
    </div>
</div>
@endsection
