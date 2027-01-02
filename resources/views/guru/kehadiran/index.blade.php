@extends('layouts.app')

@section('title', 'Kehadiran Siswa - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Kehadiran Siswa (Scan Kartu Identitas)')
@section('page_subtitle', 'Pindai Kartu Identitas Siswa sesuai jadwal mengajar Anda pada hari ini')

@section('header_actions')
    <a href="{{ route('guru.kehadiran.izin.index') }}" class="btn btn-sm btn-primary"><i class="fas fa-envelope-open-text"></i> Pengajuan Izin Wali</a>
    <a href="{{ route('presensi.pegawai.index') }}" class="btn btn-sm btn-ghost"><i class="fas fa-id-card"></i> Kartu Identitas &amp; Scan Mandiri Saya</a>
@endsection

@section('content')
<div class="note note-warn" style="margin-bottom:16px">
    <i class="fas fa-clock" style="margin-right:4px"></i> {{ $menungguIzin }} pengajuan izin menunggu verifikasi wali kelas. Belum dicatat bukan berarti alpa.
    <a href="{{ route('guru.kehadiran.izin.index') }}" style="font-weight:700">Lihat pengajuan &rarr;</a>
</div>
<div class="card" style="margin-bottom:16px">
    <div class="card-header">
        <h3><i class="fas fa-calendar-day" style="margin-right:8px;color:var(--navy)"></i>Jadwal Mengajar Saya Hari Ini</h3>
        <span class="tag tag-primary">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</span>
    </div>
    <div class="card-body">
        @if($jadwalHariIni->isNotEmpty())
            <div class="grid grid-3" style="gap:12px">
                @foreach($jadwalHariIni as $jadwal)
                    <div style="border:1.5px solid {{ $jadwal->sedang_dibuka ? 'var(--ok)' : 'var(--line)' }};border-radius:var(--radius);padding:14px;background:{{ $jadwal->sedang_dibuka ? 'var(--ok-soft)' : 'var(--surface-subtle)' }}">
                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:start;flex-wrap:wrap">
                            <strong style="font-size:14px;color:var(--text)">{{ $jadwal->mata_pelajaran }}</strong>
                            @if($jadwal->presensi_mapel_terpisah)
                                <span class="tag tag-gold">Absensi Mapel</span>
                            @else
                                <span class="tag tag-primary">Absensi Kelas</span>
                            @endif
                        </div>
                        <div style="color:var(--text);font-size:13px;margin:8px 0 6px">
                            <strong>{{ $jadwal->rombel?->nama_rombel ?? $jadwal->kelas }}</strong> · {{ $jadwal->jam_mulai }}–{{ $jadwal->jam_selesai }}
                        </div>
                        <div style="font-size:12px;color:var(--muted);margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap">
                            <span>Hadir: <strong style="color:var(--text)">{{ $jadwal->jumlah_hadir_hari_ini ?? 0 }}</strong> · Belum dicatat: <strong style="color:var(--text)">{{ $jadwal->jumlah_belum_dicatat ?? 0 }}</strong></span>
                            @if($jadwal->sedang_dibuka)
                                <span class="tag tag-ok">Jam Buka</span>
                            @endif
                        </div>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <a href="{{ route('guru.kehadiran.jadwal', $jadwal) }}" class="btn btn-sm btn-primary"><i class="fas fa-qrcode"></i> Scan Kartu Siswa</a>
                            <a href="{{ route('guru.kehadiran.kartu-kelas', $jadwal) }}" class="btn btn-ghost btn-sm"><i class="fas fa-id-card"></i> Kartu Kelas</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p style="margin:0;color:var(--muted)">Belum ada jadwal mengajar untuk hari ini ({{ now()->locale('id')->translatedFormat('l') }}). Hanya guru yang terjadwal masuk pada hari ini yang dapat memindai kartu identitas siswa pada jam pelajarannya.</p>
        @endif
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:16px">
    @php
        $totalHadir = $kehadiran->where('status', 'H')->count();
        $totalSakit = $kehadiran->where('status', 'S')->count();
        $totalIzin = $kehadiran->where('status', 'I')->count();
        $totalAlpa = $kehadiran->where('status', 'A')->count();
        $statusPillMap = [
            'H' => ['Hadir', 'guru-pill-ok'],
            'S' => ['Sakit', 'guru-pill-warn'],
            'I' => ['Izin', 'guru-pill-info'],
            'A' => ['Alpa', 'guru-pill-bad'],
        ];
    @endphp
    <div class="stat-card ok"><div class="stat-value">{{ $totalHadir }}</div><div class="stat-label">Hadir</div></div>
    <div class="stat-card gold"><div class="stat-value">{{ $totalSakit }}</div><div class="stat-label">Sakit</div></div>
    <div class="stat-card primary"><div class="stat-value">{{ $totalIzin }}</div><div class="stat-label">Izin</div></div>
    <div class="stat-card bad"><div class="stat-value">{{ $totalAlpa }}</div><div class="stat-label">Alpa</div></div>
