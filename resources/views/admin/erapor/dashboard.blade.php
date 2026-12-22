@extends('layouts.admin-with-tabs')

@section('title', 'Dasbor e-Rapor - SIMANTAP')

@section('page_title', 'Dasbor e-Rapor Sekolah')
@section('page_subtitle', 'Ringkasan penilaian rapor, kokurikuler, checklist kesiapan, dan transkrip ijazah')

@section('header_actions')
    <a href="{{ route('admin.penilaian.status') }}" class="btn btn-sm btn-primary">
        <i class="fas fa-check-circle"></i> Status per Guru
    </a>
    <a href="{{ route('admin.cetak.kelengkapan') }}" class="btn btn-sm btn-ghost">
        <i class="fas fa-print"></i> Kelengkapan Nilai
    </a>
@endsection

@section('content')
    {{-- Top 2 Maroon Hero Cards (ala e-Rapor SD) --}}
    <div class="erapor-hero-grid">
        <div class="erapor-maroon-card">
            <div class="erapor-maroon-icon"><i class="fas fa-shield-alt"></i></div>
            <div style="flex:1;min-width:0">
                <div style="font-size:17px;font-weight:800;line-height:1.3">
                    Selamat Datang di Halaman Admin, Aplikasi e-Rapor SD
                </div>
                <div class="erapor-divider"></div>
                <div style="font-size:13.5px;line-height:1.5;opacity:0.95">
                    Anda sedang Login Sebagai Admin pada
                    <b>{{ $sekolahSettings?->nama_sekolah ?? 'Sekolah' }}</b>,
                    Semester <b>{{ $semesterAktif ? $semesterAktif->tahun_ajaran . ' ' . ucfirst($semesterAktif->nama_semester) : (semesterAktifLabel() ?? 'Berjalan') }}</b>
                </div>
            </div>
        </div>

        <div class="erapor-maroon-card">
            <div class="erapor-maroon-icon"><i class="fas fa-info-circle"></i></div>
            <div style="flex:1;min-width:0">
                <div style="font-size:17px;font-weight:800;line-height:1.3">
                    Input Nilai Oleh Guru dan Wali {{ $kunciGlobal ? 'ditutup' : 'dibuka' }}
                </div>
                <div class="erapor-divider"></div>
                <form method="POST" action="{{ route('admin.peta-kelas.toggle-kunci-semua') }}" style="margin:0">
                    @csrf
                    <button type="submit" style="background:{{ $kunciGlobal ? '#059669' : '#EF1A1A' }};color:#fff;border:none;padding:9px 16px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:8px;box-shadow:0 2px 8px rgba(0,0,0,0.2)">
                        <i class="fas fa-exchange-alt"></i>
                        {{ $kunciGlobal ? 'Buka Input Nilai' : 'Tutup Input Nilai' }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- Middle Grid: REKAP DATA & PINTASAN e-RAPOR --}}
    <div class="erapor-mid-grid">
        <div class="erapor-section-card">
            <div class="erapor-section-head">
                <span>REKAP DATA</span>
                <span style="font-size:12px;font-weight:600;opacity:0.85">{{ formatAngka($totalNilaiErapor) }} nilai terinput · {{ formatAngka($totalTranskrip) }} transkrip</span>
            </div>
            <div class="erapor-rekap-grid">
                <div class="erapor-tile" style="background:linear-gradient(135deg,#6D28D9,#4F46E5)">
                    <div>
                        <div class="erapor-tile-label">Pengguna</div>
                        <div class="erapor-tile-val">{{ formatAngka($totalPengguna) }}</div>
                    </div>
                    <i class="fas fa-users erapor-tile-icon"></i>
                </div>
                <div class="erapor-tile" style="background:linear-gradient(135deg,#0D9488,#4ADE80)">
                    <div>
                        <div class="erapor-tile-label">Online</div>
                        <div class="erapor-tile-val">{{ formatAngka($onlineCount) }}</div>
                    </div>
                    <i class="fas fa-user-check erapor-tile-icon"></i>
                </div>
                <div class="erapor-tile" style="background:linear-gradient(135deg,#0284C7,#38BDF8)">
                    <div>
                        <div class="erapor-tile-label">Guru &amp; KS</div>
                        <div class="erapor-tile-val">{{ formatAngka($totalGuruKs) }}</div>
                    </div>
                    <i class="fas fa-chalkboard-teacher erapor-tile-icon"></i>
                </div>
                <div class="erapor-tile" style="background:linear-gradient(135deg,#D97706,#FBBF24)">
                    <div>
                        <div class="erapor-tile-label">Siswa</div>
                        <div class="erapor-tile-val">{{ formatAngka($totalSiswa) }}</div>
                    </div>
                    <i class="fas fa-user-graduate erapor-tile-icon"></i>
                </div>
                <div class="erapor-tile" style="background:linear-gradient(135deg,#DB2777,#F472B6)">
                    <div>
                        <div class="erapor-tile-label">Rombel</div>
                        <div class="erapor-tile-val">{{ formatAngka($totalRombel) }}</div>
                    </div>
                    <i class="fas fa-school erapor-tile-icon"></i>
                </div>
                <div class="erapor-tile" style="background:linear-gradient(135deg,#059669,#34D399)">
                    <div>
                        <div class="erapor-tile-label">Pembelajaran</div>
                        <div class="erapor-tile-val">{{ formatAngka($totalPembelajaran) }}</div>
                    </div>
                    <i class="fas fa-book-open erapor-tile-icon"></i>
                </div>
            </div>
        </div>

        <div class="erapor-section-card">
            <div class="erapor-section-head">
                <span>PINTASAN &amp; PANDUAN e-RAPOR</span>
            </div>
            <div class="erapor-link-list">
                <a href="{{ route('admin.cetak.nilai') }}" class="erapor-link-btn" style="background:linear-gradient(135deg,var(--bad),#F97316)">
                    <span><i class="fas fa-print" style="margin-right:8px"></i> Cetak Nilai Rapor</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
                <a href="{{ route('admin.cetak.leger') }}" class="erapor-link-btn" style="background:linear-gradient(135deg,#2563EB,#3B82F6)">
                    <span><i class="fas fa-table" style="margin-right:8px"></i> Leger Rapor</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
                <a href="{{ route('admin.penilaian.status') }}" class="erapor-link-btn" style="background:linear-gradient(135deg,#059669,#10B981)">
                    <span><i class="fas fa-check-circle" style="margin-right:8px"></i> Status Penilaian per Guru</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
                <a href="{{ route('admin.kokurikuler.kegiatan') }}" class="erapor-link-btn" style="background:linear-gradient(135deg,#7C3AED,#8B5CF6)">
                    <span><i class="fas fa-compass" style="margin-right:8px"></i> Kokurikuler ({{ $kokurikulerStats['tema'] }} tema · {{ $kokurikulerStats['kegiatan'] }} kegiatan)</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
                <a href="{{ route('admin.transkrip.cetak') }}" class="erapor-link-btn" style="background:linear-gradient(135deg,#B45309,#D97706)">
                    <span><i class="fas fa-graduation-cap" style="margin-right:8px"></i> Cetak Transkrip Ijazah</span>
                    <i class="fas fa-chevron-right"></i>
                </a>
            </div>
        </div>
    </div>

    {{-- Checklist Kesiapan Rapor --}}
    <div class="erapor-section-card" style="margin-bottom:20px">
        <div class="erapor-section-head">
            <span><i class="fas fa-clipboard-check" style="margin-right:8px"></i> CHECKLIST KESIAPAN RAPOR</span>
            <span style="background:rgba(255,255,255,0.2);padding:3px 10px;border-radius:999px;font-size:12px">{{ $progresChecklist }}%</span>
        </div>
        <div style="padding:14px 16px 6px">
            <div style="background:#EEF2F6;border-radius:8px;height:18px;overflow:hidden;margin-bottom:12px">
                <div style="width:{{ $progresChecklist }}%;background:linear-gradient(90deg,#741212,#059669);height:18px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff">
                    {{ $progresChecklist }}%
                </div>
            </div>
        </div>
        <div class="table-wrapper">
            <table style="width:100%;border-collapse:collapse">
                <thead>
                    <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                        <th style="padding:10px 14px;text-align:center;width:50px">No</th>
                        <th style="padding:10px 14px;text-align:left">Kegiatan Kesiapan Rapor</th>
                        <th style="padding:10px 14px;text-align:center">Status</th>
                        <th style="padding:10px 14px;text-align:left;width:160px">Progress</th>
                        <th style="padding:10px 14px;text-align:center;width:110px">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($checklistRapor as $i => $item)
                        @php $pctItem = (float) ($item['percent'] ?? ($item['done'] ? 100 : 0)); @endphp
                        <tr>
                            <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $i + 1 }}</td>
                            <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;font-weight:600">{{ $item['label'] }}</td>
                            <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                @if($item['done'])
                                    <span class="tag tag-ok">Sudah dikerjakan</span>
                                @else
                                    <span class="tag tag-mut">Belum dikerjakan</span>
                                @endif
                            </td>
                            <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">
                                <div style="background:#EEF2F6;border-radius:6px;height:16px;overflow:hidden">
                                    <div style="width:{{ $pctItem }}%;background:{{ $pctItem >= 100 ? 'var(--ok)' : ($pctItem > 0 ? 'var(--gold)' : 'transparent') }};height:16px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;color:#fff">{{ $pctItem > 0 ? number_format($pctItem, 2).'%' : '' }}</div>
                                </div>
                            </td>
                            <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                @if(!empty($item['route']) && \Illuminate\Support\Facades\Route::has($item['route']))
                                    <a href="{{ route($item['route']) }}" class="btn btn-sm {{ $item['done'] ? 'btn-ghost' : 'btn-primary' }}" style="padding:4px 10px;font-size:11.5px">
                                        {{ $item['done'] ? 'Tinjau' : 'Kerjakan' }}
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Ringkasan Input Nilai per Rombel --}}
    <div class="erapor-section-card">
        <div class="erapor-section-head">
            <span><i class="fas fa-layer-group" style="margin-right:8px"></i> RINGKASAN INPUT NILAI PER ROMBEL</span>
        </div>
        @if($progresRombel->isEmpty())
            <div style="padding:24px;text-align:center;color:var(--muted)">
                Belum ada data rombel terdaftar pada semester aktif.
            </div>
        @else
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 14px;text-align:center;width:50px">No</th>
                            <th style="padding:10px 14px;text-align:left">Rombel</th>
                            <th style="padding:10px 14px;text-align:left">Wali Kelas</th>
                            <th style="padding:10px 14px;text-align:center">Siswa Aktif</th>
                            <th style="padding:10px 14px;text-align:center">Nilai Rapor Terinput</th>
                            <th style="padding:10px 14px;text-align:center">Kunci Rapor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($progresRombel as $idx => $r)
                            <tr>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;font-weight:600">{{ $r['nama'] }}</td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC">{{ $r['wali_kelas'] }}</td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ formatAngka($r['jumlah_siswa']) }}</td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ formatAngka($r['jumlah_nilai']) }}</td>
                                <td style="padding:10px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                    @if($r['kunci_rapor'])
                                        <span class="tag tag-bad">Terkunci</span>
                                    @else
                                        <span class="tag tag-ok">Terbuka</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
