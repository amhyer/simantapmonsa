@extends('layouts.admin-with-tabs')

@section('title', 'Dasbor Operator Sekolah - SIMANTAP')
@section('page_title', 'Dasbor Admin Sekolah')
@section('page_subtitle', ($sekolahSettings?->nama_sekolah ?: $tenant->nama_sekolah) . ($tenant->npsn ? ' • NPSN: ' . $tenant->npsn : ''))

@section('header_actions')
    <div style="position:relative" id="quickActionWrap">
        <button type="button" class="btn btn-sm" style="background:#059669;border-color:#059669;color:#fff;font-weight:700" onclick="document.getElementById('quickActionMenu').classList.toggle('show')">
            <i class="fas fa-bolt"></i> Aksi Cepat <i class="fas fa-chevron-down" style="font-size:10px"></i>
        </button>
        <div id="quickActionMenu" class="dropdown-menu" style="display:none;position:absolute;top:calc(100% + 6px);right:0;min-width:240px;background:#fff;border:1px solid var(--line);border-radius:10px;box-shadow:0 8px 24px rgba(15,23,42,0.14);z-index:250;overflow:hidden">
            <div style="padding:8px 14px 6px;font-size:11px;font-weight:700;color:#059669;text-transform:uppercase;letter-spacing:0.5px">Pintasan Operator</div>
            <a href="{{ route('admin.dapodik.index') }}" style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:var(--text);text-decoration:none">
                <i class="fas fa-sync-alt" style="width:16px;color:#059669"></i> Tarik / Impor Data Dapodik
            </a>
            <a href="{{ route('admin.backup.index') }}" style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:var(--text);text-decoration:none">
                <i class="fas fa-database" style="width:16px;color:#059669"></i> Backup &amp; Restore (.xsp / JSON)
            </a>
            <a href="{{ route('admin.users.index') }}" style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:var(--text);text-decoration:none">
                <i class="fas fa-users-cog" style="width:16px;color:#059669"></i> Kelola &amp; Generate Akun
            </a>
            @if(($siswa ?? 0) > 0 || ($nilaiEraporCount ?? 0) > 0)
                <div style="border-top:1px solid var(--line)"></div>
                <a href="{{ route('admin.penilaian.status') }}" style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:var(--text);text-decoration:none">
                    <i class="fas fa-check-double" style="width:16px;color:#059669"></i> Pantau Status Nilai Guru
                </a>
                <a href="{{ route('admin.cetak.nilai') }}" style="display:flex;align-items:center;gap:10px;padding:9px 14px;font-size:13px;color:var(--text);text-decoration:none">
                    <i class="fas fa-print" style="width:16px;color:#059669"></i> Cetak Rapor Kelas
                </a>
            @endif
        </div>
    </div>
@endsection

@section('content')
<style>
    /* Identitas Visual Emerald khas Administrator Sekolah */
    :root {
        --navy: #065F46;
        --navy-light: #059669;
        --navy-dark: #064E3B;
    }
    .wizard-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 12px;
    }
    @media (max-width: 1200px) { .wizard-grid { grid-template-columns: repeat(3, 1fr); } }
    @media (max-width: 768px) {
        .wizard-grid { grid-template-columns: 1fr; }
        #quickActionMenu { left: 0 !important; right: auto !important; }
    }
</style>

@include('admin.partials.platform-notifications-banner')

@php
    $dashAvail = \App\Services\Navigation\SchoolDataAvailabilityService::status();
    $kunciGlobal = $kunciRaporGlobal ?? false;
    $qStudent = $quotaSummary['student'] ?? ['used' => 0, 'limit' => 500, 'percent' => 0];
    $qStorage = $quotaSummary['storage'] ?? ['used_mb' => 0, 'limit_mb' => 2048, 'percent' => 0];
    $qAi = $quotaSummary['ai'] ?? ['used_today' => 0, 'limit' => 60, 'is_byok' => false];
    $sisaHari = $quotaSummary['sisa_hari'] ?? null;
    $portalLoginUrl = $tenant->portalUrl('/login');
@endphp

@if($tenant->isInGracePeriod())
    <div style="margin-bottom:18px;padding:14px 18px;border-radius:10px;background:#FFFBEB;border:1.5px solid #F59E0B;color:#92400E;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div style="display:flex;align-items:center;gap:12px">
            <i class="fas fa-hourglass-half" style="font-size:20px;color:#D97706"></i>
            <div>
                <div style="font-weight:800;font-size:14px">Masa Tenggang Langganan — Sisa {{ $tenant->sisaHariGrace() }} Hari</div>
                <div style="font-size:12.5px">Masa aktif layanan sekolah telah melewati tanggal jatuh tempo ({{ $tenant->tgl_kedaluwarsa?->translatedFormat('d M Y') }}). Segera perpanjang agar akses guru &amp; siswa tidak terhenti.</div>
            </div>
        </div>
        <a href="{{ route('admin.tagihan.index') }}" class="btn btn-sm" style="background:#D97706;border-color:#D97706;color:#fff;font-weight:700">
            <i class="fas fa-file-invoice-dollar"></i> Lihat Tagihan &amp; Perpanjang
        </a>
    </div>
