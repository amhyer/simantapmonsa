@extends('layouts.app')

@section('title', 'Dashboard Guru - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Dasbor Guru')
@section('page_subtitle', auth()->user()->kelas_mata_pelajaran ?? 'Belum diatur')

@section('header_actions')
    <a href="{{ route('guru.laporan.index') }}" class="btn btn-ghost btn-sm">
        <i class="fas fa-print"></i> Cetak Laporan
    </a>
@endsection

@section('content')
    @if($totalGuruSiswa > 0 && $syncedSiswa > 0)
        <div class="guru-banner-info">
            <i class="fas fa-link" style="color:var(--navy)"></i>
            <span>{{ $syncedSiswa }} dari {{ $totalGuruSiswa }} siswa Anda bersumber dari <b>Dapodik Bridge</b></span>
        </div>
    @elseif($totalGuruSiswa == 0)
        <div class="note note-gold" style="margin-bottom:16px">
            <b>Belum ada siswa.</b> Data siswa akan masuk setelah admin melakukan sinkronisasi dari Dapodik melalui SIMANTAP Bridge.
        </div>
    @endif

    @if(!$kkmDiatur)
        <div class="note note-warn" style="margin-bottom:16px">
            <b><i class="fas fa-exclamation-triangle"></i> KKM belum diatur</b> — memakai nilai bawaan {{ getKKM(auth()->id()) }} untuk semua perhitungan.
            <a href="{{ route('guru.pengaturan.index') }}" style="font-weight:700">Atur KKM sekarang →</a>
        </div>
    @endif

    <div class="grid grid-4" style="margin-bottom:20px">
        <div class="stat-card primary">
            <i class="fas fa-users stat-icon"></i>
            <div class="stat-label">Siswa aktif</div>
            <div class="stat-value">{{ $ringkasan['jumlah'] }}</div>
            <div class="stat-change">terdaftar di kelas</div>
        </div>
        <div class="stat-card gold">
            <i class="fas fa-chart-line stat-icon"></i>
            <div class="stat-label">Rata-rata kelas</div>
            <div class="stat-value">{{ formatAngka($ringkasan['rata_rata'], 1) }}</div>
            <div class="stat-change">KKM {{ getKKM(auth()->id()) }} · tertinggi {{ formatAngka($ringkasan['tertinggi'], 1) }}</div>
        </div>
        <div class="stat-card {{ $ringkasan['belum'] ? 'bad' : 'ok' }}">
            <i class="fas fa-check-circle stat-icon"></i>
            <div class="stat-label">Ketuntasan</div>
            <div class="stat-value">{{ $ringkasan['jumlah'] ? round($ringkasan['tuntas'] / $ringkasan['jumlah'] * 100) : 0 }}%</div>
            <div class="stat-change">{{ $ringkasan['tuntas'] }} tuntas · {{ $ringkasan['belum'] }} belum @if($ringkasan['belum_dinilai']) · {{ $ringkasan['belum_dinilai'] }} belum dinilai @endif</div>
        </div>
        <div class="stat-card ok">
            <i class="fas fa-calendar-check stat-icon"></i>
            <div class="stat-label">Kehadiran</div>
            <div class="stat-value">{{ formatAngka($ringkasan['kehadiran'], 1) }}%</div>
            <div class="stat-change">rata-rata seluruh siswa</div>
        </div>
    </div>

    <div class="guru-dash-workspace">
        {{-- Kolom utama (kiri): Status Kerja, Grafik, Intervensi Siswa, Materi & Kuis, CBT --}}
        <div class="guru-dash-main">
            @if(isset($statusKerjaGuru))
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 style="margin:0"><i class="fas fa-list-check" style="margin-right:8px;color:var(--navy)"></i>Status Kerja Guru dan Wali Kelas</h3>
                            @if(isset($bebanMengajar))
                                <small style="color:var(--muted)">
                                    Rombel: <b>{{ $bebanMengajar['rombel'] }}</b> &bull;
                                    Siswa: <b>{{ $bebanMengajar['siswa'] }}</b> &bull;
                                    Mapel: <b>{{ $bebanMengajar['mapel'] }}</b> &bull;
                                    Pembelajaran: <b>{{ $bebanMengajar['pembelajaran'] }}</b> &bull;
                                    Ekskul: <b>{{ $bebanMengajar['ekskul'] }}</b>
                                </small>
                            @endif
                        </div>
                        <span class="tag {{ ($progresKerjaGuru ?? 0) >= 80 ? 'tag-ok' : (($progresKerjaGuru ?? 0) >= 50 ? 'tag-gold' : 'tag-mut') }}">{{ formatAngka($progresKerjaGuru ?? 0, 2) }}%</span>
                    </div>
                    <div class="card-body tight">
                        <div class="table-wrapper" role="region" aria-label="Status Kerja Guru dan Wali Kelas" tabindex="0">
                            <table style="width:100%;border-collapse:collapse">
                                <thead>
                                    <tr>
                                        <th style="text-align:center;width:50px">No</th>
                                        <th style="text-align:left">Rincian Kegiatan Guru &amp; Wali Kelas</th>
                                        <th style="text-align:center;width:130px">Status</th>
                                        <th style="text-align:left;width:190px">Capaian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($statusKerjaGuru as $idx => $item)
                                        @php $pct = (float) ($item['persen'] ?? 0); @endphp
                                        <tr>
                                            <td style="text-align:center">{{ $idx + 1 }}</td>
                                            <td>
                                                @if(!empty($item['route']) && \Illuminate\Support\Facades\Route::has($item['route']))
                                                    <a href="{{ route($item['route']) }}" class="guru-status-link">
                                                        <span>{{ $item['label'] }}</span>
                                                        <i class="fas fa-arrow-right guru-status-arrow" aria-hidden="true"></i>
                                                    </a>
                                                @else
                                                    <span style="font-weight:600">{{ $item['label'] }}</span>
                                                @endif
                                            </td>
                                            <td style="text-align:center">
                                                @if($pct >= 100)
                                                    <span class="tag tag-ok">Tuntas</span>
                                                @elseif($pct > 0)
                                                    <span class="tag tag-gold">Berjalan</span>
                                                @else
                                                    <span class="tag tag-mut">Belum diisi</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div style="display:flex;align-items:center;gap:8px">
                                                    <div style="flex:1;background:var(--surface-muted);border-radius:6px;height:12px;overflow:hidden">
                                                        <div style="width:{{ min(100, $pct) }}%;background:{{ $pct >= 80 ? 'var(--ok)' : ($pct > 0 ? 'var(--gold)' : 'transparent') }};height:12px;border-radius:6px"></div>
                                                    </div>
                                                    <span style="font-size:11.5px;font-weight:700;min-width:42px;text-align:right">{{ formatAngka($pct, 0) }}%</span>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="grid grid-2">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-chart-line" style="margin-right:8px;color:var(--navy)"></i>Perkembangan Rata-rata Kelas</h3>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="chartTren"></canvas>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-chart-pie" style="margin-right:8px;color:var(--gold)"></i>Sebaran Predikat</h3>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="chartPredikat"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-2">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-exclamation-triangle" style="margin-right:8px;color:var(--bad)"></i>Perlu Pendampingan</h3>
                        <span class="tag {{ count($perluPendampingan) ? 'tag-bad' : 'tag-ok' }}">{{ count($perluPendampingan) }} siswa</span>
                    </div>
                    <div class="card-body tight">
                        @if(count($perluPendampingan))
                            <div class="table-wrapper" role="region" aria-label="Siswa Perlu Pendampingan" tabindex="0">
                                <table class="table-fit">
                                    <thead>
                                        <tr>
                                            <th>Siswa</th>
                                            <th style="text-align:right">Nilai</th>
                                            <th style="text-align:center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($perluPendampingan as $item)
                                            <tr>
                                                <td>
                                                    <div style="display:flex;align-items:center;gap:10px">
                                                        <span class="avatar" style="background:var(--bad);color:#fff">{{ substr($item['siswa']->nama_peserta_didik, 0, 2) }}</span>
                                                        <div>
                                                            <b>{{ $item['siswa']->nama_peserta_didik }}</b>
                                                            <div style="font-size:11px;color:var(--muted)">NIS {{ $item['siswa']->nis }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td style="text-align:right"><b style="color:var(--bad)">{{ formatAngka($item['nilai'], 1) }}</b></td>
                                                <td style="text-align:center"><a href="{{ route('guru.analisis.detail', $item['siswa']->id) }}" class="btn btn-ghost btn-sm">Telaah</a></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty-state">
                                <div class="icon" style="color:var(--ok)"><i class="fas fa-check-circle"></i></div>
                                <h4>Semua siswa tuntas</h4>
                                <p>Tidak ada siswa yang memerlukan pendampingan.</p>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-star" style="margin-right:8px;color:var(--gold)"></i>Capaian Menonjol</h3>
                    </div>
                    <div class="card-body tight">
                        @if(count($menonjol))
                            <div class="table-wrapper" role="region" aria-label="Siswa Capaian Menonjol" tabindex="0">
                                <table class="table-fit">
                                    <tbody>
                                        @foreach($menonjol as $item)
                                            <tr>
                                                <td>
                                                    <div style="display:flex;align-items:center;gap:10px">
                                                        <span class="avatar" style="background:var(--ok);color:#fff">{{ substr($item['siswa']->nama_peserta_didik, 0, 2) }}</span>
                                                        <div>
                                                            <b>{{ $item['siswa']->nama_peserta_didik }}</b>
                                                            <div style="font-size:11px;color:var(--muted)">{{ $item['predikat']['label'] }}</div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td style="text-align:right"><b style="font-size:18px;color:var(--ok)">{{ formatAngka($item['nilai'], 1) }}</b></td>
                                                <td style="width:110px">
                                                    <div class="bar"><div class="fill fill-ok" style="width:{{ $item['nilai'] }}%"></div></div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="empty-state">
                                <div class="icon" style="color:var(--navy)"><i class="fas fa-book-open"></i></div>
                                <h4>Belum ada data</h4>
                                <p>Masukkan nilai untuk melihat capaian menonjol.</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="grid grid-2">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-book" style="margin-right:8px;color:var(--navy)"></i>Materi Terbaru</h3>
                        <a href="{{ route('guru.materi.index') }}" class="btn btn-ghost btn-sm">Kelola</a>
                    </div>
                    <div class="card-body">
                        @if(count($materiTerbaru))
                            @foreach($materiTerbaru as $materi)
                                <div style="padding:10px 0;border-bottom:1px solid var(--line)">
                                    <b style="font-size:14px">{{ $materi->judul }}</b>
                                    <div style="font-size:12px;color:var(--muted)">
                                        {{ \Carbon\Carbon::parse($materi->tanggal)->translatedFormat('d M Y') }} · {{ $materi->mata_pelajaran }}
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <div class="empty-state" style="padding:20px">
                                <h4>Belum ada materi</h4>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--gold)"></i>Kuis Berjalan</h3>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                            @if($eseiMenunggu > 0)
                                <a href="{{ route('guru.kuis.index') }}" class="tag tag-warn" style="text-decoration:none" title="Jawaban esei dinilai otomatis — periksa sebelum final">{{ $eseiMenunggu }} esei perlu diperiksa</a>
                            @endif
                            <a href="{{ route('guru.kuis.index') }}" class="btn btn-ghost btn-sm">Kelola</a>
                        </div>
                    </div>
                    <div class="card-body">
                        @if(count($kuisAktif))
                            @foreach($kuisAktif as $kuis)
                                <div style="padding:10px 0;border-bottom:1px solid var(--line)">
                                    <b style="font-size:14px">{{ $kuis->judul }}</b>
                                    <div style="font-size:12px;color:var(--muted)">
                                        {{ $kuis->hasil_kuis_count }}/{{ $ringkasan['jumlah'] }} siswa
                                    </div>
                                    <div class="bar" style="margin-top:6px">
                                        <div class="fill" style="width:{{ $ringkasan['jumlah'] ? $kuis->hasil_kuis_count / $ringkasan['jumlah'] * 100 : 0 }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <div class="empty-state" style="padding:20px">
                                <h4>Belum ada kuis aktif</h4>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @if(modulAsesmenAktif() && Route::has('cbt.sessions.index'))
                {{-- Kartu tunggal Manajemen Ujian CBT (modul mati / flag tenant nonaktif: disembunyikan) --}}
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:var(--navy)"></i>Manajemen Ujian CBT</h3>
                        <div style="display:flex;gap:8px;align-items:center">
                            @if(Route::has('cbt.question-banks.index'))
                                <a href="{{ route('cbt.question-banks.index') }}" class="btn btn-ghost btn-sm">Bank Soal</a>
                            @endif
                            <a href="{{ route('cbt.sessions.index') }}" class="btn btn-primary btn-sm">Kelola Ujian</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="grid grid-4" style="margin-bottom:16px">
                            <div class="stat">
                                <div class="label">Total Bank Soal</div>
                                <div class="value">{{ $cbtRingkasan['total_bank'] ?? 0 }}</div>
                            </div>
                            <div class="stat">
                                <div class="label">Sesi Ujian Aktif</div>
                                <div class="value">{{ $cbtRingkasan['sesi_aktif'] ?? 0 }}</div>
                            </div>
                            <div class="stat">
                                <div class="label">Sesi Selesai</div>
                                <div class="value">{{ $cbtRingkasan['sesi_selesai'] ?? 0 }}</div>
                            </div>
                            <div class="stat">
                                <div class="label">Total Peserta Ujian</div>
                                <div class="value">{{ $cbtRingkasan['total_peserta'] ?? 0 }}</div>
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @if(Route::has('cbt.question-banks.create'))
                                <a href="{{ route('cbt.question-banks.create') }}" class="btn btn-ghost btn-sm"><i class="fas fa-plus"></i> Buat Bank Soal</a>
                            @endif
                            @if(Route::has('cbt.sessions.create'))
                                <a href="{{ route('cbt.sessions.create') }}" class="btn btn-ghost btn-sm"><i class="fas fa-calendar-plus"></i> Buat Sesi Ujian</a>
                            @endif
                            <a href="{{ route('cbt.sessions.index') }}?status=running" class="btn btn-ghost btn-sm"><i class="fas fa-eye"></i> Monitoring</a>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Rel operasional (kanan): Mengajar Hari Ini, Progres e-Rapor, Langkah Cepat, TKA, Google Sheets --}}
        <aside class="guru-dash-rail" aria-label="Panel Operasional Harian">
            {{-- Jadwal Hari Ini --}}
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-calendar-day" style="margin-right:8px;color:var(--navy)"></i>Mengajar Hari Ini ({{ $namaHari }})</h3>
                    <div style="display:flex;align-items:center;gap:6px">
                        <span class="tag tag-primary">{{ $jadwalHariIni->count() }} sesi</span>
                        <a href="{{ route('guru.kehadiran.index') }}" class="btn btn-ghost btn-sm" title="Buka seluruh jadwal & rekap">Roster</a>
                    </div>
                </div>
                <div class="card-body tight">
                    @if($jadwalHariIni->count())
                        @foreach($jadwalHariIni as $j)
                            <div class="guru-schedule-item">
                                <span style="min-width:86px;font-weight:700;font-size:12.5px;color:var(--text)">{{ substr($j->jam_mulai, 0, 5) }}–{{ substr($j->jam_selesai, 0, 5) }}</span>
                                <div style="flex:1;min-width:0">
                                    <div style="font-weight:600;font-size:13px">{{ $j->mata_pelajaran }}</div>
                                    <div style="font-size:11px;color:var(--muted)">Kelas {{ $j->kelas }}</div>
                                </div>
                                <a href="{{ route('guru.kehadiran.jadwal', $j) }}" class="btn btn-sm btn-primary" style="padding:5px 10px;font-size:12px;display:inline-flex;align-items:center;gap:6px;border-radius:6px;flex-shrink:0">
                                    <i class="fas fa-qrcode"></i> Scan QR
                                </a>
                            </div>
                        @endforeach
                    @else
                        <div class="empty-state" style="padding:20px">
                            <h4>Tidak ada jadwal hari ini</h4>
                            <p>Jadwal ditarik dari Dapodik oleh admin.</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Progres e-Rapor + Deadline --}}
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-file-signature" style="margin-right:8px;color:var(--gold)"></i>Progres e-Rapor</h3>
                    <a href="{{ route('guru.nilai-erapor.index') }}" class="btn btn-ghost btn-sm">Isi Nilai</a>
                </div>
                <div class="card-body">
                    @php $persenErapot = $ringkasan['jumlah'] ? round($siswaErapot / $ringkasan['jumlah'] * 100) : 0; @endphp
                    <div style="display:flex;align-items:baseline;gap:8px;margin-bottom:6px">
                        <span style="font-size:24px;font-weight:800">{{ $siswaErapot }}/{{ $ringkasan['jumlah'] }}</span>
                        <span style="font-size:12px;color:var(--muted)">siswa sudah terisi</span>
                    </div>
                    <div class="bar" style="margin-bottom:14px"><span class="fill" style="width:{{ $persenErapot }}%"></span></div>
                    @if($deadlineRapor)
                        @php $sisaHari = now()->startOfDay()->diffInDays($deadlineRapor->tanggal->startOfDay(), false); @endphp
                        <div class="note {{ $sisaHari <= 7 ? 'note-warn' : '' }}" style="font-size:13px">
                            <b><i class="fas fa-hourglass-half"></i> Batas rapor:</b>
                            {{ $deadlineRapor->tanggal->translatedFormat('d M Y') }}
                            ({{ $sisaHari < 0 ? 'terlewat ' . abs($sisaHari) . ' hari' : ($sisaHari === 0 ? 'hari ini' : $sisaHari . ' hari lagi') }})
                        </div>
                    @else
                        <div class="note" style="font-size:13px">Belum ada tanggal rapor dari admin.</div>
                    @endif
                </div>
            </div>

            {{-- Langkah Cepat --}}
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-bolt" style="margin-right:8px;color:var(--gold)"></i>Langkah Cepat</h3>
                </div>
                <div class="card-body guru-quick-actions">
                    <a href="{{ route('guru.nilai.create') }}" class="btn btn-primary btn-sm guru-quick-primary"><i class="fas fa-plus"></i> Masukkan Nilai</a>
                    <a href="{{ route('guru.kehadiran.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-calendar"></i> Isi Kehadiran</a>
                    <a href="{{ route('guru.materi.create') }}" class="btn btn-ghost btn-sm"><i class="fas fa-book"></i> Tambah Materi</a>
                    <a href="{{ route('guru.kuis.create') }}" class="btn btn-ghost btn-sm"><i class="fas fa-clipboard"></i> Susun Kuis</a>
                    <a href="{{ route('guru.nilai-erapor.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-file-text"></i> Input Nilai e-Rapor</a>
                    <a href="{{ route('guru.erapor.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-print"></i> Generate e-Rapor</a>
                    <a href="{{ route('guru.analisis.index') }}" class="btn btn-ghost btn-sm"><i class="fas fa-chart-bar"></i> Analisis Belajar</a>
                </div>
            </div>

            {{-- Kesiapan TKA Kelas --}}
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-award" style="margin-right:8px;color:var(--gold)"></i>Kesiapan TKA Siswa Binaan</h3>
                    <a href="{{ route('guru.tka.index') }}" class="btn btn-ghost btn-sm">Monitoring TKA &rarr;</a>
                </div>
                <div class="card-body">
                    @if(($tkaRingkasan['total'] ?? 0) > 0)
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px">
                            <div>
                                @php $tkaGuruScale = ($tkaRingkasan['rata_rata'] ?? 0) > 4 ? '100' : '4.00'; @endphp
                                <div style="font-size:24px;font-weight:800;color:var(--gold)">{{ formatAngka($tkaRingkasan['rata_rata'], 2) }} <span style="font-size:13px;color:var(--muted);font-weight:400">/ {{ $tkaGuruScale }}</span></div>
                                <div style="font-size:12px;color:var(--muted)">Rata-rata Skor Profil Lulusan</div>
                            </div>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <span class="tag tag-ok" style="font-size:12px">{{ $tkaRingkasan['siap'] }} Siap</span>
                                @if($tkaRingkasan['perlu_bimbingan'] > 0)
                                    <span class="tag tag-bad" style="font-size:12px">{{ $tkaRingkasan['perlu_bimbingan'] }} Butuh Bimbingan</span>
                                @endif
                            </div>
                        </div>
                        <div style="background:var(--surface-muted);border-radius:6px;height:8px;overflow:hidden">
                            @php $persenSiap = $tkaRingkasan['total'] > 0 ? round(($tkaRingkasan['siap'] / $tkaRingkasan['total']) * 100) : 0; @endphp
                            <div style="height:100%;background:var(--ok);width:{{ $persenSiap }}%"></div>
                        </div>
                    @else
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:4px 0">
                            <div style="font-size:13px;color:var(--muted)">Belum ada data penilaian dimensi TKA untuk siswa kelas Anda.</div>
                            <a href="{{ route('guru.tka.index') }}" class="btn btn-sm btn-ghost" style="color:var(--gold);border:1px solid var(--gold);flex-shrink:0">+ Observasi TKA</a>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Google Sheets --}}
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-table" style="margin-right:8px;color:var(--ok)"></i>Google Sheets</h3>
                    <a href="{{ route('guru.integrasi.index') }}" class="btn btn-ghost btn-sm">Kelola</a>
                </div>
                <div class="card-body">
                    @if($sheetStatus['terhubung'])
                        <div style="margin-bottom:10px"><span class="tag tag-ok">Terhubung</span></div>
                        <div style="font-size:13px;font-weight:600;margin-bottom:4px">{{ $sheetStatus['nama'] ?? 'Spreadsheet tertaut' }}</div>
                        @if($sheetStatus['terakhir'])
                            @php $jumlahBarisSync = $sheetStatus['terakhir']['jumlah_baris'] ?? $sheetStatus['terakhir']['jumlah'] ?? 0; @endphp
                            <div style="font-size:12px;color:var(--muted)">
                                Sync terakhir: {{ \Carbon\Carbon::parse($sheetStatus['terakhir']['waktu'])->diffForHumans() }}
                                · {{ $sheetStatus['terakhir']['status'] ?? '-' }} · {{ $jumlahBarisSync }} baris
                            </div>
                        @else
                            <div style="font-size:12px;color:var(--muted)">Belum pernah sync.</div>
                        @endif
                    @else
                        <div style="font-size:13px;color:var(--muted);margin-bottom:10px">Nilai &amp; kehadiran bisa dicadangkan otomatis ke spreadsheet Anda.</div>
                        <a href="{{ route('guru.integrasi.index') }}" class="btn btn-ghost btn-sm btn-block"><i class="fas fa-link"></i> Hubungkan Sheet</a>
                    @endif
                </div>
            </div>
        </aside>
    </div>
