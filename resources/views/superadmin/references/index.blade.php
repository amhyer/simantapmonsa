@extends('layouts.app')

@section('title', 'Distribusi Referensi Pusat - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Distribusi Referensi Pusat')
@section('page_subtitle', 'Sebarkan Kalender Pendidikan Dinas, Tanggal Rapor, dan Standar Mata Pelajaran ke seluruh sekolah dengan 1 klik')

@section('content')
<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat-card" style="border-left:4px solid #4338CA">
        <i class="fas fa-school stat-icon" style="color:#4338CA"></i>
        <div class="stat-label">Sekolah Aktif Sasaran</div>
        <div class="stat-value">{{ number_format($stats['active_schools']) }}</div>
        <div class="stat-change">siap menerima sinkronisasi pusat</div>
    </div>
    <div class="stat-card ok">
        <i class="fas fa-calendar-day stat-icon"></i>
        <div class="stat-label">Baris Kalender &amp; Libur</div>
        <div class="stat-value">{{ number_format($stats['total_libur_rows']) }}</div>
        <div class="stat-change">agenda lintas sekolah</div>
    </div>
    <div class="stat-card ok">
        <i class="fas fa-book stat-icon"></i>
        <div class="stat-label">Master Mata Pelajaran</div>
        <div class="stat-value">{{ number_format($stats['total_mapel_rows']) }}</div>
        <div class="stat-change">terdaftar di seluruh sekolah</div>
    </div>
    <div class="stat-card gold">
        <i class="fas fa-calendar-check stat-icon"></i>
        <div class="stat-label">Titimangsa Tanggal Rapor</div>
        <div class="stat-value">{{ number_format($stats['total_tgl_rapor_rows']) }}</div>
        <div class="stat-change">konfigurasi cetak rapor</div>
    </div>
</div>

