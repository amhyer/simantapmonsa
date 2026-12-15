@extends('layouts.admin-with-tabs')

@section('title', 'Admin Dashboard - SIMANTAP')

@section('page_title', 'Dasbor Admin Sekolah')
@section('page_subtitle', $sekolahSettings ? $sekolahSettings->nama_sekolah : 'Kelola seluruh sistem')

@section('header_actions')
    <a href="{{ route('admin.dapodik.index') }}" class="btn btn-sm" style="background:#059669;border-color:#059669;color:#fff">
        <i class="fas fa-sync-alt"></i> Dapodik
    </a>
    <a href="{{ route('admin.backup.index') }}" class="btn btn-sm btn-ghost">
        <i class="fas fa-database"></i> Backup / Restore
    </a>
@endsection

@section('content')
    <style>
        :root {
            --navy: #065F46;
            --navy-light: #059669;
            --navy-dark: #064E3B;
        }
    </style>
    @include('admin.partials.platform-notifications-banner')

    @php
        $kunciGlobal = $kunciRaporGlobal ?? false;
        $dashAvail = \App\Services\Navigation\SchoolDataAvailabilityService::status();
    @endphp

    @if(!($dashAvail['has_any_data'] ?? false))
        <div class="card" style="margin-bottom:20px;border:1.5px solid #C7D7FE;background:linear-gradient(135deg,#EEF4FF,#F8FAFF)">
            <div class="card-body" style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
                <div style="flex:1;min-width:240px">
                    <div style="font-size:15px;font-weight:800;color:var(--navy);margin-bottom:4px">
                        <i class="fas fa-database" style="margin-right:6px;color:var(--gold)"></i>Data Sekolah Masih Kosong
                    </div>
                    <div style="font-size:13px;color:#475467;line-height:1.5">
                        Saat ini hanya akun Administrator yang aktif dan menu-menu tanpa data disembunyikan agar tampilan tetap ringkas. Silakan tarik atau impor data dari Dapodik — seluruh menu akademik, kelas, presensi, dan rapor akan muncul otomatis sesuai data yang terisi.
                    </div>
                </div>
                <a href="{{ route('admin.dapodik.index') }}" class="btn btn-primary btn-sm">
                    <i class="fas fa-sync-alt"></i> Tarik Data Dapodik
                </a>
            </div>
        </div>
    @else
    {{-- Banner Kontrol Akses Input Nilai Semester (ala e-Rapor SD 2025.1) --}}
    @include('admin.partials.checklist-rapor')
    <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 20px;border-radius:12px;margin-bottom:20px;flex-wrap:wrap;background:{{ $kunciGlobal ? 'var(--bad)' : 'linear-gradient(135deg,#065F46,#059669)' }};color:#fff;box-shadow:0 4px 12px rgba(0,0,0,0.08)">
        <div style="display:flex;align-items:center;gap:14px">
            <div style="width:42px;height:42px;border-radius:10px;background:rgba(255,255,255,0.18);display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0">
                <i class="fas {{ $kunciGlobal ? 'fa-lock' : 'fa-lock-open' }}"></i>
            </div>
            <div>
                <div style="font-size:15px;font-weight:800">
                    Status Input Nilai Rapor: {{ $kunciGlobal ? 'DITUTUP (TERKUNCI)' : 'DIBUKA (AKTIF)' }}
                </div>
                <div style="font-size:12.5px;opacity:.9">
                    Semester Aktif: <b>{{ $semesterAktif ? $semesterAktif->tahun_ajaran . ' ' . ucfirst($semesterAktif->nama_semester) : (semesterAktifLabel() ?? 'Berjalan') }}</b>
                    &bull; {{ $kunciGlobal ? 'Guru dan Wali Kelas sedang tidak dapat mengubah nilai rapor.' : 'Guru dan Wali Kelas dapat mengisi serta memperbarui nilai rapor.' }}
                </div>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.peta-kelas.toggle-kunci-semua') }}" style="margin:0">
            @csrf
            <button type="submit" class="btn btn-sm" style="background:#fff;color:{{ $kunciGlobal ? 'var(--bad)' : '#065F46' }};font-weight:700;border:none;padding:8px 16px;border-radius:8px;cursor:pointer;box-shadow:0 2px 6px rgba(0,0,0,0.15)">
                <i class="fas {{ $kunciGlobal ? 'fa-unlock' : 'fa-lock' }}" style="margin-right:6px"></i>
                {{ $kunciGlobal ? 'Buka Input Nilai' : 'Tutup Input Nilai' }}
            </button>
        </form>
    </div>
    @endif

    {{-- Top Stats --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px;margin-bottom:20px">
        <div class="stat-card primary">
            <i class="fas fa-user-graduate stat-icon"></i>
            <div class="stat-label">Total Siswa</div>
            <div class="stat-value">{{ formatAngka($siswa) }}</div>
            <div class="stat-change">{{ $siswaAktif }} aktif</div>
        </div>
        <div class="stat-card gold">
            <i class="fas fa-chalkboard-teacher stat-icon"></i>
            <div class="stat-label">Guru & PTK</div>
            <div class="stat-value">{{ formatAngka($ptk) }}</div>
            <div class="stat-change">{{ $guru }} akun guru aktif</div>
        </div>
        <div class="stat-card ok">
            <i class="fas fa-school stat-icon"></i>
            <div class="stat-label">Kelas / Rombel</div>
            <div class="stat-value">{{ formatAngka($rombel) }}</div>
            <div class="stat-change">dari Dapodik</div>
        </div>
        <div class="stat-card" style="border-left:4px solid #667085">
            <i class="fas fa-users stat-icon"></i>
            <div class="stat-label">Akun Pengguna</div>
            <div class="stat-value" style="color:#667085">{{ $totalUsers }}</div>
            <div class="stat-change">Termasuk admin</div>
        </div>
        <div class="stat-card ok">
            <i class="fas fa-signal stat-icon"></i>
            <div class="stat-label">Login 15 mnt terakhir</div>
            <div class="stat-value">{{ formatAngka($onlineCount) }}</div>
            <div class="stat-change">login 15 mnt terakhir</div>
        </div>
        <div class="stat-card gold">
            <i class="fas fa-calendar-days stat-icon"></i>
            <div class="stat-label">Pembelajaran</div>
            <div class="stat-value">{{ formatAngka($totalJadwal) }}</div>
            <div class="stat-change">jadwal dari Dapodik</div>
        </div>
    </div>

    {{-- Rincian Akun per Peran (5 kolom responsif) --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:20px">
        @foreach($peranBreakdown as $r)
            <div class="stat-card {{ $r['peran'] === 'guru' ? 'gold' : ($r['peran'] === 'siswa' ? 'ok' : 'primary') }}">
                <i class="fas fa-user stat-icon"></i>
                <div class="stat-label">{{ $r['peran'] === 'ortu' ? 'Orang Tua' : ($r['peran'] === 'kepsek' ? 'Kepsek' : ucfirst($r['peran'])) }}</div>
                <div class="stat-value">{{ formatAngka($r['total']) }}</div>
                <div class="stat-change">{{ formatAngka($r['aktif']) }} aktif</div>
            </div>
        @endforeach
    </div>

    {{-- Status Kerja Administrator (ala e-Rapor) --}}
    <div class="card" style="margin-bottom:20px">
        <div class="card-header">
            <h3><i class="fas fa-list-check" style="color:var(--navy)"></i> Status Kerja Administrator</h3>
            <span class="tag {{ $progresKerja >= 80 ? 'tag-ok' : ($progresKerja >= 50 ? 'tag-gold' : 'tag-mut') }}">{{ $progresKerja }}%</span>
        </div>
        <div class="card-body tight">
            <div style="font-size:12px;color:var(--muted);margin:0 16px 10px">Rincian Kerja Utama Administrator :</div>
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 14px;text-align:center;font-size:11.5px;color:#667085;width:50px">No</th>
                            <th style="padding:10px 14px;text-align:left;font-size:11.5px;color:#667085">Jenis Kegiatan Administrator</th>
                            <th style="padding:10px 14px;text-align:center;font-size:11.5px;color:#667085">Status Pekerjaan</th>
                            <th style="padding:10px 14px;text-align:left;font-size:11.5px;color:#667085;width:180px">Progress</th>
                            <th style="padding:10px 14px;text-align:center;font-size:11.5px;color:#667085;width:110px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                                @foreach($statusKerja as $i => $kerja)
                                    @php $pctKerja = (float) ($kerja['percent'] ?? ($kerja['done'] ? 100 : 0)); @endphp
                                    <tr>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $i + 1 }}</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">{{ $kerja['label'] }}</td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            @if($kerja['done'])
                                                <span class="tag tag-ok">Sudah dikerjakan</span>
                                            @else
                                                <span class="tag tag-mut">Belum dikerjakan</span>
                                            @endif
                                        </td>
                                        <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">
                                            <div style="background:#EEF2F6;border-radius:6px;height:16px;overflow:hidden">
                                                <div style="width:{{ $pctKerja }}%;background:{{ $pctKerja >= 100 ? 'var(--ok)' : ($pctKerja > 0 ? 'var(--gold)' : 'transparent') }};height:16px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff">{{ $pctKerja > 0 ? number_format($pctKerja, 2).'%' : '' }}</div>
                                            </div>
                                        </td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                    @if(!empty($kerja['route']) && \Illuminate\Support\Facades\Route::has($kerja['route']))
                                        <a href="{{ route($kerja['route']) }}" class="btn btn-sm {{ $kerja['done'] ? 'btn-ghost' : 'btn-primary' }}" style="padding:4px 10px;font-size:11.5px">
                                            {{ $kerja['done'] ? 'Tinjau' : 'Kerjakan' }}
                                        </a>
                                    @else
                                        <span style="color:#98A2B3;font-size:12px">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="margin:14px 16px 4px;font-size:12px;color:var(--muted)">Progres Kerja Utama Administrator :</div>
            <div style="margin:0 16px 16px;background:#EEF2F6;border-radius:8px;height:22px;overflow:hidden">
                <div style="width:{{ $progresKerja }}%;background:var(--gold);height:22px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff">{{ $progresKerja }}%</div>
            </div>
        </div>
    </div>

    {{-- Info Sekolah --}}
    @if($sekolahSettings)
        <div style="display:flex;align-items:center;gap:16px;padding:16px 20px;background:linear-gradient(135deg,#1F3864,#2d5a9e);border-radius:12px;margin-bottom:20px;color:#fff;flex-wrap:wrap">
            <div style="width:48px;height:48px;background:rgba(255,255,255,.15);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">
                <i class="fas fa-building-columns"></i>
            </div>
            <div style="flex:1;min-width:200px">
                <div style="font-size:18px;font-weight:800;letter-spacing:-.3px">{{ $sekolahSettings->nama_sekolah }}</div>
                <div style="font-size:13px;opacity:.85">{{ $sekolahSettings->npsn ? 'NPSN: '.$sekolahSettings->npsn : '' }} {{ $sekolahSettings->alamat ? '· '.$sekolahSettings->alamat : '' }}</div>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                @if($sekolahSettings->jenjang)
                    <span style="background:rgba(255,255,255,.15);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600">{{ $sekolahSettings->jenjang }}</span>
                @endif
                @if($sekolahSettings->akreditasi)
                    <span style="background:rgba(255,255,255,.15);padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600">Akreditasi {{ $sekolahSettings->akreditasi }}</span>
                @endif
                @if($semesterAktif)
                    <span style="background:#B8860B;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600">Semester {{ $semesterAktif->tahun_ajaran ?? $semesterAktif->semester_id }}</span>
                @endif
            </div>
        </div>
    @endif

    {{-- Dapodik Sync Status --}}
    <div class="card" style="margin-bottom:20px">
        <div class="card-header">
            <h3><i class="fas fa-arrows-rotate" style="color:var(--gold)"></i> Status Sinkronisasi Dapodik</h3>
            <a href="{{ route('admin.dapodik.index') }}" class="btn btn-sm btn-gold"><i class="fas fa-link"></i> Buka Import Dapodik</a>
        </div>
        <div class="card-body">
            @if($lastSync)
                <div class="grid grid-4" style="margin-bottom:16px">
                    <div class="stat-card ok">
                        <div class="stat-label">Siswa dari Dapodik</div>
                        <div class="stat-value" style="font-size:22px">{{ formatAngka($syncedSiswa) }}</div>
                        <div class="stat-change" style="font-size:11px;color:var(--muted)">dari {{ formatAngka($siswa) }} total</div>
                    </div>
                    <div class="stat-card gold">
                        <div class="stat-label">Guru dari Dapodik</div>
                        <div class="stat-value" style="font-size:22px">{{ formatAngka($ptk) }}</div>
                        <div class="stat-change" style="font-size:11px;color:var(--muted)">{{ $syncedGuru }} tersinkron Dapodik</div>
                    </div>
                    <div class="stat-card primary">
                        <div class="stat-label">Total PTK</div>
                        <div class="stat-value" style="font-size:22px">{{ formatAngka($ptk) }}</div>
                    </div>
                    <div class="stat-card" style="border-left:4px solid var(--navy)">
                        <div class="stat-label">Total Rombel</div>
                        <div class="stat-value" style="font-size:22px">{{ formatAngka($rombel) }}</div>
                    </div>
                </div>

                <div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:#E6F5F0;border-radius:8px;border-left:3px solid var(--ok);margin-bottom:12px">
                    <span style="width:8px;height:8px;border-radius:50%;background:var(--ok);flex-shrink:0"></span>
                    <span style="font-size:13px;color:#065F46">Terakhir sinkron: <b>{{ $lastSync->created_at->format('d M Y H:i') }}</b> — {{ $lastSync->total_data }} data | {{ $lastSync->berhasil }} berhasil | {{ $lastSync->diperbarui }} diperbarui | {{ $lastSync->gagal }} gagal</span>
                </div>

                @if($syncLogs->count() > 1)
                    <div style="font-size:12px;color:var(--muted);margin-top:8px">
                        <b>Riwayat 5 sync terakhir:</b>
                        @foreach($syncLogs as $log)
                            <div style="display:flex;align-items:center;gap:8px;padding:4px 0;border-bottom:1px solid #F2F4F7">
                                <span class="tag tag-primary" style="font-size:10px">{{ $log->tipe ?? 'semua' }}</span>
                                <span style="flex:1">{{ $log->created_at->format('d/m H:i') }}</span>
                                <span style="font-weight:600">{{ $log->berhasil }}</span>
                                <span style="color:var(--ok)">OK</span>
                                <span style="font-weight:600;color:var(--bad)">{{ $log->gagal }}</span>
                                <span style="color:var(--bad)">Gagal</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            @else
                <div style="display:flex;align-items:center;gap:12px;padding:16px;background:#FEF3E2;border-radius:10px;border:1px solid #F59E0B">
                    <i class="fas fa-exclamation-triangle" style="font-size:24px;color:#B54708"></i>
                    <div>
                        <div style="font-weight:700;color:#92400E">Belum ada sinkronisasi</div>
                        <div style="font-size:13px;color:#92400E">Gunakan menu Import Dapodik atau SIMANTAP Bridge untuk mengambil data dari Dapodik.</div>
                    </div>
                    <a href="{{ route('admin.dapodik.index') }}" class="btn btn-sm btn-gold" style="margin-left:auto"><i class="fas fa-link"></i> Atur Sekarang</a>
                </div>
            @endif
        </div>
    </div>

    <div class="grid grid-2" style="margin-bottom:20px">
        {{-- Konten Akademik --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-book" style="color:var(--navy)"></i> Ringkasan Konten</h3>
            </div>
            <div class="card-body tight">
                <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <tbody>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;display:flex;align-items:center;gap:10px">
                                <span style="width:32px;height:32px;background:#EEF2F9;color:var(--navy);border-radius:8px;display:flex;align-items:center;gap:0;justify-content:center"><i class="fas fa-book-open" style="font-size:14px"></i></span>
                                <div>
                                    <div style="font-weight:600;font-size:13px">Materi Pembelajaran</div>
                                    <div style="font-size:11px;color:var(--muted)">Upload oleh guru</div>
                                </div>
                            </td>
                            <td style="padding:12px 16px;text-align:right;font-weight:700;font-size:18px;color:var(--navy)">{{ formatAngka($totalMateri) }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;display:flex;align-items:center;gap:10px">
                                <span style="width:32px;height:32px;background:#FBF4E4;color:var(--gold);border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-clipboard-question" style="font-size:14px"></i></span>
                                <div>
                                    <div style="font-weight:600;font-size:13px">Kuis Online</div>
                                    <div style="font-size:11px;color:var(--muted)">Dibuat oleh guru</div>
                                </div>
                            </td>
                            <td style="padding:12px 16px;text-align:right;font-weight:700;font-size:18px;color:var(--gold)">{{ formatAngka($totalKuis) }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;display:flex;align-items:center;gap:10px">
                                <span style="width:32px;height:32px;background:#E6F5F0;color:var(--ok);border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-clipboard-check" style="font-size:14px"></i></span>
                                <div>
                                    <div style="font-weight:600;font-size:13px">Kehadiran</div>
                                    <div style="font-size:11px;color:var(--muted)">{{ $totalKehadiran > 0 ? round($totalHadir / $totalKehadiran * 100, 1).'%' : '0%' }} hadir</div>
                                </div>
                            </td>
                            <td style="padding:12px 16px;text-align:right;font-weight:700;font-size:18px;color:var(--ok)">{{ formatAngka($totalKehadiran) }}</td>
                        </tr>
                        <tr>
                            <td style="padding:12px 16px;display:flex;align-items:center;gap:10px">
                                <span style="width:32px;height:32px;background:#FEE9E7;color:var(--bad);border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-users-gear" style="font-size:14px"></i></span>
                                <div>
                                    <div style="font-weight:600;font-size:13px">Total Pengguna</div>
                                    <div style="font-size:11px;color:var(--muted)">{{ $guru }} guru · {{ $siswa }} siswa</div>
                                </div>
                            </td>
                            <td style="padding:12px 16px;text-align:right;font-weight:700;font-size:18px;color:#667085">{{ formatAngka($totalUsers) }}</td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        {{-- Aktivitas Terbaru (log aktivitas sistem) --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clock" style="color:var(--gold)"></i> Aktivitas Terbaru</h3>
                <a href="{{ route('admin.log.index') }}" class="btn btn-sm btn-ghost">Lihat Semua</a>
            </div>
            <div class="card-body tight">
                @if($aktivitasTerbaru->count())
                    @foreach($aktivitasTerbaru as $a)
                        <div style="display:flex;align-items:center;gap:10px;padding:10px 16px;border-bottom:1px solid #F2F4F7">
                            <span style="width:32px;height:32px;border-radius:50%;background:#EEF2F9;color:#4338CA;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0">{{ substr($a->nama_guru ?? '?', 0, 2) }}</span>
                            <div style="flex:1;min-width:0">
                                <div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $a->judul }}</div>
                                <div style="font-size:11px;color:var(--muted)">{{ $a->jenis }} · {{ $a->nama_guru ?? 'Sistem' }}</div>
                            </div>
                            <div style="text-align:right;flex-shrink:0">
                                <div style="font-size:12px;color:var(--muted)">{{ $a->created_at ? $a->created_at->diffForHumans() : '-' }}</div>
                            </div>
                        </div>
                    @endforeach
                @else
                    <div style="text-align:center;padding:30px;color:var(--muted)">
                        <div style="font-size:32px;margin-bottom:8px"><i class="fas fa-user-clock"></i></div>
                        <div style="font-size:13px">Belum ada aktivitas tercatat</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="grid grid-2" style="margin-bottom:20px">
        {{-- Backup & Antrean --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-database" style="color:var(--navy)"></i> Backup & Antrean</h3>
                <a href="{{ route('admin.backup.index') }}" class="btn btn-sm btn-ghost">Kelola</a>
            </div>
            <div class="card-body tight">
                <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <tbody>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;font-size:13px">File backup</td>
                            <td style="padding:12px 16px;text-align:right;font-weight:700">{{ $backupInfo['jumlah'] }} file · {{ $backupInfo['ukuran'] }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;font-size:13px">Backup terakhir</td>
                            <td style="padding:12px 16px;text-align:right;font-weight:600">{{ $backupInfo['terakhir'] ?? 'Belum ada' }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid #F2F4F7">
                            <td style="padding:12px 16px;font-size:13px">Antrean export</td>
                            <td style="padding:12px 16px;text-align:right">
                                @if($backupInfo['antre'] > 0)
                                    <span class="tag tag-warn">{{ $backupInfo['antre'] }} menunggu</span>
                                @else
                                    <span class="tag tag-ok">Kosong</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td style="padding:12px 16px;font-size:13px">Job gagal</td>
                            <td style="padding:12px 16px;text-align:right">
                                @if($backupInfo['gagal'] > 0)
                                    <span class="tag tag-bad">{{ $backupInfo['gagal'] }} gagal</span>
                                @else
                                    <span class="tag tag-ok">0</span>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        {{-- Kesehatan Sistem --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-heart-pulse" style="color:var(--ok)"></i> Kesehatan Sistem</h3>
            </div>
            <div class="card-body tight">
                <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <tbody>
                        @foreach($health as $h)
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:10px 16px;font-size:13px">{{ $h['label'] }}</td>
                                <td style="padding:10px 16px;text-align:right">
                                    <span class="tag {{ $h['ok'] === true ? 'tag-ok' : ($h['ok'] === false ? 'tag-bad' : 'tag-mut') }}">{{ $h['nilai'] }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-2" style="margin-bottom:20px">
        {{-- Progres Input Data (rekap kelengkapan guru aktif) --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clipboard-check" style="color:var(--navy)"></i> Progres Input Data</h3>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @php $ipPct = $rekapGuru['percent'] ?? 0; @endphp
                    <span class="tag {{ $ipPct >= 80 ? 'tag-ok' : ($ipPct >= 50 ? 'tag-gold' : 'tag-mut') }}">{{ $ipPct }}% rata-rata</span>
                    <span class="tag tag-primary">{{ $rekapGuru['total'] }} guru aktif</span>
                </div>
            </div>
            <div class="card-body tight" style="padding:16px">
                @foreach($rekapGuru['item'] as $item)
                    @php $persen = $rekapGuru['total'] > 0 ? round($item['done'] / $rekapGuru['total'] * 100) : 0; @endphp
                    <div style="display:flex;align-items:center;gap:10px;padding:6px 0">
                        <span style="flex:1;font-size:13px">{{ $item['label'] }}</span>
                        <div class="bar" style="flex:1"><span class="fill" style="width:{{ $persen }}%"></span></div>
                        <span style="width:72px;text-align:right;font-weight:700;font-size:13px">{{ $item['done'] }}/{{ $rekapGuru['total'] }}</span>
                    </div>
                @endforeach
                <div style="margin-top:8px">
                    <a href="{{ route('admin.penilaian.status') }}" class="btn btn-sm btn-ghost btn-block">Rincian per Guru</a>
                </div>
            </div>
        </div>

        {{-- Tren Pendaftaran --}}
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line" style="color:var(--gold)"></i> Pendaftar Baru</h3>
                <span class="tag tag-mut">6 minggu</span>
            </div>
            <div class="card-body tight" style="padding:16px">
                @foreach($trenPendaftaran as $t)
                    <div style="display:flex;align-items:center;gap:10px;padding:6px 0">
                        <span style="width:44px;font-size:12px;color:var(--muted)">{{ $t['label'] }}</span>
                        <div class="bar" style="flex:1"><span class="fill" style="width:{{ $trenMaks > 0 ? round($t['jumlah'] / $trenMaks * 100) : 0 }}%"></span></div>
                        <span style="width:36px;text-align:right;font-weight:700;font-size:13px">{{ $t['jumlah'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bolt" style="color:var(--gold)"></i> Aksi Cepat</h3>
        </div>
        <div class="card-body">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
                <a href="{{ route('admin.users.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#EEF2F9;border-radius:10px;border:1px solid transparent;text-decoration:none;color:var(--navy);transition:all .15s" onmouseover="this.style.borderColor='var(--navy)';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:var(--navy);color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-users"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Kelola Pengguna</div>
                        <div style="font-size:11px;color:var(--muted)">{{ $totalUsers }} akun</div>
                    </div>
                </a>
                <a href="{{ route('admin.peta-kelas.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#FBF4E4;border-radius:10px;border:1px solid transparent;text-decoration:none;color:#92400E;transition:all .15s" onmouseover="this.style.borderColor='var(--gold)';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:var(--gold);color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-school"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Peta Kelas</div>
                        <div style="font-size:11px;color:var(--muted)">{{ $kelas }} kelas</div>
                    </div>
                </a>
                <a href="{{ route('admin.dapodik.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#E6F5F0;border-radius:10px;border:1px solid transparent;text-decoration:none;color:#065F46;transition:all .15s" onmouseover="this.style.borderColor='var(--ok)';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:var(--ok);color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-arrows-rotate"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Import Dapodik</div>
                        <div style="font-size:11px;color:var(--muted)">{{ $lastSync ? 'Terakhir: '.$lastSync->created_at->diffForHumans() : 'Belum sync' }}</div>
                    </div>
                </a>
                <a href="{{ route('admin.sekolah.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#FEE9E7;border-radius:10px;border:1px solid transparent;text-decoration:none;color:var(--bad);transition:all .15s" onmouseover="this.style.borderColor='var(--bad)';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:var(--bad);color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-building-columns"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Identitas Sekolah</div>
                        <div style="font-size:11px;color:var(--muted)">{{ $sekolahSettings->npsn ?? 'Belum diatur' }}</div>
                    </div>
                </a>
                <a href="{{ route('admin.semester.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#F2F4F7;border-radius:10px;border:1px solid transparent;text-decoration:none;color:#667085;transition:all .15s" onmouseover="this.style.borderColor='#667085';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:#667085;color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-calendar-alt"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Semester</div>
                        <div style="font-size:11px;color:var(--muted)">{{ $semesterAktif ? 'Aktif: '.$semesterAktif->tahun_ajaran : 'Belum diatur' }}</div>
                    </div>
                </a>
                <a href="{{ route('admin.backup.index') }}" style="display:flex;align-items:center;gap:10px;padding:14px 16px;background:#FAFBFD;border-radius:10px;border:1px solid transparent;text-decoration:none;color:#667085;transition:all .15s" onmouseover="this.style.borderColor='#667085';this.style.transform='translateY(-1px)'" onmouseout="this.style.borderColor='transparent';this.style.transform='none'">
                    <span style="width:36px;height:36px;background:#667085;color:#fff;border-radius:8px;display:flex;align-items:center;justify-content:center"><i class="fas fa-database"></i></span>
                    <div>
                        <div style="font-weight:600;font-size:13px">Backup & Restore</div>
                        <div style="font-size:11px;color:var(--muted)">Data system</div>
                    </div>
                </a>
            </div>
        </div>
    </div>

{{-- E-Rapor Alignment Widget --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-header">
        <h3><i class="fas fa-link" style="margin-right:8px;color:var(--navy)"></i>E-Rapor Alignment Status</h3>
        <a href="{{ route('admin.referensi.alignment') }}" class="btn btn-ghost btn-sm">Detail</a>
    </div>
    <div class="card-body">
        @php
            $alignmentStats = app(App\Services\JadwalPelajaranResolver::class)->alignmentStats();
            $alignmentPersen = $alignmentStats['persen'] ?? 0;
            $alignmentColor = $alignmentPersen >= 90 ? '#059669' : ($alignmentPersen >= 70 ? '#D97706' : 'var(--bad)');
        @endphp
        <div class="grid grid-4" style="margin-bottom:16px">
            <div class="stat" style="text-align:center">
                <div class="value" style="font-size:24px">{{ $alignmentStats['total'] ?? 0 }}</div>
                <div class="label" style="font-size:11px">Total Nilai</div>
            </div>
            <div class="stat" style="text-align:center">
                <div class="value" style="font-size:24px;color:#059669">{{ $alignmentStats['matched'] ?? 0 }}</div>
                <div class="label" style="font-size:11px">Terpetakan</div>
            </div>
            <div class="stat" style="text-align:center">
                <div class="value" style="font-size:24px;color:var(--bad)">{{ $alignmentStats['unmatched'] ?? 0 }}</div>
                <div class="label" style="font-size:11px">Belum Terpetakan</div>
            </div>
            <div class="stat" style="text-align:center">
                <div class="value" style="font-size:24px;color:{{ $alignmentColor }}">{{ $alignmentPersen }}%</div>
                <div class="label" style="font-size:11px">Health</div>
            </div>
        </div>
        <div style="background:#F2F4F7;border-radius:8px;height:12px;overflow:hidden;margin-bottom:12px">
            <div style="height:100%;background:{{ $alignmentColor }};width:{{ $alignmentPersen }}%;border-radius:8px;transition:width .3s"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--muted)">
            <span>Target: minimal 90% untuk integrasi optimal</span>
            @if($alignmentPersen < 90)
                <a href="{{ route('admin.referensi.alignment') }}" style="color:var(--navy);font-weight:600">Perbaiki →</a>
            @else
                <span style="color:#059669;font-weight:600">✓ Baik</span>
            @endif
        </div>
    </div>
</div>

@include('admin.partials.forum-pengumuman')
@endsection

