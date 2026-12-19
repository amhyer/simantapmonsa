@extends('layouts.admin-with-tabs')

@section('title', 'Dashboard CBT - Admin')

@section('sidebar')
    @include('admin.partials.sidebar')
@endsection

@section('page_title', 'Dashboard CBT/Ujian')
@section('page_subtitle', 'Ringkasan bank soal, sesi ujian, dan pengerjaan siswa di sekolah Anda')

@section('header_actions')
    <a href="{{ route('admin.cbt.banks.index') }}" class="btn btn-secondary btn-sm">
        <i class="fas fa-database"></i> Bank Soal
    </a>
    <a href="{{ route('admin.cbt.sessions.create') }}" class="btn btn-gold btn-sm">
        <i class="fas fa-plus"></i> Buat Sesi Ujian
    </a>
@endsection

@section('content')
<div class="grid grid-4" style="margin-bottom:24px">
    <div class="stat-card primary">
        <i class="fas fa-database stat-icon"></i>
        <div class="stat-label">Bank Soal</div>
        <div class="stat-value">{{ number_format($stats['question_banks']) }}</div>
        <div class="stat-change up">{{ number_format($stats['questions']) }} soal tersusun</div>
    </div>

    <div class="stat-card ok">
        <i class="fas fa-calendar-check stat-icon"></i>
        <div class="stat-label">Total Sesi</div>
        <div class="stat-value">{{ number_format($stats['sessions']) }}</div>
        <div class="stat-change">{{ number_format($stats['draft_sessions']) }} masih draf</div>
    </div>

    <div class="stat-card warn">
        <i class="fas fa-play-circle stat-icon"></i>
        <div class="stat-label">Sesi Aktif</div>
        <div class="stat-value">{{ number_format($stats['active_sessions']) }}</div>
        <div class="stat-change">Dipublikasikan atau sedang berjalan</div>
    </div>

    <div class="stat-card bad">
        <i class="fas fa-user-check stat-icon"></i>
        <div class="stat-label">Siswa Terlibat</div>
        <div class="stat-value">{{ number_format($stats['students']) }}</div>
        <div class="stat-change">{{ number_format($stats['completed_attempts']) }} pengerjaan selesai</div>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:24px">
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-chart-pie" style="color:var(--navy);margin-right:8px"></i>Status Sesi Ujian</h3>
            <a href="{{ route('admin.cbt.sessions.index') }}" class="btn btn-secondary btn-sm">Lihat Semua</a>
        </div>
        <div class="card-body" style="display:flex;flex-direction:column;gap:16px">
            @php
                $statusConfig = [
                    'draft' => ['label' => 'Draf', 'class' => 'tag-secondary', 'fill' => ''],
                    'published' => ['label' => 'Dipublikasikan', 'class' => 'tag-warn', 'fill' => 'fill-warn'],
                    'running' => ['label' => 'Sedang Berjalan', 'class' => 'tag-ok', 'fill' => 'fill-ok'],
                    'completed' => ['label' => 'Selesai', 'class' => 'tag-primary', 'fill' => ''],
                ];
                $totalSessions = max(1, $stats['sessions']);
            @endphp

            @foreach($statusConfig as $status => $config)
                @php
                    $count = $stats['status_counts'][$status];
                    $percentage = round(($count / $totalSessions) * 100);
                @endphp
                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
                        <span class="tag {{ $config['class'] }}">{{ $config['label'] }}</span>
                        <strong>{{ number_format($count) }} <small style="color:var(--muted);font-weight:400">({{ $percentage }}%)</small></strong>
                    </div>
                    <div class="bar">
                        <span class="fill {{ $config['fill'] }}" style="width:{{ $percentage }}%"></span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-chart-line" style="color:var(--navy);margin-right:8px"></i>Ringkasan Hasil</h3>
            <span class="tag tag-secondary">CBT Sekolah</span>
        </div>
        <div class="card-body">
            <div class="grid grid-2" style="gap:16px">
                <div class="stat-card primary">
                    <div class="stat-label">Rata-rata Nilai</div>
                    <div class="stat-value">{{ number_format($stats['average_score'], 1, ',', '.') }}</div>
                    <div class="stat-change">Dari pengerjaan yang sudah dinilai</div>
                </div>
                <div class="stat-card ok">
                    <div class="stat-label">Ketuntasan</div>
                    <div class="stat-value">{{ number_format($stats['pass_rate'], 1, ',', '.') }}%</div>
                    <div class="stat-change">Nilai minimal 70</div>
                </div>
            </div>
            <p style="font-size:12px;color:var(--muted);margin:16px 0 0">
                Ringkasan nilai dihitung dari pengerjaan yang sudah dikumpulkan dan memiliki nilai.
            </p>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:24px">
    <div class="card-header">
        <h3><i class="fas fa-clock-rotate-left" style="color:var(--navy);margin-right:8px"></i>Sesi Ujian Terbaru</h3>
        <a href="{{ route('admin.cbt.sessions.index') }}" class="btn btn-secondary btn-sm">Semua Sesi</a>
    </div>
    <div class="card-body tight">
        @if($recentSessions->isEmpty())
            <div class="empty-state" style="padding:32px 20px">
                <div class="icon">🗓️</div>
                <h4>Belum Ada Sesi Ujian</h4>
                <p>Mulai dengan menyiapkan bank soal, lalu buat sesi CBT untuk kelas Anda.</p>
                <a href="{{ route('admin.cbt.banks.create') }}" class="btn btn-primary btn-sm" style="margin-top:8px">
                    <i class="fas fa-plus"></i> Siapkan Bank Soal
                </a>
            </div>
        @else
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Ujian & Guru</th>
                            <th>Kelas</th>
                            <th>Status</th>
                            <th>Jadwal</th>
                            <th>Peserta</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentSessions as $session)
                            @php
                                $style = $statusConfig[$session->status] ?? ['label' => ucfirst($session->status), 'class' => 'tag-secondary'];
                            @endphp
                            <tr>
                                <td>
                                    <div style="font-weight:700">
                                        <a href="{{ route('admin.cbt.sessions.show', $session) }}" style="color:var(--navy);text-decoration:none">
                                            {{ $session->title }}
                                        </a>
                                    </div>
                                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px">
                                        {{ $session->guru->nama_lengkap ?? 'Guru belum ditentukan' }} · {{ $session->bank->title ?? 'Tanpa bank soal' }}
                                    </div>
                                </td>
                                <td><span class="tag tag-primary">{{ $session->kelas ?: '—' }}</span></td>
                                <td><span class="tag {{ $style['class'] }}">{{ $style['label'] }}</span></td>
                                <td style="font-size:12px">
                                    <div>{{ $session->opens_at?->format('d/m/Y H:i') ?? '—' }}</div>
                                    <small style="color:var(--muted)">s/d {{ $session->closes_at?->format('d/m/Y H:i') ?? '—' }}</small>
                                </td>
                                <td>
                                    <strong>{{ number_format($session->results_count) }}</strong>
                                    <small style="color:var(--muted)">/ {{ count($session->participant_ids ?? []) }}</small>
                                </td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.cbt.sessions.show', $session) }}" class="btn btn-primary btn-sm" title="Kelola sesi">
                                        <i class="fas fa-arrow-right"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-layer-group" style="color:var(--navy);margin-right:8px"></i>Bank Soal Terbaru</h3>
        <a href="{{ route('admin.cbt.banks.index') }}" class="btn btn-secondary btn-sm">Semua Bank Soal</a>
    </div>
    <div class="card-body tight">
        @if($recentBanks->isEmpty())
            <div class="empty-state" style="padding:28px 20px">
                <div class="icon">📚</div>
                <h4>Belum Ada Bank Soal</h4>
                <p>Bank soal yang dibuat guru akan muncul di sini.</p>
            </div>
        @else
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Nama Bank</th>
                            <th>Mata Pelajaran</th>
                            <th>Guru Pengampu</th>
                            <th>Soal</th>
                            <th>Sesi</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentBanks as $bank)
                            <tr>
                                <td style="font-weight:700">{{ $bank->title }}</td>
                                <td>{{ $bank->subject }}</td>
                                <td>{{ $bank->guru->nama_lengkap ?? '—' }}</td>
                                <td>{{ number_format($bank->questions_count) }}</td>
                                <td>{{ number_format($bank->sessions_count) }}</td>
                                <td style="text-align:right">
                                    <a href="{{ route('admin.cbt.banks.show', $bank) }}" class="btn btn-secondary btn-sm" title="Lihat bank soal">
                                        <i class="fas fa-arrow-right"></i>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