@push('scripts')
    @vite('resources/js/charts.js')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx1 = document.getElementById('chartTren').getContext('2d');
            new Chart(ctx1, {
                type: 'line',
                data: {
                    labels: @json($trendLabels),
                    datasets: [{
                        label: 'Rata-rata kelas',
                        data: @json($trendData),
                        borderColor: '#1F3864',
                        backgroundColor: 'rgba(31,56,100,.09)',
                        fill: true,
                        tension: 0.35,
                        borderWidth: 2.5,
                        pointRadius: 4,
                        pointBackgroundColor: '#1F3864'
                    }, {
                        label: 'KKM',
                        data: Array({{ count($trendLabels) }}).fill({{ getKKM(auth()->id()) }}),
                        borderColor: '#B8860B',
                        borderDash: [6, 4],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { labels: { boxWidth: 12, padding: 14, font: { size: 12 } } } },
                    scales: {
                        y: { min: 0, max: 100, grid: { color: '#EDF0F5' }, ticks: { stepSize: 20 } },
                        x: { grid: { display: false } }
                    }
                }
            });

            const ctx2 = document.getElementById('chartPredikat').getContext('2d');
            new Chart(ctx2, {
                type: 'doughnut',
                data: {
                    labels: ['A · Sangat Baik', 'B · Baik', 'C · Cukup', 'D · Perlu Bimbingan'],
                    datasets: [{
                        data: [{{ $predikat['A'] ?? 0 }}, {{ $predikat['B'] ?? 0 }}, {{ $predikat['C'] ?? 0 }}, {{ $predikat['D'] ?? 0 }}],
                        backgroundColor: ['#12805C', '#1F3864', '#B8860B', getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()],
                        borderWidth: 2,
                        borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '58%',
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, padding: 12, font: { size: 11.5 } } } }
                }
            });
        });
    </script>
    @endpush
@endsection