@endif

@if(!($dashAvail['has_any_data'] ?? false))
    <div class="card" style="margin-bottom:20px;border:1.5px solid #A7F3D0;background:linear-gradient(135deg,#ECFDF5,#F8FAFC)">
        <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div style="flex:1;min-width:240px">
                <div style="font-size:15px;font-weight:800;color:#065F46;margin-bottom:4px">
                    <i class="fas fa-compass" style="margin-right:6px;color:#059669"></i>Selamat Datang di Pusat Kendali Operator Sekolah
                </div>
                <div style="font-size:13px;color:#334155;line-height:1.55">
                    Data akademik sekolah masih kosong sehingga menu lanjutan disembunyikan agar tampilan tetap bersih. Ikuti <b>Langkah Persiapan Sekolah</b> di bawah — mulai dengan menarik data Dapodik atau me-<i>restore</i> arsip <code>.xsp</code> e-Rapor.
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a href="{{ route('admin.dapodik.index') }}" class="btn btn-sm" style="background:#059669;border-color:#059669;color:#fff">
                    <i class="fas fa-sync-alt"></i> Tarik Data Dapodik
                </a>
                <a href="{{ route('admin.backup.index') }}" class="btn btn-sm btn-ghost">
                    <i class="fas fa-file-archive"></i> Restore e-Rapor (.xsp)
                </a>
            </div>
        </div>
    </div>
@else
    {{-- Sakelar Kontrol Akses Input Nilai Semester --}}
    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 20px;border-radius:12px;margin-bottom:20px;flex-wrap:wrap;background:{{ $kunciGlobal ? 'var(--bad)' : 'linear-gradient(135deg,#064E3B,#059669)' }};color:#fff;box-shadow:0 4px 12px rgba(5,150,105,0.16)">
        <div style="display:flex;align-items:center;gap:14px">
            <div style="width:42px;height:42px;border-radius:10px;background:rgba(255,255,255,0.18);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0">
                <i class="fas {{ $kunciGlobal ? 'fa-lock' : 'fa-lock-open' }}"></i>
            </div>
            <div>
                <div style="font-size:15px;font-weight:800">
                    Status Input Nilai Rapor: {{ $kunciGlobal ? 'DITUTUP (TERKUNCI)' : 'DIBUKA (AKTIF)' }}
                </div>
                <div style="font-size:12.5px;opacity:.92">
                    Semester Aktif: <b>{{ $semesterAktif ? $semesterAktif->tahun_ajaran . ' ' . ucfirst($semesterAktif->nama_semester) : (semesterAktifLabel() ?? 'Berjalan') }}</b>
                    &bull; {{ $kunciGlobal ? 'Guru dan Wali Kelas sedang dikunci dari pengubahan nilai rapor.' : 'Guru dan Wali Kelas dapat mengisi serta memperbarui nilai rapor.' }}
                </div>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.peta-kelas.toggle-kunci-semua') }}" style="margin:0">
            @csrf
            <button type="submit" class="btn btn-sm" style="background:#fff;color:{{ $kunciGlobal ? 'var(--bad)' : '#065F46' }};font-weight:700;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,0.15)">
                <i class="fas {{ $kunciGlobal ? 'fa-unlock' : 'fa-lock' }}" style="margin-right:6px"></i>
                {{ $kunciGlobal ? 'Buka Input Nilai' : 'Kunci Input Nilai' }}
            </button>
        </form>
    </div>
@endif

