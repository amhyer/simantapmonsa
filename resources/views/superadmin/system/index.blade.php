@extends('layouts.app')

@section('title', 'Audit Log & Kesehatan Sistem - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Audit Log & Kesehatan Sistem')
@section('page_subtitle', 'Pemantauan infrastruktur server, antrean pekerjaan, dan jejak audit aktivitas lintas sekolah')

@section('content')
<style>
    :root {
        --navy: #4338CA;
        --navy-light: #6366F1;
        --navy-dark: #312E81;
    }
</style>

{{-- Kesehatan Infrastruktur Platform --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-header" style="justify-content:space-between">
        <h3><i class="fas fa-server" style="margin-right:8px;color:#4338CA"></i>Kesehatan Infrastruktur &amp; Layanan Server</h3>
        <span class="tag {{ $failedJobs === 0 ? 'tag-ok' : 'tag-warn' }}">
            {{ $failedJobs === 0 ? 'Sistem Berjalan Optimal' : $failedJobs . ' Failed Jobs Perlu Dicek' }}
        </span>
    </div>
    <div class="card-body">
        <div class="grid grid-3" style="gap:12px">
            @foreach($healthItems as $h)
                <div style="padding:12px 14px;border-radius:10px;background:#F8FAFC;border:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between;gap:10px">
                    <div>
                        <div style="font-size:11.5px;color:#64748B">{{ $h['label'] }}</div>
                        <div style="font-weight:700;font-size:13px;color:#0F172A;margin-top:2px">{{ $h['value'] }}</div>
                    </div>
                    <i class="fas {{ $h['ok'] ? 'fa-check-circle' : 'fa-exclamation-triangle' }}" style="font-size:18px;color:{{ $h['ok'] ? 'var(--ok)' : '#F59E0B' }}"></i>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Filter & Tabel Audit Log Lintas Sekolah --}}
<div class="card" data-no-search>
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:#4338CA"></i>Jejak Audit &amp; Aktivitas Lintas Sekolah</h3>
        <form method="GET" action="{{ route('superadmin.system.index') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <select name="tenant_id" class="form-control form-control-sm" onchange="this.form.submit()" style="width:auto">
                <option value="">Semua Sekolah &amp; Pusat</option>
                <option value="pusat" {{ $tenantFilter === 'pusat' ? 'selected' : '' }}>Otoritas Pusat (Super Admin)</option>
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}" {{ (string) $tenantFilter === (string) $t->id ? 'selected' : '' }}>{{ $t->nama_sekolah }}</option>
                @endforeach
            </select>
            <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" style="width:210px" placeholder="Cari judul, pelaku, aktivitas...">
            <button type="submit" class="btn btn-xs btn-primary" style="background:#4338CA;border-color:#4338CA">Cari</button>
            @if($search !== '' || ($tenantFilter !== null && $tenantFilter !== ''))
                <a href="{{ route('superadmin.system.index') }}" class="btn btn-xs btn-ghost">Reset</a>
            @endif
        </form>
    </div>
    <div class="card-body tight">
        @if($auditLogs->count() > 0)
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 14px;text-align:left">Waktu</th>
                            <th style="padding:10px 14px;text-align:left">Sekolah / Lingkup</th>
                            <th style="padding:10px 14px;text-align:left">Pelaku</th>
                            <th style="padding:10px 14px;text-align:left">Aktivitas &amp; Rincian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($auditLogs as $log)
                            @php $tInfo = $log->tenant_id ? $tenantMap->get($log->tenant_id) : null; @endphp
                            <tr style="border-bottom:1px solid #F2F4F7;vertical-align:top">
                                <td style="padding:10px 14px;white-space:nowrap;font-size:12px;color:var(--muted)">
                                    {{ $log->created_at?->format('d M Y, H:i') }}
                                    <div style="font-size:11px">{{ $log->created_at?->diffForHumans() }}</div>
                                </td>
                                <td style="padding:10px 14px;white-space:nowrap">
                                    @if($tInfo)
                                        <span class="tag" style="background:#EEF2FF;color:#4338CA;font-size:11px">{{ $tInfo->nama_sekolah }}</span>
                                    @else
                                        <span class="tag tag-mut" style="font-size:11px">Platform Pusat</span>
                                    @endif
                                </td>
                                <td style="padding:10px 14px;font-weight:600">{{ $log->nama_guru ?? 'Sistem' }}</td>
                                <td style="padding:10px 14px">
                                    <div style="font-weight:700;color:var(--text)">{{ $log->judul }}</div>
                                    @if($log->deskripsi)
                                        <div style="font-size:12px;color:#475467;margin-top:2px">{{ $log->deskripsi }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding:14px 16px">{{ $auditLogs->links() }}</div>
        @else
            <div class="empty-state" style="padding:32px">
                <h4>Belum ada catatan audit yang cocok</h4>
            </div>
        @endif
    </div>
</div>
@endsection