<div class="grid grid-2" style="gap:20px;margin-bottom:20px">
    {{-- 1. Distribusi Kalender Pendidikan & Hari Libur --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3 style="margin:0"><i class="fas fa-calendar-alt" style="color:#4338CA;margin-right:8px"></i>1. Sebarkan Agenda Kalender &amp; Hari Libur Dinas</h3>
            <span class="tag" style="background:#EEF2FF;color:#4338CA">Idempoten</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('superadmin.references.push-holiday') }}">
                @csrf
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="ref-libur-tahun" class="form-label">Tahun Ajaran</label>
                        <input id="ref-libur-tahun" type="text" name="tahun_ajaran" class="form-control" value="2025/2026" required>
                    </div>
                    <div class="form-group">
                        <label for="ref-libur-jenis" class="form-label">Jenis Agenda</label>
                        <select id="ref-libur-jenis" name="jenis" class="form-control">
                            @foreach($jenisLibur as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:10px">
                    <label for="ref-libur-nama" class="form-label">Nama Hari Libur / Kegiatan Dinas <span style="color:var(--bad)">*</span></label>
                    <input id="ref-libur-nama" type="text" name="nama" class="form-control" placeholder="Contoh: Libur Semester Ganjil Sesuai Edaran Disdik" required>
                </div>
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="ref-libur-mulai" class="form-label">Tanggal Mulai</label>
                        <input id="ref-libur-mulai" type="date" name="tanggal_mulai" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="form-group">
                        <label for="ref-libur-selesai" class="form-label">Tanggal Selesai</label>
                        <input id="ref-libur-selesai" type="date" name="tanggal_selesai" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:12px">
                    <label for="ref-libur-scope" class="form-label">Sasaran Distribusi</label>
                    <select id="ref-libur-scope" name="target_scope" class="form-control" onchange="document.getElementById('pilihSekolahLibur').style.display = this.value === 'selected' ? 'block' : 'none'">
                        <option value="all">Seluruh Sekolah Aktif ({{ $stats['active_schools'] }} Sekolah)</option>
                        <option value="selected">Pilih Sekolah Tertentu...</option>
                    </select>
                    <div id="pilihSekolahLibur" style="display:none;margin-top:8px;max-height:130px;overflow-y:auto;padding:8px;border:1px solid #E2E8F0;border-radius:6px">
                        @foreach($tenants as $t)
                            <label style="display:flex;align-items:center;gap:6px;font-size:12px;margin-bottom:4px">
                                <input type="checkbox" name="tenant_ids[]" value="{{ $t->id }}">
                                <span>{{ $t->nama_sekolah }} ({{ $t->npsn }})</span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff;font-weight:700;width:100%;justify-content:center">
                    <i class="fas fa-broadcast-tower"></i> Sebarkan Kalender ke Sekolah
                </button>
            </form>
        </div>
    </div>

    {{-- 2. Distribusi Tanggal Rapor & Standar Mapel --}}
    <div style="display:flex;flex-direction:column;gap:20px">
        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-file-signature" style="color:#059669;margin-right:8px"></i>2. Seragamkan Titimangsa / Tanggal Cetak Rapor</h3>
                <span class="tag tag-ok">Edaran Dinas</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('superadmin.references.push-rapor-date') }}">
                    @csrf
                    <input type="hidden" name="target_scope" value="all">
                    <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                        <div class="form-group">
                            <label for="ref-rapor-tahun" class="form-label">Tahun Ajaran</label>
                            <input id="ref-rapor-tahun" type="text" name="tahun_ajaran" class="form-control" value="2025/2026" required>
                        </div>
                        <div class="form-group">
                            <label for="ref-rapor-semester" class="form-label">Semester</label>
                            <select id="ref-rapor-semester" name="semester" class="form-control">
                                <option value="ganjil">Ganjil</option>
                                <option value="genap">Genap</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-2" style="gap:10px;margin-bottom:12px">
                        <div class="form-group">
                            <label for="ref-rapor-tempat" class="form-label">Kota / Tempat Rapor</label>
                            <input id="ref-rapor-tempat" type="text" name="tempat" class="form-control" value="Makassar" required>
                        </div>
                        <div class="form-group">
                            <label for="ref-rapor-tanggal" class="form-label">Tanggal Pembagian Rapor</label>
                            <input id="ref-rapor-tanggal" type="date" name="tanggal" class="form-control" value="{{ now()->toDateString() }}" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm" style="background:#059669;color:#fff;font-weight:700;width:100%;justify-content:center" onclick="return confirm('Terapkan tanggal pembagian rapor ini ke seluruh sekolah aktif?')">
                        <i class="fas fa-check-double"></i> Terapkan Tanggal Rapor Serentak
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-layer-group" style="color:#D97706;margin-right:8px"></i>3. Distribusi Paket Mata Pelajaran Kurikulum Merdeka</h3>
                <span class="tag" style="background:#FEF3C7;color:#92400E">1-Klik</span>
            </div>
            <div class="card-body">
                <p style="font-size:12.5px;color:var(--muted);margin-top:0;margin-bottom:12px">
                    Menambahkan daftar mata pelajaran standar Kurikulum Merdeka ke sekolah yang baru mendaftar tanpa menghapus mata pelajaran yang sudah ada.
                </p>
                <form method="POST" action="{{ route('superadmin.references.push-subjects') }}" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap">
                    @csrf
                    <input type="hidden" name="target_scope" value="all">
                    <div class="form-group" style="flex:1;min-width:180px;margin:0">
                        <label for="ref-mapel-jenjang" class="form-label">Jenjang Kurikulum Standar</label>
                        <select id="ref-mapel-jenjang" name="jenjang" class="form-control">
                            <option value="SD">SD / MI (9 Mata Pelajaran Kurikulum Merdeka)</option>
                            <option value="SMP">SMP / MTs (11 Mata Pelajaran Kurikulum Merdeka)</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm" style="background:#D97706;color:#fff;font-weight:700" onclick="return confirm('Sebarkan standar mata pelajaran Kurikulum Merdeka ke seluruh sekolah aktif?')">
                        <i class="fas fa-paper-plane"></i> Sebarkan Standar Mapel
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- 4. Distribusi Kisi-Kisi & Benchmark Resmi TKA Kemendikdasmen (SD & SMP) --}}
<div class="card" style="margin-bottom:32px;border-left:4px solid #EA580C">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
        <h3 style="margin:0"><i class="fas fa-chart-column" style="color:#EA580C;margin-right:8px"></i>4. Distribusi Kisi-Kisi &amp; Benchmark Daya Serap TKA Kemendikdasmen (SD/MI &amp; SMP/MTs)</h3>
        <span class="tag" style="background:#FFEDD5;color:#C2410C;font-weight:700">60 Indikator Resmi 2025/2026</span>
    </div>
    <div class="card-body">
        <p style="font-size:12.5px;color:var(--muted);margin-top:0;margin-bottom:14px">
            Menyuntikkan kerangka resmi <b>Kompetensi Bahasa Indonesia &amp; Elemen Matematika</b> (beserta butir indikator soal dan acuan benchmark Kota Makassar, Sulawesi Selatan, &amp; Nasional) ke modul TKA seluruh sekolah aktif.
        </p>
        <form method="POST" action="{{ route('superadmin.references.push-tka') }}">
            @csrf
            <input type="hidden" name="target_scope" value="all">
            <div class="grid grid-4" style="gap:12px;align-items:end">
                <div class="form-group" style="margin:0">
                    <label for="ref-tka-mode" class="form-label">Mode Jenjang Sekolah</label>
                    <select id="ref-tka-mode" name="jenjang_mode" class="form-control">
                        <option value="auto">Otomatis Sesuai Jenjang Tiap Sekolah (SD / SMP)</option>
                        <option value="SD">Paksa Paket SD / MI</option>
                        <option value="SMP">Paksa Paket SMP / MTs</option>
                    </select>
                </div>
                <div class="form-group" style="margin:0">
                    <label for="ref-tka-bin" class="form-label">Override Rerata Makassar B.Indo (Opsional)</label>
                    <input id="ref-tka-bin" type="number" step="0.01" name="rerata_kab_bin" class="form-control" placeholder="Default: 62.30 (SD) / 62.64 (SMP)">
                </div>
                <div class="form-group" style="margin:0">
                    <label for="ref-tka-mat" class="form-label">Override Rerata Makassar MTK (Opsional)</label>
                    <input id="ref-tka-mat" type="number" step="0.01" name="rerata_kab_mat" class="form-control" placeholder="Default: 43.61 (SD) / 44.85 (SMP)">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm" style="background:#EA580C;color:#fff;font-weight:700;width:100%;justify-content:center" onclick="return confirm('Sebarkan kisi-kisi 60 indikator & benchmark resmi TKA Kemendikdasmen ke seluruh sekolah aktif?')">
                        <i class="fas fa-bolt"></i> Sebarkan Kerangka TKA
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