{{-- Wizard Interaktif 5 Langkah Persiapan Sekolah --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-header" style="justify-content:space-between;background:#F8FAFC">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <h3 style="margin:0"><i class="fas fa-route" style="margin-right:8px;color:#059669"></i>Alur Persiapan &amp; Kesiapan Sekolah</h3>
            <span class="tag {{ ($onboardingPercent ?? 0) === 100 ? 'tag-ok' : 'tag-gold' }}">{{ $onboardingPercent ?? 0 }}% Selesai</span>
        </div>
        <div style="width:160px;background:#E2E8F0;border-radius:99px;height:8px;overflow:hidden">
            <div style="width:{{ $onboardingPercent ?? 0 }}%;height:100%;background:#059669;border-radius:99px;transition:width .4s ease"></div>
        </div>
    </div>
    <div class="card-body" style="padding:16px">
        <div class="wizard-grid">
            @foreach($onboardingSteps ?? [] as $step)
                <div style="border:1.5px solid {{ $step['done'] ? '#A7F3D0' : '#E2E8F0' }};background:{{ $step['done'] ? '#F0FDF4' : '#FFFFFF' }};border-radius:10px;padding:13px;display:flex;flex-direction:column;justify-content:space-between;gap:10px">
                    <div>
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
                            <span style="font-size:11px;font-weight:800;padding:2px 8px;border-radius:99px;background:{{ $step['done'] ? '#059669' : '#F1F5F9' }};color:{{ $step['done'] ? '#fff' : '#475569' }}">
                                Tahap {{ $step['no'] }}
                            </span>
                            <i class="{{ $step['done'] ? 'fas fa-check-circle' : $step['icon'] }}" style="color:{{ $step['done'] ? '#059669' : '#94A3B8' }};font-size:15px"></i>
                        </div>
                        <div style="font-weight:700;font-size:13px;color:#0F172A;margin-bottom:3px">{{ $step['judul'] }}</div>
                        <div style="font-size:11.5px;color:#64748B;line-height:1.45">{{ $step['desc'] }}</div>
                    </div>
                    <a href="{{ route($step['route']) }}" class="btn btn-xs {{ $step['done'] ? 'btn-ghost' : 'btn-primary' }}" style="width:100%;justify-content:center">
                        {{ $step['cta'] }} <i class="fas fa-arrow-right" style="font-size:10px"></i>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- Radar Kelengkapan Data & Pengingat Operasional --}}
@if(!empty($radarAlerts))
    <div class="grid grid-2" style="margin-bottom:20px">
        @foreach($radarAlerts as $al)
            @php
                $alBorder = $al['level'] === 'warn' ? '#F59E0B' : ($al['level'] === 'gold' ? '#D97706' : '#059669');
                $alBg = $al['level'] === 'warn' ? '#FFFBEB' : ($al['level'] === 'gold' ? '#FEFCE8' : '#ECFDF5');
            @endphp
            <div style="background:{{ $alBg }};border:1px solid {{ $alBorder }};border-left:4px solid {{ $alBorder }};border-radius:10px;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div style="display:flex;align-items:flex-start;gap:12px;flex:1;min-width:200px">
                    <i class="{{ $al['icon'] }}" style="color:{{ $alBorder }};font-size:18px;margin-top:2px"></i>
                    <div>
                        <div style="font-weight:700;font-size:13px;color:#0F172A">{{ $al['judul'] }}</div>
                        <div style="font-size:12px;color:#475569;line-height:1.45">{{ $al['detail'] }}</div>
                    </div>
                </div>
                <a href="{{ route($al['route']) }}" class="btn btn-xs" style="background:#fff;color:#0F172A;border:1px solid {{ $alBorder }};font-weight:700">
                    {{ $al['cta'] }}
                </a>
            </div>
        @endforeach
    </div>
@endif

{{-- Kartu KPI Utama --}}
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:16px;margin-bottom:20px">
    <div class="stat-card ok">
        <i class="fas fa-user-graduate stat-icon"></i>
        <div class="stat-label">Total Peserta Didik</div>
        <div class="stat-value">{{ formatAngka($siswa) }}</div>
        <div class="stat-change">{{ formatAngka($siswaAktif) }} siswa aktif</div>
    </div>
    <div class="stat-card gold">
        <i class="fas fa-chalkboard-teacher stat-icon"></i>
        <div class="stat-label">Guru &amp; PTK</div>
        <div class="stat-value">{{ formatAngka($ptk ?? $guru) }}</div>
        <div class="stat-change">{{ formatAngka($guru) }} akun guru aktif</div>
    </div>
    <div class="stat-card primary">
        <i class="fas fa-school stat-icon"></i>
        <div class="stat-label">Rombongan Belajar</div>
        <div class="stat-value">{{ formatAngka($rombel) }}</div>
        <div class="stat-change">{{ formatAngka($totalJadwal ?? 0) }} jadwal mapel</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #0EA5E9">
        <i class="fas fa-file-signature stat-icon" style="color:#0EA5E9"></i>
        <div class="stat-label">Rekaman Nilai Rapor</div>
        <div class="stat-value" style="color:#0284C7">{{ formatAngka($nilaiEraporCount ?? 0) }}</div>
        <div class="stat-change">{{ formatAngka($onlineCount ?? 0) }} pengguna online</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #64748B">
        <i class="fas fa-users stat-icon"></i>
        <div class="stat-label">Total Akun Sekolah</div>
        <div class="stat-value" style="color:#334155">{{ formatAngka($totalUsers) }}</div>
        <div class="stat-change">Backup: {{ $backupSummary['last_human'] ?? 'Belum pernah' }}</div>
    </div>
