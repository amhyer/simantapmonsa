@extends('layouts.app')

@section('title', 'Dashboard Kepala Sekolah - SIMANTAP')

@section('sidebar')
    @include('kepsek.partials.sidebar')
@endsection

@section('page_title', 'Dashboard Kepala Sekolah')
@section('page_subtitle', 'Monitoring aktivitas sekolah secara real-time')

@section('content')
<div class="grid grid-4" style="margin-bottom:16px">
    <div class="stat-card primary"><div class="stat-value">{{ formatAngka($stats['total_siswa']) }}</div><div class="stat-label">Total Siswa</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $stats['total_guru'] }}</div><div class="stat-label">Total Guru</div></div>
    <div class="stat-card {{ $predikatSekolah['kelas'] }}"><div class="stat-value">{{ formatAngka($rataNilai, 1) }}</div><div class="stat-label">Rata-rata Nilai</div></div>
    <div class="stat-card ok"><div class="stat-value">{{ $persenHadir }}%</div><div class="stat-label">Kehadiran Rata-rata</div></div>
</div>

<div class="card" style="margin-bottom:16px;background:linear-gradient(135deg, #0F172A 0%, #1E293B 100%);color:#fff;border-radius:12px;padding:16px 20px">
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div style="display:flex;align-items:center;gap:14px">
            <div style="width:44px;height:44px;border-radius:10px;background:rgba(255,255,255,0.1);display:flex;align-items:center;justify-content:center;font-size:20px">
                <i class="fas fa-calendar-check" style="color:#38BDF8"></i>
            </div>
            <div>
                <div style="font-size:12px;color:#94A3B8;text-transform:uppercase;letter-spacing:0.5px">Presensi Eksekutif Hari Ini — {{ now()->translatedFormat('l, d F Y') }}</div>
                <div style="font-size:16px;font-weight:700;color:#F8FAFC">Monitoring Kehadiran Siswa & Pegawai Real-time</div>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
            <div style="background:rgba(255,255,255,0.06);padding:8px 14px;border-radius:8px;border:1px solid rgba(255,255,255,0.1)">
                <div style="font-size:11px;color:#94A3B8">Siswa Hadir</div>
                <div style="font-size:16px;font-weight:800;color:#38BDF8">{{ $presensiHariIni['siswa_hadir'] }} <span style="font-size:12px;font-weight:400;color:#94A3B8">/ {{ $presensiHariIni['total_siswa'] }} ({{ $presensiHariIni['persen_siswa'] }}%)</span></div>
            </div>
            <div style="background:rgba(255,255,255,0.06);padding:8px 14px;border-radius:8px;border:1px solid rgba(255,255,255,0.1)">
                <div style="font-size:11px;color:#94A3B8">Pegawai / Guru Masuk</div>
                <div style="font-size:16px;font-weight:800;color:#34D399">{{ $presensiHariIni['pegawai_hadir'] }} <span style="font-size:12px;font-weight:400;color:#94A3B8">/ {{ $presensiHariIni['total_guru'] }}</span></div>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:16px">
    <div class="card" style="border-left:4px solid #D97706">
        <div class="card-header">
            <h3><i class="fas fa-award" style="color:#D97706;margin-right:8px"></i>Kesiapan TKA Sekolah</h3>
            <span class="tag tag-{{ ($tkaSekolah['persen_siap'] ?? 0) >= 70 ? 'ok' : 'warn' }}">{{ $tkaSekolah['persen_siap'] ?? 0 }}% Siap</span>
        </div>
        <div class="card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
                <div>
                    @php $tkaMaxScale = ($tkaSekolah['rata_rata'] ?? 0) > 4 ? '100' : '4.00'; @endphp
                    <div style="font-size:24px;font-weight:800;color:#D97706">{{ formatAngka($tkaSekolah['rata_rata'] ?? 0, 2) }} <span style="font-size:13px;color:var(--muted);font-weight:400">/ {{ $tkaMaxScale }}</span></div>
                    <div style="font-size:12px;color:var(--muted)">Rata-rata Skor Dimensi Sekolah</div>
                </div>
                <div style="text-align:right">
                    <span style="font-size:13px;font-weight:700;color:#059669">{{ $tkaSekolah['siap'] ?? 0 }} observasi siap</span>
                    <div style="font-size:11px;color:var(--muted)">dari {{ $tkaSekolah['total'] ?? 0 }} data</div>
                </div>
            </div>
            <div style="background:#F2F4F7;border-radius:6px;height:8px;overflow:hidden">
                <div style="height:100%;background:#059669;width:{{ $tkaSekolah['persen_siap'] ?? 0 }}%"></div>
            </div>
        </div>
    </div>

    <div class="card" style="border-left:4px solid #2563EB">
        <div class="card-header">
            <h3><i class="fas fa-laptop-code" style="color:#2563EB;margin-right:8px"></i>Status CBT &amp; Tryout Sekolah</h3>
            <span class="tag tag-primary">{{ $cbtRingkasan['ongoing'] ?? $cbtRingkasan['sesi_aktif'] ?? 0 }} Sesi Aktif</span>
        </div>
        <div class="card-body">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                <div>
                    <div style="font-size:24px;font-weight:800;color:#2563EB">{{ $cbtRingkasan['total_participants'] ?? $cbtRingkasan['total_peserta'] ?? 0 }}</div>
                    <div style="font-size:12px;color:var(--muted)">Total Percobaan Ujian</div>
                </div>
                <div>
                    <div style="font-size:24px;font-weight:800;color:#059669">{{ formatAngka($cbtRingkasan['avg_score'] ?? $cbtRingkasan['rata_rata'] ?? 0, 1) }}</div>
                    <div style="font-size:12px;color:var(--muted)">Rata-rata Skor Ujian</div>
                </div>
                <div>
                    <span class="tag tag-ok">{{ formatAngka($cbtRingkasan['pass_rate'] ?? $cbtRingkasan['tingkat_kelulusan'] ?? 0, 1) }}% Lulus KKM</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:16px">
    <div class="card">
        <div class="card-header"><h3>📊 Aktivitas Guru 7 Hari</h3></div>
        <div class="card-body">
            <div style="height:280px"><canvas role="img" aria-label="Aktivitas guru tujuh hari terakhir" id="chartAktivitas"></canvas></div>
            <details>
                <summary>Rincian aktivitas guru</summary>
                <div class="table-wrapper">
                    <table data-no-search>
                        <thead><tr><th scope="col">Hari</th><th scope="col">Nilai input</th><th scope="col">Materi</th><th scope="col">Kuis</th></tr></thead>
                        <tbody>
                            @forelse($aktivitasGuru as $day)
                                <tr><th scope="row">{{ $day['label'] }}</th><td>{{ $day['nilai_input'] }}</td><td>{{ $day['materi'] }}</td><td>{{ $day['kuis'] }}</td></tr>
                            @empty
                                <tr><td colspan="4">Belum ada aktivitas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>🎯 Distribusi Predikat</h3></div>
        <div class="card-body">
            @php
                $totalPredikat = ($distribusiPredikat['A'] ?? 0) + ($distribusiPredikat['B'] ?? 0) + ($distribusiPredikat['C'] ?? 0) + ($distribusiPredikat['D'] ?? 0);
            @endphp
            @if($totalPredikat > 0)
                <div style="height:280px"><canvas role="img" aria-label="Distribusi predikat A {{ $distribusiPredikat['A'] }}, B {{ $distribusiPredikat['B'] }}, C {{ $distribusiPredikat['C'] }}, D {{ $distribusiPredikat['D'] }}" id="chartPredikat"></canvas></div>
            @else
                <div style="height:280px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:var(--muted);gap:10px">
                    <canvas id="chartPredikat" style="display:none"></canvas>
                    <div style="width:52px;height:52px;border-radius:50%;background:#F2F4F7;display:flex;align-items:center;justify-content:center;font-size:22px">🎯</div>
                    <div>
                        <div style="font-weight:700;font-size:14px;color:var(--text)">Belum Ada Nilai e-Rapor</div>
                        <div style="font-size:12px;color:var(--muted);margin-top:2px">Distribusi predikat A, B, C, dan D akan tampil otomatis setelah guru menginput nilai akhir.</div>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:center;margin-top:4px">
                        <span class="tag tag-ok">A · Sangat Baik: 0</span>
                        <span class="tag tag-primary">B · Baik: 0</span>
                        <span class="tag tag-gold">C · Cukup: 0</span>
                        <span class="tag tag-bad">D · Perlu Bimbingan: 0</span>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:16px">
    <div class="card-header"><h3>👨‍👩‍👧 Partisipasi Orang Tua</h3><span class="tag tag-{{ $partisipasiOrtu >= 70 ? 'ok' : ($partisipasiOrtu >= 40 ? 'warn' : 'bad') }}">{{ $partisipasiOrtu }}%</span></div>
    <div class="card-body">
        <div style="background:#F2F4F7;border-radius:8px;height:14px;overflow:hidden"><div style="height:100%;background:{{ $partisipasiOrtu >= 70 ? '#059669' : ($partisipasiOrtu >= 40 ? '#D97706' : 'var(--bad)') }};width:{{ $partisipasiOrtu }}%;border-radius:8px"></div></div>
        <div style="margin-top:12px;display:flex;justify-content:space-between;font-size:13px">
            <span><b>{{ $stats['total_orang_tua'] }}</b> akun orang tua</span>
            <span><b>{{ round($stats['total_siswa'] * $partisipasiOrtu / 100) }}</b> dari {{ $stats['total_siswa'] }} siswa dilaporkan</span>
        </div>
    </div>
