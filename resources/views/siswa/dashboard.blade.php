@extends('layouts.app')

@section('title', 'Dashboard Siswa - SIMANTAP')

@section('sidebar')
    @include('siswa.partials.sidebar')
@endsection

@section('page_title', 'Beranda Siswa')
@section('page_subtitle', optional($siswa)->kelas ?? '-')

@section('content')
    @if(!$siswa)
        <div class="note note-warn">
            <i class="fas fa-exclamation-triangle"></i> Akun Anda belum terhubung dengan data siswa. Hubungi guru.
        </div>
    @else

    @if(config('simantap.cbt_enabled', false) && Route::has('cbt.student.index') && count($cbtUjian) > 0)
        <div style="background:linear-gradient(135deg, var(--violet, #6D28D9) 0%, #4C1D95 100%);color:#fff;border-radius:12px;padding:18px 22px;margin-bottom:20px;box-shadow:0 4px 15px rgba(109,40,217,0.25)">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:14px">
                <div style="display:flex;align-items:center;gap:14px">
                    <div style="width:48px;height:48px;border-radius:10px;background:rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">
                        <i class="fas fa-laptop-code"></i>
                    </div>
                    <div>
                        <div style="display:flex;align-items:center;gap:8px">
                            <span style="background:#10B981;color:#fff;font-size:10px;font-weight:700;padding:2px 8px;border-radius:999px;text-transform:uppercase;letter-spacing:0.5px">Sesi Ujian Aktif</span>
                            <span style="font-size:12px;opacity:0.9">{{ count($cbtUjian) }} Ujian Siap Dikerjakan</span>
                        </div>
                        <h2 style="font-size:17px;font-weight:700;margin:4px 0 2px 0;color:#fff">{{ $cbtUjian[0]['judul'] }}</h2>
                        <div style="font-size:12px;opacity:0.9">
                            Mata Pelajaran: <b>{{ $cbtUjian[0]['mapel'] }}</b> &bull; Batas Selesai: {{ \Illuminate\Support\Carbon::parse($cbtUjian[0]['closes_at'])->format('d M H:i') }}
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:10px;align-items:center">
                    <a href="{{ route('cbt.student.start', $cbtUjian[0]['id']) }}" class="btn" style="background:#fff;color:var(--violet, #6D28D9);font-weight:700;padding:9px 18px;border-radius:8px;box-shadow:0 2px 6px rgba(0,0,0,0.15)">
                        <i class="fas fa-play" style="margin-right:6px"></i> Mulai Ujian
                    </a>
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-4" style="margin-bottom:20px">
        <div class="stat-card violet" style="position:relative;overflow:hidden">
            <div style="position:absolute;top:10px;right:12px;opacity:.08;font-size:30px;pointer-events:none;z-index:0"><i class="fas fa-user"></i></div>
            <div class="stat-label" style="position:relative;z-index:1">Nama</div>
            <div class="stat-value" style="font-size:15px;position:relative;z-index:1;padding-right:32px;line-height:1.3">{{ $siswa->nama_peserta_didik }}</div>
            <div class="stat-change" style="color:var(--violet);margin-bottom:4px;position:relative;z-index:1">NISN: {{ $siswa->nisn }}</div>
            <a href="{{ route('siswa.kartu.cetak') }}" class="btn btn-xs" style="position:relative;z-index:1;background:rgba(109,40,217,0.12);color:var(--violet);font-weight:700;display:inline-flex;align-items:center;gap:4px;border-radius:6px;padding:3px 8px;font-size:11px;text-decoration:none">
                <i class="fas fa-qrcode"></i> Kartu Pelajar
            </a>
        </div>
        <div class="stat-card gold" style="position:relative;overflow:hidden">
            <div style="position:absolute;top:10px;right:14px;opacity:.1;font-size:48px"><i class="fas fa-chart-line"></i></div>
            <div class="stat-label">Rata-rata Nilai</div>
            <div class="stat-value" style="color:var(--gold)">{{ $rataRata > 0 ? formatAngka($rataRata, 1) : '-' }}</div>
            <div class="stat-change">{{ $jumlahNilai }} penilaian</div>
            @if($rataRata >= 85)
                <div style="margin-top:4px"><span style="background:#FEF3C7;color:#92400E;font-size:10px;font-weight:700;padding:2px 6px;border-radius:4px"><i class="fas fa-award"></i> Berprestasi</span></div>
            @endif
        </div>
        <div class="stat-card ok" style="position:relative;overflow:hidden">
            <div style="position:absolute;top:10px;right:14px;opacity:.1;font-size:48px"><i class="fas fa-check-circle"></i></div>
            <div class="stat-label">Kehadiran</div>
            <div class="stat-value" style="color:var(--violet)">{{ formatAngka($kehadiran, 1) }}%</div>
            <div class="stat-change">{{ $totalHadir }} hari hadir</div>
            @if($kehadiran >= 90)
                <div style="margin-top:4px"><span style="background:#ECFDF5;color:#065F46;font-size:10px;font-weight:700;padding:2px 6px;border-radius:4px"><i class="fas fa-check-double"></i> Sangat Rajin</span></div>
            @endif
        </div>
        <div class="stat-card" style="position:relative;overflow:hidden;border-left:3px solid var(--violet)">
            <div style="position:absolute;top:10px;right:14px;opacity:.1;font-size:48px"><i class="fas fa-trophy"></i></div>
            <div class="stat-label">Predikat</div>
            <div class="stat-value" style="font-size:28px">
                @php
                    $predikat = $rataRata > 0 ? (app(\App\Services\NilaiService::class)->getPredikat($rataRata, $kkm)['huruf'] ?? '-') : '-';
                    $predikatColor = ['A' => 'var(--violet)', 'B' => '#1F3864', 'C' => '#B8860B', 'D' => 'var(--bad)'];
                @endphp
                <span style="color:{{ $predikatColor[$predikat] ?? '#667085' }}">{{ $predikat }}</span>
            </div>
            <div class="stat-change">{{ $rataRata > 0 ? formatAngka($rataRata, 1) : '-' }} / 100</div>
        </div>
    </div>

    {{-- Kartu Data Akademik Siswa & Rekap Nilai Rapor Semester Ini (ala e-Rapor SD 2025.1) --}}
    @if(isset($infoAkademik) && isset($rekapRaporSemester))
        <div class="grid grid-2" style="margin-bottom:20px">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-id-badge" style="margin-right:8px;color:var(--violet)"></i>Data Akademik Siswa</h3>
                    <span class="tag tag-violet">{{ $siswa->kelas ?? '-' }}</span>
                </div>
                <div class="card-body">
                    <div class="grid grid-2" style="gap:12px">
                        <div style="padding:10px 12px;background:#FAFBFD;border:1px solid #E4E7EC;border-radius:8px">
                            <div style="font-size:11px;color:var(--muted);text-transform:uppercase;font-weight:700">Status Rombel</div>
                            <div style="font-size:14px;font-weight:700;margin-top:2px">{{ $infoAkademik['status_rombel'] }}</div>
                        </div>
                        <div style="padding:10px 12px;background:#FAFBFD;border:1px solid #E4E7EC;border-radius:8px">
                            <div style="font-size:11px;color:var(--muted);text-transform:uppercase;font-weight:700">Tingkat & Fase</div>
                            <div style="font-size:14px;font-weight:700;margin-top:2px">{{ $infoAkademik['tingkat_fase'] }}</div>
                        </div>
                        <div style="padding:10px 12px;background:#FAFBFD;border:1px solid #E4E7EC;border-radius:8px">
                            <div style="font-size:11px;color:var(--muted);text-transform:uppercase;font-weight:700">Wali Kelas</div>
                            <div style="font-size:14px;font-weight:700;margin-top:2px">{{ $infoAkademik['wali_kelas'] }}</div>
                        </div>
                        <div style="padding:10px 12px;background:#FAFBFD;border:1px solid #E4E7EC;border-radius:8px">
                            <div style="font-size:11px;color:var(--muted);text-transform:uppercase;font-weight:700">NIP Wali Kelas</div>
                            <div style="font-size:14px;font-weight:700;margin-top:2px">{{ $infoAkademik['nip_wali'] }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-book-reader" style="margin-right:8px;color:var(--gold)"></i>Rekap Nilai Rapor Semester Ini</h3>
                    @if(\Illuminate\Support\Facades\Route::has('siswa.rapor.unduh'))
                        <a href="{{ route('siswa.rapor.unduh') }}" class="btn btn-sm btn-primary" style="background:var(--violet,#6D28D9);border-color:var(--violet,#6D28D9)">
                            <i class="fas fa-file-download"></i> Download Rapor Semester Ini
                        </a>
                    @endif
                </div>
                <div class="card-body">
                    <div class="grid grid-4" style="gap:10px">
                        <div style="padding:10px;border:1px solid #E4E7EC;border-radius:8px;text-align:center">
                            <div style="font-size:11px;color:var(--muted);font-weight:700">Total Mapel</div>
                            <div style="font-size:20px;font-weight:800;color:var(--violet);margin-top:4px">{{ $rekapRaporSemester['total_mapel'] }}</div>
                        </div>
                        <div style="padding:10px;border:1px solid #E4E7EC;border-radius:8px;text-align:center">
                            <div style="font-size:11px;color:var(--muted);font-weight:700">Rata-rata</div>
                            <div style="font-size:20px;font-weight:800;color:var(--gold);margin-top:4px">{{ formatAngka($rekapRaporSemester['rata_rata'], 2) }}</div>
                        </div>
                        <div style="padding:10px;border:1px solid #E4E7EC;border-radius:8px;text-align:center">
                            <div style="font-size:11px;color:var(--muted);font-weight:700">Tertinggi</div>
                            <div style="font-size:20px;font-weight:800;color:var(--ok);margin-top:4px">{{ formatAngka($rekapRaporSemester['tertinggi'], 2) }}</div>
                        </div>
                        <div style="padding:10px;border:1px solid #E4E7EC;border-radius:8px;text-align:center">
                            <div style="font-size:11px;color:var(--muted);font-weight:700">Terendah</div>
                            <div style="font-size:20px;font-weight:800;color:var(--bad);margin-top:4px">{{ formatAngka($rekapRaporSemester['terendah'], 2) }}</div>
                        </div>
                    </div>
                    @if(\Illuminate\Support\Facades\Route::has('siswa.rapor.capaian'))
                        <div style="margin-top:12px;display:flex;justify-content:flex-end">
                            <a href="{{ route('siswa.rapor.capaian') }}" style="font-size:12.5px;font-weight:700;color:var(--violet,#6D28D9);text-decoration:none">
                                Lihat Rekap Capaian & Deskripsi Rapor Selengkapnya &rarr;
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <div class="grid grid-2" style="margin-bottom:20px">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--violet)"></i>Perkembangan Nilai</h3>
            </div>
            <div class="card-body">
                @if($nilaiPerMapel->count())
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse;font-size:13px">
                            <thead>
                                <tr style="border-bottom:2px solid #E4E7EC">
                                    <th style="padding:8px;text-align:left;color:#667085">Mata Pelajaran</th>
                                    <th style="padding:8px;text-align:center;color:#667085">Nilai</th>
                                    <th style="padding:8px;text-align:center;color:#667085">Predikat</th>
                                    <th style="padding:8px;text-align:left;color:#667085">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($nilaiPerMapel as $mapel)
                                    @php
                                        $avg = $mapel['rata_rata'];
                                        $p = app(\App\Services\NilaiService::class)->getPredikat($avg, $kkm)['huruf'] ?? 'D';
                                        $barColor = in_array($p, ['A', 'B']) ? 'var(--violet)' : ($p === 'C' ? '#B8860B' : 'var(--bad)');
                                    @endphp
                                    <tr style="border-bottom:1px solid #F2F4F7">
                                        <td style="padding:8px;font-weight:600">{{ $mapel['nama'] }}</td>
                                        <td style="padding:8px;text-align:center">
                                            <div style="background:#E4E7EC;border-radius:4px;height:8px;width:100px;margin:0 auto;position:relative">
                                                <div style="background:{{ $barColor }};border-radius:4px;height:8px;width:{{ min($avg, 100) }}%"></div>
                                            </div>
                                            <span style="font-size:11px;color:#667085">{{ formatAngka($avg, 1) }}</span>
                                        </td>
                                        <td style="padding:8px;text-align:center"><span class="tag {{ $p === 'A' ? 'tag-violet' : ($p === 'B' ? 'tag-mut' : ($p === 'C' ? 'tag-gold' : 'tag-bad')) }}">{{ $p }}</span></td>
                                        <td style="padding:8px">
                                            @if(in_array($p, ['A', 'B']))
                                                <span style="color:var(--violet);font-size:12px"><i class="fas fa-check"></i> Baik</span>
                                            @elseif($p === 'C')
                                                <span style="color:#B8860B;font-size:12px"><i class="fas fa-exclamation"></i> Cukup</span>
                                            @else
                                                <span style="color:var(--bad);font-size:12px"><i class="fas fa-times"></i> Perlu Ditingkatkan</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div style="text-align:center;padding:24px;color:#667085">
                        <i class="fas fa-chart-bar" style="font-size:32px;opacity:.3;margin-bottom:8px;display:block"></i>
                        Belum ada data nilai
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-calendar-check" style="margin-right:8px;color:var(--violet)"></i>Riwayat Kehadiran</h3>
            </div>
            <div class="card-body">
                @if($kehadiranBulanan->count())
                    <div class="table-wrapper">
                        <table class="table-fit" style="width:100%;border-collapse:collapse;font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:2px solid var(--line, #E4E7EC)">
                                    <th style="padding:7px 6px;text-align:left;color:var(--muted, #667085)">Bulan</th>
                                    <th style="padding:7px 6px;text-align:center;color:var(--muted, #667085)">Hadir</th>
                                    <th style="padding:7px 6px;text-align:center;color:var(--muted, #667085)">Sakit</th>
                                    <th style="padding:7px 6px;text-align:center;color:var(--muted, #667085)">Izin</th>
                                    <th style="padding:7px 6px;text-align:center;color:var(--muted, #667085)">Alpa</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($kehadiranBulanan as $bulan)
                                    <tr style="border-bottom:1px solid var(--line, #F2F4F7)">
                                        <td style="padding:7px 6px;font-weight:600;white-space:nowrap">{{ $bulan['nama'] }}</td>
                                        <td style="padding:7px 6px;text-align:center"><span class="tag tag-violet">{{ $bulan['H'] }}</span></td>
                                        <td style="padding:7px 6px;text-align:center"><span class="tag tag-gold">{{ $bulan['S'] }}</span></td>
                                        <td style="padding:7px 6px;text-align:center"><span class="tag tag-mut">{{ $bulan['I'] }}</span></td>
                                        <td style="padding:7px 6px;text-align:center"><span class="tag tag-bad">{{ $bulan['A'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div style="text-align:center;padding:24px;color:#667085">
                        <i class="fas fa-calendar" style="font-size:32px;opacity:.3;margin-bottom:8px;display:block"></i>
                        Belum ada data kehadiran
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if($saran)
    <div class="card" style="margin-bottom:20px;border-left:3px solid {{ $saran['warna'] }}">
        <div class="card-header" style="background:{{ $saran['warna'] }}10">
            <h3><i class="fas fa-lightbulb" style="margin-right:8px;color:{{ $saran['warna'] }}"></i>Saran & Rekomendasi</h3>
        </div>
        <div class="card-body">
            <div style="display:flex;gap:16px;flex-wrap:wrap">
                @foreach($saran['items'] as $item)
                    <div style="flex:1;min-width:250px;padding:12px;background:#FAFBFD;border-radius:8px;border-left:3px solid {{ $item['color'] }}">
                        <div style="font-weight:600;font-size:13px;margin-bottom:4px;color:{{ $item['color'] }}">
                            <i class="fas {{ $item['icon'] }}" style="margin-right:6px"></i>{{ $item['title'] }}
                        </div>
                        <div style="font-size:12px;color:#667085">{{ $item['text'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    @endif

    <div class="grid grid-2" style="margin-bottom:20px">
        @if($materiTerbaru->count())
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-book" style="margin-right:8px;color:var(--violet)"></i>Materi Terbaru</h3>
            </div>
            <div class="card-body tight">
                @foreach($materiTerbaru as $m)
                    <div style="padding:10px 14px;border-bottom:1px solid #F2F4F7;display:flex;justify-content:space-between;align-items:center">
                        <div>
                            <div style="font-weight:600;font-size:13px">{{ $m->judul }}</div>
                            <div style="font-size:11px;color:#888">{{ $m->mata_pelajaran }} &middot; {{ \Carbon\Carbon::parse($m->tanggal)->translatedFormat('d M Y') }}</div>
                        </div>
                        <a href="{{ route('siswa.materi.show', $m->id) }}" class="btn btn-ghost-violet btn-sm">Lihat</a>
                    </div>
                @endforeach
            </div>
        </div>
        @endif

        @if($kuisAktif->count())
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:#B8860B"></i>Kuis Aktif</h3>
            </div>
            <div class="card-body tight">
                @foreach($kuisAktif as $k)
                    @php $hk = $hasilKuis->get($k->id); @endphp
                    <div style="padding:10px 14px;border-bottom:1px solid #F2F4F7;display:flex;justify-content:space-between;align-items:center">
                        <div>
                            <div style="font-weight:600;font-size:13px">{{ $k->judul }}</div>
                            <div style="font-size:11px;color:#888">{{ $k->mata_pelajaran }} &middot; {{ $k->jumlah_soal }} soal</div>
                            @if($k->batas_waktu)
                                @php
                                    $sisaHariKuis = now()->startOfDay()->diffInDays($k->batas_waktu->copy()->startOfDay(), false);
                                @endphp
                                <div style="font-size:11px;margin-top:2px;color:{{ $sisaHariKuis < 0 ? 'var(--bad)' : ($sisaHariKuis === 0 ? 'var(--warn)' : 'var(--muted)') }}">
                                    <i class="fas fa-clock"></i> Tutup {{ $k->batas_waktu->translatedFormat('d M H:i') }}
                                    ({{ $sisaHariKuis < 0 ? 'berakhir' : ($sisaHariKuis === 0 ? 'hari ini' : $sisaHariKuis . ' hari lagi') }})
                                </div>
                            @endif
                            @if($hk)
                                <div style="margin-top:4px"><span class="tag tag-violet">Sudah dikerjakan · skor {{ $hk->skor }}</span></div>
                            @endif
                        </div>
                        @if($hk)
                            <a href="{{ route('siswa.kuis.show', $k->id) }}" class="btn btn-ghost-violet btn-sm">Lihat</a>
                        @else
                            <a href="{{ route('siswa.kuis.show', $k->id) }}" class="btn btn-sm" style="background:#B8860B;color:#fff">Kerjakan</a>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-id-card" style="margin-right:8px;color:var(--violet)"></i>Data Diri</h3>
            <a href="{{ route('siswa.profil.show') }}" class="btn btn-sm btn-ghost-violet"><i class="fas fa-eye"></i> Lihat Profil</a>
        </div>
        <div class="card-body">
            <div style="display:flex;gap:24px;flex-wrap:wrap">
                <div style="flex:0 0 120px;text-align:center">
                    @if($siswa->foto)
                        <img src="{{ $siswa->fotoUrl() }}" alt="Foto {{ $siswa->nama_peserta_didik }}" style="width:100px;height:100px;border-radius:50%;object-fit:cover;border:3px solid var(--violet)">
                    @else
                        <div style="width:100px;height:100px;border-radius:50%;background:var(--violet);color:#fff;display:flex;align-items:center;justify-content:center;font-size:32px;margin:0 auto;font-weight:700">
                            {{ substr($siswa->nama_peserta_didik, 0, 1) }}
                        </div>
                    @endif
                    <div style="font-size:11px;color:#888;margin-top:6px">Foto Profil</div>
                </div>
                <div style="flex:1">
                    <div class="grid grid-2" style="gap:12px;font-size:13px">
                        <div>
                            <p><b>Nama Lengkap:</b> {{ $siswa->nama_peserta_didik }}</p>
                            <p><b>NIS:</b> {{ $siswa->nis ?? '-' }}</p>
                            <p><b>NISN:</b> {{ $siswa->nisn ?? '-' }}</p>
                            <p><b>Kelas:</b> {{ $siswa->kelas ?? '-' }}</p>
                            <p><b>Jenis Kelamin:</b> {{ $siswa->jenis_kelamin ?? '-' }}</p>
                        </div>
                        <div>
                            <p><b>Tempat, Tanggal Lahir:</b> {{ $siswa->tempat_lahir ?? '-' }}, {{ $siswa->tanggal_lahir ? \Carbon\Carbon::parse($siswa->tanggal_lahir)->translatedFormat('d M Y') : '-' }}</p>
                            <p><b>Agama:</b> {{ $siswa->agama ?? '-' }}</p>
                            <p><b>Alamat:</b> {{ $siswa->alamat ?? '-' }}</p>
                            <p><b>No. HP:</b> {{ $siswa->telepon ?? '-' }}</p>
                            <p><b>Nama Orang Tua:</b> {{ $siswa->nama_orang_tua ?? '-' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    @if(config('simantap.cbt_enabled', false) && Route::has('cbt.student.index'))
    {{-- CBT Ujian Section (modul mati / rute tak terdaftar: kartu disembunyikan) --}}
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-clipboard-check" style="margin-right:8px;color:var(--violet)"></i>Ujian CBT</h3>
            <a href="{{ route('cbt.student.index') }}" class="btn btn-violet btn-sm">Lihat Semua</a>
        </div>
        <div class="card-body">
            @if(count($cbtUjian) > 0)
                <div style="margin-bottom:16px">
                    <div style="font-size:12px;font-weight:700;color:var(--violet);margin-bottom:8px">UJIAN TERSEDIA</div>
                    @foreach($cbtUjian as $ujian)
                        <div style="display:flex;align-items:center;justify-content:space-between;padding:10px;background:#F8F6FC;border-radius:8px;margin-bottom:8px">
                            <div>
                                <div style="font-weight:600">{{ $ujian['judul'] }}</div>
                                <div style="font-size:12px;color:var(--muted)">{{ $ujian['mapel'] }} · Selesai: {{ \Illuminate\Support\Carbon::parse($ujian['closes_at'])->format('d M H:i') }}</div>
                            </div>
                            <a href="{{ route('cbt.student.start', $ujian['id']) }}" class="btn btn-violet btn-sm">Mulai</a>
                        </div>
                    @endforeach
                </div>
            @endif
            
            @if(count($cbtHasil) > 0)
                <div>
                    <div style="font-size:12px;font-weight:700;color:var(--muted);margin-bottom:8px">HASIL UJIAN TERBARU</div>
                    <div class="table-wrapper">
                        <table style="font-size:13px">
                            <thead>
                                <tr>
                                    <th>Ujian</th>
                                    <th>Tanggal</th>
                                    <th>Nilai</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($cbtHasil as $hasil)
                                    <tr>
                                        <td>{{ $hasil['judul'] }}</td>
                                        <td>{{ \Illuminate\Support\Carbon::parse($hasil['submitted_at'])->format('d M Y') }}</td>
                                        <td><strong>{{ formatAngka($hasil['score'], 1) }}</strong></td>
                                        <td>
                                            @if($hasil['score'] >= 70)
                                                <span class="tag tag-green">LULUS</span>
                                            @else
                                                <span class="tag tag-red">BELUM LULUS</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @else
                <div style="text-align:center;color:var(--muted);padding:20px">
                    <i class="fas fa-clipboard" style="font-size:32px;opacity:0.3"></i>
                    <p style="margin-top:8px">Belum ada ujian CBT</p>
                </div>
            @endif
        </div>
    </div>
    @endif
@endif
@endsection