</div>

{{-- Progres Input Data — berapa guru aktif yang sudah mengisi tiap jenis data --}}
@php $ip = $inputProgress ?? ['total' => 0, 'percent' => 0, 'item' => []]; @endphp
@if(($ip['total'] ?? 0) > 0)
<div class="card" style="margin-bottom:20px">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
        <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:#059669"></i>Progres Input Data</h3>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            @php $ipPct = (int) ($ip['percent'] ?? 0); @endphp
            <span class="tag {{ $ipPct >= 80 ? 'tag-ok' : ($ipPct >= 50 ? 'tag-gold' : 'tag-mut') }}">{{ $ipPct }}% rata-rata</span>
            <span class="tag tag-primary">{{ number_format($ip['total']) }} guru aktif</span>
        </div>
    </div>
    <div class="card-body" style="padding:16px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:2px 28px">
            @foreach($ip['item'] as $item)
                @php $pct = (int) ($item['percent'] ?? 0); @endphp
                <div style="display:flex;align-items:center;gap:10px;padding:7px 0">
                    <span style="flex:1;font-size:13px;color:#334155">{{ $item['label'] }}</span>
                    <div class="bar" style="flex:1;max-width:170px"><span class="fill" style="width:{{ $pct }}%"></span></div>
                    <span style="width:64px;text-align:right;font-weight:700;font-size:13px">{{ number_format($item['done']) }}/{{ number_format($ip['total']) }}</span>
                </div>
            @endforeach
        </div>
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid #F1F5F9;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <span style="font-size:12px;color:#64748B">
                <i class="fas fa-info-circle" style="margin-right:4px"></i>
                Jumlah guru aktif yang sudah mengisi tiap jenis data &bull; Semester Aktif:
                <b>{{ $semesterAktif ? $semesterAktif->tahun_ajaran.' '.ucfirst($semesterAktif->nama_semester) : (semesterAktifLabel() ?? 'Berjalan') }}</b>
            </span>
            <a href="{{ route('admin.penilaian.status') }}" class="btn btn-xs btn-ghost">
                Rincian per Guru <i class="fas fa-arrow-right" style="font-size:10px"></i>
            </a>
        </div>
    </div>
</div>
@endif