</div>

<div class="grid grid-2" style="margin-bottom:16px">
    <div class="card">
        <div class="card-header"><h3>🏆 Top 5 Guru Aktif</h3></div>
        <div class="card-body tight">
            @if($topGuru->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC"><th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Guru</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Nilai</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Materi</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Kuis</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Siswa</th></tr></thead>
                        <tbody>
                            @foreach($topGuru as $item)
                                <tr style="border-bottom:1px solid #F2F4F7">
                                    <td style="padding:8px 12px"><div style="display:flex;align-items:center;gap:8px"><span style="width:28px;height:28px;border-radius:50%;background:#EEF2FF;color:#4338CA;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700">{{ substr($item['guru']->nama_lengkap, 0, 2) }}</span><div><div style="font-weight:600;font-size:12px">{{ $item['guru']->nama_lengkap }}</div><div style="font-size:11px;color:#667085">{{ $item['guru']->kelas_mata_pelajaran ?? '-' }}</div></div></div></td>
                                    <td style="padding:8px 12px;text-align:center"><span style="background:#D1FAE5;color:#065F46;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $item['total_nilai'] }}</span></td>
                                    <td style="padding:8px 12px;text-align:center"><span style="background:#DBEAFE;color:#1E40AF;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $item['total_materi'] }}</span></td>
                                    <td style="padding:8px 12px;text-align:center"><span style="background:#FEF3C7;color:#92400E;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $item['total_kuis'] }}</span></td>
                                    <td style="padding:8px 12px;text-align:center;font-weight:700">{{ $item['total_siswa'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div style="text-align:center;padding:30px;color:#888">Belum ada aktivitas guru</div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>🏫 Ringkasan Per Kelas</h3></div>
        <div class="card-body tight">
            @if($perKelas->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead><tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC"><th style="padding:10px 12px;text-align:left;font-size:10px;text-transform:uppercase;color:#667085">Kelas</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Siswa</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Rata Nilai</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Hadir</th><th style="padding:10px 12px;text-align:center;font-size:10px;text-transform:uppercase;color:#667085">Partisipasi</th></tr></thead>
                        <tbody>
                            @foreach($perKelas as $k)
                                <tr style="border-bottom:1px solid #F2F4F7">
                                    <td style="padding:8px 12px;font-weight:600">{{ $k['kelas'] }}</td>
                                    <td style="padding:8px 12px;text-align:center">{{ $k['jumlah'] }}</td>
                                    <td style="padding:8px 12px;text-align:center"><span style="background:{{ $k['rata_nilai'] >= 80 ? '#D1FAE5' : ($k['rata_nilai'] >= 70 ? '#FEF3C7' : '#FEE2E2') }};color:{{ $k['rata_nilai'] >= 80 ? '#065F46' : ($k['rata_nilai'] >= 70 ? '#92400E' : 'var(--bad)') }};padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $k['rata_nilai'] }}</span></td>
                                    <td style="padding:8px 12px;text-align:center">{{ $k['persen_hadir'] }}%</td>
                                    <td style="padding:8px 12px;text-align:center"><span style="background:{{ $k['partisipasi_ortu'] >= 70 ? '#D1FAE5' : ($k['partisipasi_ortu'] >= 40 ? '#FEF3C7' : '#FEE2E2') }};color:{{ $k['partisipasi_ortu'] >= 70 ? '#065F46' : ($k['partisipasi_ortu'] >= 40 ? '#92400E' : 'var(--bad)') }};padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600">{{ $k['partisipasi_ortu'] }}%</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div style="text-align:center;padding:30px;color:#888">Belum ada data kelas</div>
            @endif
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <a href="{{ route('kepsek.rekap.index') }}" class="btn btn-sm" style="background:#1F3864;color:#fff">📊 Rekap Lengkap</a>
            <a href="{{ route('kepsek.hasil-belajar.index') }}" class="btn btn-ghost btn-sm">🎓 Hasil Belajar</a>
            <a href="{{ route('kepsek.pantau.index') }}" class="btn btn-ghost btn-sm">📡 Pantau Aktivitas</a>
            <a href="{{ route('kepsek.peta-kelas.index') }}" class="btn btn-ghost btn-sm">🏫 Peta Kelas</a>
        </div>
    </div>
</div>


@if(config('simantap.cbt_enabled', false))
{{-- CBT Analytics Section (kartu disembunyikan selama modul CBT mati) --}}
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:var(--navy)"></i>Analisis CBT Sekolah</h3>
    </div>
    <div class="card-body">
        @php
            $cbtTotalSessions = $cbtRingkasan['total_sessions'] ?? 0;
            $cbtOngoing = $cbtRingkasan['ongoing'] ?? 0;
            $cbtCompleted = $cbtRingkasan['completed'] ?? 0;
            $cbtTotalParticipants = $cbtRingkasan['total_participants'] ?? 0;
            $cbtAvgScore = $cbtRingkasan['avg_score'] ?? 0;
            $cbtPassRate = $cbtRingkasan['pass_rate'] ?? 0;
        @endphp
        <div class="grid grid-5" style="margin-bottom:16px">
            <div class="stat" style="text-align:center;padding:12px;background:#F8F6FC;border-radius:8px">
                <div class="value" style="font-size:24px;color:var(--navy)">{{ $cbtTotalSessions }}</div>
                <div class="label" style="font-size:11px">Total Sesi</div>
            </div>
            <div class="stat" style="text-align:center;padding:12px;background:#FEF3C7;border-radius:8px">
                <div class="value" style="font-size:24px;color:#92400E">{{ $cbtOngoing }}</div>
                <div class="label" style="font-size:11px">Sedang Berlangsung</div>
            </div>
            <div class="stat" style="text-align:center;padding:12px;background:#D1FAE5;border-radius:8px">
                <div class="value" style="font-size:24px;color:#065F46">{{ $cbtCompleted }}</div>
                <div class="label" style="font-size:11px">Selesai</div>
            </div>
            <div class="stat" style="text-align:center;padding:12px;background:#DBEAFE;border-radius:8px">
                <div class="value" style="font-size:24px;color:#1E40AF">{{ $cbtTotalParticipants }}</div>
                <div class="label" style="font-size:11px">Peserta</div>
            </div>
            <div class="stat" style="text-align:center;padding:12px;background:#EEF2FF;border-radius:8px">
                <div class="value" style="font-size:24px;color:#4338CA">{{ formatAngka($cbtAvgScore, 1) }}</div>
                <div class="label" style="font-size:11px">Rata-rata Nilai</div>
            </div>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center">
            <div>
                <span style="font-size:12px;color:var(--muted)">Tingkat Kelulusan:</span>
                <span class="tag tag-{{ $cbtPassRate >= 80 ? 'ok' : ($cbtPassRate >= 60 ? 'warn' : 'bad') }}">{{ formatAngka($cbtPassRate, 1) }}%</span>
            </div>
            <div style="display:flex;gap:8px">
                {{-- Sebelumnya menaut ke admin.cbt.sessions.index (khusus admin) sehingga
                     kepala sekolah selalu mendapat 403. Arahkan ke analisis yang bisa
                     diakses peran kepsek. --}}
                <a href="{{ route('kepsek.hasil-belajar.index') }}" class="btn btn-ghost btn-sm">Lihat Analisis Nilai</a>
            </div>
        </div>
    </div>
@endif
</div>
@push('scripts')
@vite('resources/js/charts.js')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctxAktivitas = document.getElementById('chartAktivitas').getContext('2d');
    new Chart(ctxAktivitas, {
        type: 'line',
        data: {
            labels: @json(array_column($aktivitasGuru, 'label')),
            datasets: [{
                label: 'Nilai Input', data: @json(array_column($aktivitasGuru, 'nilai_input')),
                borderColor: '#1F3864', backgroundColor: 'rgba(31,56,100,0.1)', fill: true, tension: 0.35, borderWidth: 2.5,
            }, {
                label: 'Materi', data: @json(array_column($aktivitasGuru, 'materi')),
                borderColor: '#B8860B', backgroundColor: 'rgba(184,134,11,0.1)', fill: true, tension: 0.35, borderWidth: 2.5,
            }, {
                label: 'Kuis', data: @json(array_column($aktivitasGuru, 'kuis')),
                borderColor: '#059669', backgroundColor: 'rgba(5,150,105,0.1)', fill: true, tension: 0.35, borderWidth: 2.5,
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 12 } } }, scales: { y: { beginAtZero: true, grid: { color: '#EDF0F5' } }, x: { grid: { display: false } } } }
    });

    const ctxPredikat = document.getElementById('chartPredikat').getContext('2d');
    new Chart(ctxPredikat, {
        type: 'doughnut',
        data: {
            labels: ['A · Sangat Baik', 'B · Baik', 'C · Cukup', 'D · Perlu Bimbingan'],
            datasets: [{ data: [{{ $distribusiPredikat['A'] }}, {{ $distribusiPredikat['B'] }}, {{ $distribusiPredikat['C'] }}, {{ $distribusiPredikat['D'] }}], backgroundColor: ['#059669', '#1F3864', '#B8860B', getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()], borderWidth: 2, borderColor: '#fff' }]
        },
        options: { responsive: true, maintainAspectRatio: false, cutout: '58%', plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 12 } } } }
    });
});
</script>
@endpush
@endsection