</div>

@if(isset($kehadiranMapel) && $kehadiranMapel->isNotEmpty())
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3><i class="fas fa-book-open" style="margin-right:8px;color:var(--navy)"></i>Riwayat Absensi Mata Pelajaran (Scan Kartu Siswa)</h3>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper" role="region" aria-label="Riwayat Absensi Mata Pelajaran" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Mata Pelajaran / Kelas</th>
                            <th>Siswa</th>
                            <th style="text-align:center">Jam Hadir</th>
                            <th style="text-align:center">Metode</th>
                            <th style="text-align:center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($kehadiranMapel as $km)
                            @php [$label, $pillClass] = $statusPillMap[$km->status] ?? ['?', 'tag tag-mut']; @endphp
                            <tr>
                                <td style="font-size:12.5px;color:var(--muted)">{{ \Carbon\Carbon::parse($km->tanggal)->format('d/m/Y') }}</td>
                                <td style="font-size:12.5px"><strong>{{ $km->mata_pelajaran }}</strong> · {{ $km->kelas ?? '-' }}</td>
                                <td style="font-weight:600;font-size:12.5px">{{ $km->siswa?->nama_peserta_didik ?? '-' }}</td>
                                <td style="text-align:center;font-size:12.5px">{{ $km->waktu_hadir?->format('H:i:s') ?? '—' }}</td>
                                <td style="text-align:center"><span class="tag {{ $km->metode === 'qr' ? 'tag-primary' : 'tag-mut' }}">{{ strtoupper((string) $km->metode) }}</span></td>
                                <td style="text-align:center"><span class="{{ $pillClass }}">{{ $label }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header">
        <h3><i class="fas fa-clipboard-list" style="margin-right:8px;color:var(--navy)"></i>Riwayat Kehadiran Harian</h3>
    </div>
    <div class="card-body tight">
        @if($kehadiran->count())
            <div class="table-wrapper" role="region" aria-label="Riwayat Kehadiran Harian" tabindex="0">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Siswa</th>
                            <th style="text-align:center">Jam Masuk</th>
                            <th style="text-align:center">Status</th>
                            <th>Keterangan</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($kehadiran->take(50) as $k)
                            @php [$label, $pillClass] = $statusPillMap[$k->status] ?? ['?', 'tag tag-mut']; @endphp
                            <tr>
                                <td style="font-size:12.5px;color:var(--muted)">{{ \Carbon\Carbon::parse($k->tanggal)->format('d/m/Y') }}</td>
                                <td style="font-weight:600;font-size:12.5px">{{ $k->nama_siswa ?? $k->siswa?->nama_peserta_didik ?? '-' }}</td>
                                <td style="text-align:center">{{ $k->waktu_masuk?->format('H:i:s') ?? '—' }}</td>
                                <td style="text-align:center"><span class="{{ $pillClass }}">{{ $label }}</span></td>
                                <td style="font-size:12.5px;color:var(--muted)">{{ $k->keterangan ?? '-' }}</td>
                                <td style="text-align:center">
                                    <form action="{{ route('guru.kehadiran.destroy', $k->id) }}" method="POST" style="display:inline" data-confirm="Hapus data kehadiran ini?">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-sm" style="color:var(--bad)" type="submit" aria-label="Hapus data kehadiran" title="Hapus"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state">
                <div class="icon" style="color:var(--navy)"><i class="fas fa-calendar-check"></i></div>
                <h4>Belum ada data kehadiran</h4>
            </div>
        @endif
    </div>
</div>
@endsection