{{-- Panel Kesehatan Kuota Layanan & Sinkronisasi Dapodik --}}
<div class="grid grid-2" style="margin-bottom:20px;align-items:stretch">
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-gauge-high" style="margin-right:8px;color:#059669"></i>Kesehatan Kuota &amp; Layanan Sekolah</h3>
            <span class="tag tag-ok" style="text-transform:uppercase">Paket {{ $tenant->paket ?? 'Standar' }}</span>
        </div>
        <div class="card-body" style="display:grid;gap:14px">
            <div>
                <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
                    <span style="font-weight:600;color:#334155">Kuota Peserta Didik</span>
                    <span><b>{{ formatAngka($qStudent['used']) }}</b> / {{ formatAngka($qStudent['limit']) }} ({{ $qStudent['percent'] }}%)</span>
                </div>
                <div class="bar"><span class="fill {{ $qStudent['percent'] > 90 ? 'fill-bad' : ($qStudent['percent'] > 75 ? 'fill-warn' : 'fill-ok') }}" style="width:{{ min(100, $qStudent['percent']) }}%"></span></div>
            </div>

            <div>
                <div style="display:flex;justify-content:space-between;font-size:12.5px;margin-bottom:4px">
                    <span style="font-weight:600;color:#334155">Penyimpanan Berkas (Storage)</span>
                    <span><b>{{ formatAngka($qStorage['used_mb'], 2) }} MB</b> / {{ formatAngka($qStorage['limit_mb']) }} MB ({{ $qStorage['percent'] }}%)</span>
                </div>
                <div class="bar"><span class="fill {{ $qStorage['percent'] > 90 ? 'fill-bad' : ($qStorage['percent'] > 75 ? 'fill-warn' : 'fill-ok') }}" style="width:{{ min(100, $qStorage['percent']) }}%"></span></div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;padding-top:6px;border-top:1px solid #F1F5F9;font-size:12.5px">
                <div style="padding:10px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0">
                    <div style="color:#64748B;font-size:11.5px">Kuota AI Harian</div>
                    <div style="font-weight:700;color:#0F172A;margin-top:2px">
                        {{ formatAngka($qAi['used_today']) }} / {{ formatAngka($qAi['limit']) }} req
                        @if(!empty($qAi['is_byok'])) <span class="tag tag-ok" style="font-size:10px;padding:1px 6px">API Sendiri</span> @endif
                    </div>
                </div>
                <div style="padding:10px;border-radius:8px;background:#F8FAFC;border:1px solid #E2E8F0">
                    <div style="color:#64748B;font-size:11.5px">Masa Aktif Layanan</div>
                    <div style="font-weight:700;color:{{ $sisaHari !== null && $sisaHari <= 14 ? 'var(--bad)' : '#059669' }};margin-top:2px">
                        @if($sisaHari === null)
                            Tanpa Batas Waktu
                        @elseif($tenant->isInGracePeriod())
                            Masa Tenggang ({{ $tenant->sisaHariGrace() }} Hari)
                        @elseif($sisaHari < 0)
                            Kedaluwarsa
                        @else
                            {{ $sisaHari }} Hari Tersisa
                        @endif
                    </div>
                </div>
            </div>

            <div style="padding:10px 12px;border-radius:8px;background:#F0FDF4;border:1px solid #BBF7D0;display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
                <div style="min-width:0;flex:1">
                    <div style="font-size:11px;font-weight:700;color:#065F46;text-transform:uppercase;letter-spacing:0.3px">Tautan Portal Login Sekolah</div>
                    <code id="adminPortalLoginUrl" style="font-size:12px;color:#0F172A;word-break:break-all">{{ $portalLoginUrl }}</code>
                </div>
                <button type="button" class="btn btn-xs" style="background:#fff;color:#065F46;border:1px solid #A7F3D0;font-weight:700;flex-shrink:0" onclick="salinPortalSekolah(this)">
                    <i class="fas fa-copy"></i> Salin URL
                </button>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-sync-alt" style="margin-right:8px;color:#059669"></i>Sinkronisasi Dapodik &amp; Aktivitas</h3>
            <a class="btn btn-ghost btn-xs" href="{{ route('admin.dapodik.index') }}">Buka Dapodik</a>
        </div>
        <div class="card-body" style="font-size:13px">
            @forelse($syncLogs as $log)
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:7px 0;border-bottom:1px solid #F1F5F9">
                    <div>
                        <span class="tag tag-primary" style="font-size:10.5px;text-transform:uppercase">{{ $log->tipe ?? 'sync' }}</span>
                        <span style="color:#475569;margin-left:6px">{{ $log->created_at?->format('d/m/Y H:i') ?? '-' }}</span>
                    </div>
                    <div style="font-size:12px;white-space:nowrap">
                        <b style="color:var(--ok)">{{ $log->berhasil }} OK</b>
                        @if(($log->gagal ?? 0) > 0)
                            &bull; <b style="color:var(--bad)">{{ $log->gagal }} gagal</b>
                        @endif
                    </div>
                </div>
            @empty
                <div style="padding:14px;border-radius:8px;background:#F8FAFC;border:1px dashed #CBD5E1;color:#64748B;margin-bottom:10px">
                    Belum ada riwayat sinkronisasi Dapodik untuk sekolah ini. Anda dapat menarik data via Bridge/WebService atau memulihkan arsip <code>.xsp</code>.
                </div>
            @endforelse

            @if(isset($aktivitasTerbaru) && $aktivitasTerbaru->isNotEmpty())
                <div style="margin-top:10px;font-size:11.5px;font-weight:700;color:#64748B;text-transform:uppercase">Aktivitas Terakhir</div>
                @foreach($aktivitasTerbaru->take(3) as $akt)
                    <div style="padding:5px 0;font-size:12px;color:#334155;display:flex;justify-content:space-between;gap:8px">
                        <span>{{ $akt->judul }}</span>
                        <span style="color:#94A3B8;white-space:nowrap">{{ $akt->created_at?->diffForHumans() }}</span>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>

@include('admin.partials.forum-pengumuman')

<script>
document.addEventListener('click', function (e) {
    const wrap = document.getElementById('quickActionWrap');
    const menu = document.getElementById('quickActionMenu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.remove('show');
    }
});

function salinPortalSekolah(btn) {
    const el = document.getElementById('adminPortalLoginUrl');
    if (!el || !navigator.clipboard) return;
    navigator.clipboard.writeText(el.textContent.trim()).then(function () {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check"></i> Tersalin';
        setTimeout(function () { btn.innerHTML = orig; }, 1800);
    });
}
</script>
@endsection
