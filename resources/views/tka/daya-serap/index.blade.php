@extends($peran === 'admin' ? 'layouts.admin-with-tabs' : 'layouts.app')

@section('title', 'Daya Serap & Benchmark Resmi TKA Kemendikdasmen - SIMANTAP')

@if($peran !== 'admin')
    @section('sidebar')
        @include($peran . '.partials.sidebar')
    @endsection
@endif

@section('page_title', 'Capaian Kompetensi (Daya Serap) & Statistik TKA')
@section('page_subtitle', 'Acuan Resmi Hasil TKA Kemendikdasmen 2025/2026: Perbandingan Sekolah vs Kota Makassar, Sulawesi Selatan & Nasional')

@section('header_actions')
    <a href="{{ route($routeExport, ['jenjang' => $report['jenjang'], 'mapel' => $report['mapel_key'], 'kelas' => $report['kelas_filter']]) }}" class="btn btn-sm" style="background:#059669;color:#fff;font-weight:700">
        <i class="fas fa-file-csv"></i> Ekspor CSV Daya Serap
    </a>
@endsection

@section('content')
@php
    $activeStat = $report['statistik_mapel'][$report['mapel_key']];
    $benchStat = $activeStat['benchmark'];
@endphp

{{-- Bar Filter & Pill Filter Aktif ala tka.kemendikdasmen.go.id/hasiltka/daya-serap --}}
<div class="card" style="margin-bottom:18px">
    <div class="card-body" style="padding:14px 18px">
        <form method="GET" action="{{ route($routeIndex) }}" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
            <input type="hidden" name="tab" value="{{ $tabMode }}">
            <div class="form-group" style="margin:0;min-width:130px">
                <label for="tka-ds-jenjang" class="form-label" style="font-size:11.5px">Jenjang TKA</label>
                <select id="tka-ds-jenjang" name="jenjang" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="SD" {{ $report['jenjang'] === 'SD' ? 'selected' : '' }}>SD / MI / Sederajat</option>
                    <option value="SMP" {{ $report['jenjang'] === 'SMP' ? 'selected' : '' }}>SMP / MTs / Sederajat</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;min-width:190px">
                <label for="tka-ds-mapel" class="form-label" style="font-size:11.5px">Mata Pelajaran Uji Resmi</label>
                <select id="tka-ds-mapel" name="mapel" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="bahasa_indonesia" {{ $report['mapel_key'] === 'bahasa_indonesia' ? 'selected' : '' }}>Bahasa Indonesia (Literasi)</option>
                    <option value="matematika" {{ $report['mapel_key'] === 'matematika' ? 'selected' : '' }}>Matematika (Numerasi)</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;min-width:150px">
                <label for="tka-ds-kelas" class="form-label" style="font-size:11.5px">Filter Rombel / Kelas</label>
                <select id="tka-ds-kelas" name="kelas" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">Semua Kelas ({{ $report['total_siswa_populasi'] }} Siswa)</option>
                    @foreach($report['daftar_kelas'] as $kls)
                        <option value="{{ $kls }}" {{ $report['kelas_filter'] === $kls ? 'selected' : '' }}>Kelas {{ $kls }}</option>
                    @endforeach
                </select>
            </div>

            <div style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap">
                <a href="{{ route($routeIndex, ['jenjang' => $report['jenjang'], 'mapel' => $report['mapel_key'], 'kelas' => $report['kelas_filter'], 'tab' => 'daya-serap']) }}"
                   class="btn btn-sm"
                   style="{{ $tabMode === 'daya-serap' ? 'background:#EA580C;color:#fff;font-weight:700' : 'background:#F8FAFC;border:1px solid #CBD5E1;color:#334155' }}">
                    <i class="fas fa-chart-column"></i> Capaian Kompetensi (Daya Serap)
                </a>
                <a href="{{ route($routeIndex, ['jenjang' => $report['jenjang'], 'mapel' => $report['mapel_key'], 'kelas' => $report['kelas_filter'], 'tab' => 'statistik']) }}"
                   class="btn btn-sm"
                   style="{{ $tabMode === 'statistik' ? 'background:#1D4ED8;color:#fff;font-weight:700' : 'background:#F8FAFC;border:1px solid #CBD5E1;color:#334155' }}">
                    <i class="fas fa-chart-simple"></i> Statistik Nilai &amp; 4 Kategori
                </a>
            </div>
        </form>

        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px;padding-top:10px;border-top:1px dashed #E2E8F0;font-size:12px">
            <span style="font-weight:700;color:#1D4ED8"><i class="fas fa-filter"></i> Filter Aktif:</span>
            <span style="padding:3px 10px;border-radius:999px;background:#FEE2E2;color:var(--bad);font-weight:700">{{ $report['jenjang'] }}</span>
            <span style="padding:3px 10px;border-radius:999px;background:#DBEAFE;color:#1E40AF;font-weight:600">{{ $report['tahun_ajaran'] }}</span>
            <span style="padding:3px 10px;border-radius:999px;background:#DCFCE7;color:#166534;font-weight:600">{{ $report['wilayah_provinsi'] }}</span>
            <span style="padding:3px 10px;border-radius:999px;background:#F3E8FF;color:#6B21A8;font-weight:600">{{ $report['wilayah_kabkota'] }}</span>
            <span style="padding:3px 10px;border-radius:999px;background:#EEF2FF;color:#3730A3;font-weight:700">{{ $report['nama_mapel'] }}</span>
            @if($report['kelas_filter'] !== '')
                <span style="padding:3px 10px;border-radius:999px;background:#FEF3C7;color:#92400E;font-weight:700">Kelas {{ $report['kelas_filter'] }}</span>
            @endif
        </div>
    </div>
</div>

{{-- Kartu KPI Ringkasan --}}
<div class="grid grid-4" style="margin-bottom:20px">
    <div class="stat-card" style="border-left:4px solid #059669">
        <i class="fas fa-user-check stat-icon" style="color:#059669"></i>
        <div class="stat-label">Peserta Terukur Sekolah</div>
        <div class="stat-value">{{ number_format($report['siswa_terukur']) }} <span style="font-size:13px;color:var(--muted)">/ {{ number_format($report['total_siswa_populasi']) }}</span></div>
        <div class="stat-change">{{ $report['kelas_filter'] !== '' ? 'Kelas '.$report['kelas_filter'] : 'Seluruh kelas aktif' }}</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #EA580C">
        <i class="fas fa-city stat-icon" style="color:#EA580C"></i>
        <div class="stat-label">Benchmark Kota Makassar</div>
        <div class="stat-value" style="color:#EA580C">{{ number_format((float) $benchStat['rerata_kab'], 2) }}</div>
        <div class="stat-change">{{ number_format($report['peserta_benchmark']['kab']) }} peserta ({{ $report['peserta_benchmark']['sekolah_kab'] }} sekolah)</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #16A34A">
        <i class="fas fa-map-location-dot stat-icon" style="color:#16A34A"></i>
        <div class="stat-label">Rerata Sulawesi Selatan</div>
        <div class="stat-value" style="color:#16A34A">{{ number_format((float) $benchStat['rerata_prov'], 2) }}</div>
        <div class="stat-change">{{ number_format($report['peserta_benchmark']['prov']) }} peserta provinsi</div>
    </div>
    <div class="stat-card" style="border-left:4px solid #2563EB">
        <i class="fas fa-flag stat-icon" style="color:#2563EB"></i>
        <div class="stat-label">Rerata Nasional</div>
        <div class="stat-value" style="color:#2563EB">{{ number_format((float) $benchStat['rerata_nas'], 2) }}</div>
        <div class="stat-change">{{ number_format($report['peserta_benchmark']['nas']) }} peserta nasional</div>
    </div>
</div>

@if($tabMode === 'statistik')
    {{-- ==================== MODE 2: STATISTIK NILAI & 4 KATEGORI RESMI (/hasiltka) ==================== --}}
    <div class="card" style="margin-bottom:20px">
        <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
            <h3 style="margin:0"><i class="fas fa-table" style="color:#1D4ED8;margin-right:8px"></i>Statistik Nilai &amp; Sebaran 4 Kategori Resmi TKA ({{ $report['jenjang'] }})</h3>
            <span class="tag" style="background:#DBEAFE;color:#1E40AF;font-weight:700">Standar Pusmendik Kemendikdasmen</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table class="table-compact" style="width:100%;font-size:12.5px">
                    <thead>
                        <tr>
                            <th>Mata Pelajaran</th>
                            <th>Satuan Pembanding</th>
                            <th style="text-align:right">Peserta</th>
                            <th style="text-align:right">Rerata</th>
                            <th style="text-align:right">Persentil 10</th>
                            <th style="text-align:right">Median</th>
                            <th style="text-align:right">Persentil 90</th>
                            <th style="text-align:right">Std. Deviasi</th>
                            <th style="text-align:center;background:#DCFCE7;color:#166534">Istimewa (&ge;95)</th>
                            <th style="text-align:center;background:#DBEAFE;color:#1E40AF">Baik</th>
                            <th style="text-align:center;background:#FEF3C7;color:#92400E">Memadai</th>
                            <th style="text-align:center;background:#FEE2E2;color:var(--bad)">Kurang</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($report['statistik_mapel'] as $mKey => $st)
                            @php $b = $st['benchmark']; @endphp
                            <tr style="background:#F0FDF4;font-weight:700">
                                <td rowspan="2" style="vertical-align:middle;font-weight:800;color:var(--navy)">{{ $st['nama_mapel'] }}</td>
                                <td><span class="tag tag-ok">Sekolah / Kelas Kami</span></td>
                                <td style="text-align:right">{{ number_format($st['jumlah_siswa']) }}</td>
                                <td style="text-align:right">{{ $st['jumlah_siswa'] > 0 ? number_format($st['rerata'], 2) : '—' }}</td>
                                <td style="text-align:right">{{ $st['jumlah_siswa'] > 0 ? number_format($st['persentil_10'], 2) : '—' }}</td>
                                <td style="text-align:right">{{ $st['jumlah_siswa'] > 0 ? number_format($st['median'], 2) : '—' }}</td>
                                <td style="text-align:right">{{ $st['jumlah_siswa'] > 0 ? number_format($st['persentil_90'], 2) : '—' }}</td>
                                <td style="text-align:right">{{ $st['jumlah_siswa'] > 0 ? number_format($st['standar_deviasi'], 2) : '—' }}</td>
                                <td style="text-align:center">{{ $st['jumlah_siswa'] > 0 ? $st['kategori_persen']['istimewa'].'%' : '—' }}</td>
                                <td style="text-align:center">{{ $st['jumlah_siswa'] > 0 ? $st['kategori_persen']['baik'].'%' : '—' }}</td>
                                <td style="text-align:center">{{ $st['jumlah_siswa'] > 0 ? $st['kategori_persen']['memadai'].'%' : '—' }}</td>
                                <td style="text-align:center">{{ $st['jumlah_siswa'] > 0 ? $st['kategori_persen']['kurang'].'%' : '—' }}</td>
                            </tr>
                            <tr>
                                <td><span class="tag" style="background:#FFF7ED;color:#C2410C">Kota Makassar (Acuan Resmi)</span></td>
                                <td style="text-align:right">{{ number_format($b['peserta_kab']) }}</td>
                                <td style="text-align:right;font-weight:700">{{ number_format($b['rerata_kab'], 2) }}</td>
                                <td style="text-align:right">{{ number_format($b['persentil_10'], 2) }}</td>
                                <td style="text-align:right">{{ number_format($b['median'], 2) }}</td>
                                <td style="text-align:right">{{ number_format($b['persentil_90'], 2) }}</td>
                                <td style="text-align:right">{{ number_format($b['standar_deviasi'], 2) }}</td>
                                <td style="text-align:center">{{ $b['kategori_kab']['istimewa'] }}%</td>
                                <td style="text-align:center">{{ $b['kategori_kab']['baik'] }}%</td>
                                <td style="text-align:center">{{ $b['kategori_kab']['memadai'] }}%</td>
                                <td style="text-align:center">{{ $b['kategori_kab']['kurang'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Panduan Deskripsi Capaian Resmi 4 Kategori --}}
    <div class="card">
        <div class="card-header">
            <h3 style="margin:0"><i class="fas fa-book-open" style="color:#059669;margin-right:8px"></i>Deskripsi Capaian Resmi TKA ({{ $report['nama_mapel'] }} — {{ $report['jenjang'] }})</h3>
        </div>
        <div class="card-body">
            <div class="grid grid-2" style="gap:14px">
                @foreach(['istimewa' => ['Istimewa (Nilai ≥ 95)', '#DCFCE7', '#166534'], 'baik' => ['Kategori Baik', '#DBEAFE', '#1E40AF'], 'memadai' => ['Kategori Memadai', '#FEF3C7', '#92400E'], 'kurang' => ['Kategori Kurang', '#FEE2E2', 'var(--bad)']] as $catKey => [$catTitle, $bg, $fg])
                    <div style="border:1px solid #E2E8F0;border-radius:10px;padding:14px">
                        <span style="display:inline-block;padding:3px 10px;border-radius:999px;background:{{ $bg }};color:{{ $fg }};font-weight:800;font-size:12px;margin-bottom:8px">{{ $catTitle }}</span>
                        <div style="font-size:13px;line-height:1.55;color:#334155">
                            {{ \App\Services\Tka\DayaSerap\TkaOfficialPredikat::narasiCapaian($report['mapel_key'], $catKey, $report['jenjang']) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@else
    {{-- ==================== MODE 1: CAPAIAN KOMPETENSI / DAYA SERAP 4 BATANG (/hasiltka/daya-serap) ==================== --}}
    <div class="grid grid-2" style="gap:20px;margin-bottom:20px">
        {{-- Tabel 1: Ringkasan Per Kompetensi / Per Elemen --}}
        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0">Ringkasan Per {{ $report['group_label'] }} — {{ $report['nama_mapel'] }}</h3>
                <span class="tag" style="background:#EEF2FF;color:#4338CA">4 Kolom Pembanding</span>
            </div>
            <div class="card-body tight">
                <div class="table-wrapper">
                    <table class="table-compact" style="width:100%;font-size:12.5px">
                        <thead>
                            <tr>
                                <th style="width:36px">No</th>
                                <th>{{ $report['group_label'] }}</th>
                                <th style="text-align:right;color:#059669">Sekolah ({{ $report['siswa_terukur'] }})</th>
                                <th style="text-align:right;color:#EA580C">Makassar</th>
                                <th style="text-align:right;color:#16A34A">Sulsel</th>
                                <th style="text-align:right;color:#2563EB">Nasional</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['groups'] as $g)
                                <tr>
                                    <td>{{ $g['no'] }}.</td>
                                    <td style="font-weight:700">{{ $g['nama'] }}</td>
                                    <td style="text-align:right;font-weight:800;color:#059669">
                                        @if($g['sekolah'] !== null)
                                            {{ number_format((float) $g['sekolah'], 2) }}%
                                            <div style="font-size:10.5px;color:{{ $g['selisih_kab'] >= 0 ? '#059669' : 'var(--bad)' }}">
                                                {{ $g['selisih_kab'] >= 0 ? '+' : '' }}{{ number_format((float) $g['selisih_kab'], 2) }}% vs Mks
                                            </div>
                                        @else
                                            <span style="color:var(--muted);font-weight:500">Belum uji</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right;font-weight:700">{{ number_format((float) $g['kab'], 2) }}%</td>
                                    <td style="text-align:right">{{ number_format((float) $g['prov'], 2) }}%</td>
                                    <td style="text-align:right">{{ number_format((float) $g['nas'], 2) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($report['siswa_terukur'] === 0)
                    <div style="padding:12px 14px;background:#FFFBEB;border-top:1px solid #FDE68A;font-size:12px;color:#92400E">
                        <i class="fas fa-info-circle"></i> Belum ada rekaman nilai/simulasi {{ $report['nama_mapel'] }} pada filter kelas ini. Begitu nilai e-Rapor, asesmen diagnostik, atau simulasi TKA masuk, batang <b>Sekolah Kami</b> otomatis terhitung!
                    </div>
                @endif
            </div>
        </div>

        {{-- Grafik Batang Komparatif 4 Seri --}}
        <div class="card">
            <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
                <h3 style="margin:0">Grafik Per {{ $report['group_label'] }} (%)</h3>
                <div style="display:flex;gap:10px;font-size:11px;font-weight:700;flex-wrap:wrap">
                    <span style="color:#0D9488"><i class="fas fa-square"></i> Sekolah</span>
                    <span style="color:#EA580C"><i class="fas fa-square"></i> Kota Makassar</span>
                    <span style="color:#16A34A"><i class="fas fa-square"></i> Sulsel</span>
                    <span style="color:#2563EB"><i class="fas fa-square"></i> Nasional</span>
                </div>
            </div>
            <div class="card-body">
                <div style="display:grid;grid-template-columns:repeat({{ count($report['groups']) }}, minmax(0, 1fr));gap:16px;align-items:end;min-height:210px;padding-top:20px;border-bottom:2px solid #334155">
                    @foreach($report['groups'] as $g)
                        <div style="display:flex;flex-direction:column;align-items:center;height:190px;justify-content:flex-end">
                            <div style="display:flex;align-items:flex-end;gap:6px;height:165px;width:100%;justify-content:center">
                                @php
                                    $bars = [
                                        ['val' => $g['sekolah'], 'color' => '#0D9488', 'label' => 'Sekolah'],
                                        ['val' => $g['kab'], 'color' => '#F97316', 'label' => 'Makassar'],
                                        ['val' => $g['prov'], 'color' => '#16A34A', 'label' => 'Sulsel'],
                                        ['val' => $g['nas'], 'color' => '#2563EB', 'label' => 'Nasional'],
                                    ];
                                @endphp
                                @foreach($bars as $bar)
                                    @if($bar['val'] !== null)
                                        <div style="display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;width:22%">
                                            <span style="font-size:10px;font-weight:800;color:{{ $bar['color'] }};margin-bottom:3px">{{ number_format((float) $bar['val'], 1) }}%</span>
                                            <div title="{{ $bar['label'] }}: {{ number_format((float) $bar['val'], 2) }}%"
                                                 style="width:100%;max-width:26px;height:{{ max(6, min(100, round((float) $bar['val']))) }}%;background:{{ $bar['color'] }};border-radius:4px 4px 0 0"></div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <div style="display:grid;grid-template-columns:repeat({{ count($report['groups']) }}, minmax(0, 1fr));gap:12px;margin-top:8px;text-align:center;font-size:12px;font-weight:700;color:#1E293B">
                    @foreach($report['groups'] as $g)
                        <div>{{ $g['nama'] }}</div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Radar 5 Indikator Prioritas Penguatan --}}
    @if(!empty($report['prioritas_penguatan']))
        <div class="card" style="margin-bottom:20px;border-left:4px solid #D97706">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-bullseye" style="color:#D97706;margin-right:8px"></i>5 Indikator Daya Serap Terendah (Prioritas Klinik/Remedial Kelas)</h3>
                <span class="tag tag-warn">Fokus Penguatan Guru</span>
            </div>
            <div class="card-body" style="padding:12px 18px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:10px">
                    @foreach($report['prioritas_penguatan'] as $weak)
                        <div style="padding:10px 12px;background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;font-size:12px">
                            <div style="font-weight:800;color:#92400E;margin-bottom:3px">Butir ({{ $weak['butir'] }}) • {{ $weak['nama_group'] }}</div>
                            <div style="color:#334155;line-height:1.4;margin-bottom:6px">{{ $weak['teks'] }}</div>
                            <div style="font-weight:700;font-size:11.5px">
                                Sekolah: <b>{{ $weak['sekolah'] !== null ? number_format((float) $weak['sekolah'], 2).'%' : '—' }}</b> &bull;
                                Makassar: <b>{{ number_format((float) $weak['kab'], 2) }}%</b>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- Tabel 2: Hierarki Detail 30 Indikator + Modal Contoh Soal --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
            <h3 style="margin:0"><i class="fas fa-sitemap" style="color:#4338CA;margin-right:8px"></i>Hierarki Detail Indikator &amp; Contoh Soal TKA ({{ $report['nama_mapel'] }} — {{ $report['jenjang'] }})</h3>
            <span class="tag" style="background:#FFF7ED;color:#C2410C">Klik "Lihat Soal" untuk Bedah Indikator</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table class="table-compact" style="width:100%;font-size:12.5px">
                    <thead>
                        <tr>
                            <th>Hierarki ({{ $report['group_label'] }} &rarr; Sub &rarr; Indikator)</th>
                            <th style="text-align:right;width:105px;color:#059669">Sekolah</th>
                            <th style="text-align:right;width:105px;color:#EA580C">Makassar</th>
                            <th style="text-align:right;width:105px;color:#16A34A">Provinsi</th>
                            <th style="text-align:right;width:105px;color:#2563EB">Nasional</th>
                            <th style="text-align:center;width:115px">Contoh Soal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($report['groups'] as $grp)
                            <tr style="background:#EEF2FF;font-weight:800;color:#1E1B4B">
                                <td>{{ $grp['no'] }}. {{ $grp['nama'] }}</td>
                                <td style="text-align:right">{{ $grp['sekolah'] !== null ? number_format((float) $grp['sekolah'], 2).'%' : '—' }}</td>
                                <td style="text-align:right">{{ number_format((float) $grp['kab'], 2) }}%</td>
                                <td style="text-align:right">{{ number_format((float) $grp['prov'], 2) }}%</td>
                                <td style="text-align:right">{{ number_format((float) $grp['nas'], 2) }}%</td>
                                <td></td>
                            </tr>
                            @foreach($grp['subgroups'] as $sub)
                                <tr style="background:#F8FAFC;font-weight:700;color:#334155">
                                    <td style="padding-left:20px">{{ $sub['nama'] }}</td>
                                    <td style="text-align:right">{{ $sub['sekolah'] !== null ? number_format((float) $sub['sekolah'], 2).'%' : '—' }}</td>
                                    <td style="text-align:right">{{ number_format((float) $sub['kab'], 2) }}%</td>
                                    <td style="text-align:right">{{ number_format((float) $sub['prov'], 2) }}%</td>
                                    <td style="text-align:right">{{ number_format((float) $sub['nas'], 2) }}%</td>
                                    <td></td>
                                </tr>
                                @foreach($sub['items'] as $it)
                                    @php
                                        $modalPayload = [
                                            'group_label' => $report['group_label'],
                                            'group_nama' => $grp['nama'],
                                            'sub_nama' => $sub['nama'],
                                            'indikator' => $it['teks'].' ('.$it['butir'].')',
                                            'soal' => $grp['contoh_soal'],
                                        ];
                                    @endphp
                                    <tr>
                                        <td style="padding-left:34px">
                                            &bull; {{ $it['teks'] }} <b>({{ $it['butir'] }})</b>
                                            @if($it['perlu_penguatan'])
                                                <span class="badge badge-warning" style="font-size:10px;margin-left:4px">Perlu Penguatan</span>
                                            @endif
                                        </td>
                                        <td style="text-align:right;font-weight:700;color:{{ ($it['selisih_kab'] ?? 0) < 0 ? 'var(--bad)' : '#059669' }}">
                                            {{ $it['sekolah'] !== null ? number_format((float) $it['sekolah'], 2).'%' : '—' }}
                                        </td>
                                        <td style="text-align:right;font-weight:600">{{ number_format((float) $it['kab'], 2) }}%</td>
                                        <td style="text-align:right">{{ number_format((float) $it['prov'], 2) }}%</td>
                                        <td style="text-align:right">{{ number_format((float) $it['nas'], 2) }}%</td>
                                        <td style="text-align:center">
                                            <button type="button"
                                                    class="btn btn-xs"
                                                    style="background:#FFF7ED;border:1px solid #FDBA74;color:#C2410C;font-weight:700"
                                                    data-soal='@json($modalPayload)'
                                                    onclick="bukaModalSoalTka(this)">
                                                <i class="fas fa-eye"></i> Lihat Soal
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

{{-- Modal Detail Indikator & Contoh Soal ala Portal Pusmendik --}}
<div id="modalContohSoalTka" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:9999;align-items:center;justify-content:center;padding:16px">
    <div style="background:#fff;border-radius:14px;max-width:680px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 50px rgba(0,0,0,0.25)">
        <div style="padding:16px 20px;border-bottom:1px solid #E2E8F0;display:flex;align-items:center;justify-content:space-between">
            <h3 style="margin:0;font-size:16px;color:#1E1B4B"><i class="fas fa-book-open-reader" style="color:#EA580C;margin-right:8px"></i>Detail Indikator &amp; Contoh Soal TKA</h3>
            <button type="button" class="btn btn-xs btn-ghost" onclick="tutupModalSoalTka()" aria-label="Tutup modal contoh soal"><i class="fas fa-times"></i></button>
        </div>
        <div style="padding:18px 20px">
            <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:12px;font-size:12.5px;margin-bottom:14px">
                <div><span style="color:var(--muted)" id="mdlGroupLabel">Kompetensi</span>: <b id="mdlGroupNama"></b></div>
                <div style="margin-top:4px"><span style="color:var(--muted)">Subkompetensi / Subelemen</span>: <b id="mdlSubNama"></b></div>
                <div style="margin-top:4px"><span style="color:var(--muted)">Indikator</span>: <b id="mdlIndikator" style="color:#4338CA"></b></div>
            </div>

            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px">
                <code id="mdlKodeSoal" style="font-size:12px;background:#EEF2FF;color:#312E81;padding:3px 8px;border-radius:4px;font-weight:700"></code>
                <span id="mdlBentukSoal" style="background:#FFEDD5;color:#C2410C;padding:4px 10px;border-radius:999px;font-size:11.5px;font-weight:800"></span>
            </div>

            <div id="mdlWacana" style="background:#FFFBEB;border-left:4px solid #F59E0B;padding:12px 14px;border-radius:6px;font-size:13px;line-height:1.6;margin-bottom:12px;color:#1E293B"></div>
            <div id="mdlPertanyaan" style="font-weight:700;font-size:13.5px;margin-bottom:10px;color:#0F172A"></div>
            <div id="mdlOpsiContainer" style="font-size:13px"></div>
        </div>
        <div style="padding:12px 20px;border-top:1px solid #E2E8F0;display:flex;justify-content:flex-end">
            <button type="button" class="btn btn-sm" style="background:#334155;color:#fff" onclick="tutupModalSoalTka()">Tutup</button>
        </div>
    </div>
</div>

<script>
function bukaModalSoalTka(btn) {
    const data = JSON.parse(btn.getAttribute('data-soal') || '{}');
    document.getElementById('mdlGroupLabel').textContent = data.group_label || 'Kompetensi';
    document.getElementById('mdlGroupNama').textContent = data.group_nama || '-';
    document.getElementById('mdlSubNama').textContent = data.sub_nama || '-';
    document.getElementById('mdlIndikator').textContent = data.indikator || '-';

    const soal = data.soal || {};
    document.getElementById('mdlKodeSoal').textContent = soal.kode_soal || '-';
    document.getElementById('mdlBentukSoal').textContent = 'Bentuk Soal: ' + (soal.bentuk || 'Pilihan Ganda');
    document.getElementById('mdlWacana').textContent = soal.wacana || '';
    document.getElementById('mdlPertanyaan').textContent = soal.pertanyaan || '';

    const box = document.getElementById('mdlOpsiContainer');
    box.innerHTML = '';

    if (Array.isArray(soal.pernyataan) && soal.pernyataan.length > 0) {
        const tbl = document.createElement('table');
        tbl.style.cssText = 'width:100%;border-collapse:collapse;font-size:12.5px';
        tbl.innerHTML = '<thead><tr style="background:#F1F5F9"><th style="border:1px solid #CBD5E1;padding:8px;text-align:left">Pernyataan</th><th style="border:1px solid #CBD5E1;padding:8px;width:70px;text-align:center">Benar</th><th style="border:1px solid #CBD5E1;padding:8px;width:70px;text-align:center">Salah</th></tr></thead>';
        const tb = document.createElement('tbody');
        soal.pernyataan.forEach(function (p) {
            const tr = document.createElement('tr');
            const td1 = document.createElement('td');
            td1.style.cssText = 'border:1px solid #CBD5E1;padding:8px';
            td1.textContent = p;
            tr.appendChild(td1);
            tr.insertAdjacentHTML('beforeend', '<td style="border:1px solid #CBD5E1;padding:8px;text-align:center"><input type="radio" disabled></td><td style="border:1px solid #CBD5E1;padding:8px;text-align:center"><input type="radio" disabled></td>');
            tb.appendChild(tr);
        });
        tbl.appendChild(tb);
        box.appendChild(tbl);
    } else if (Array.isArray(soal.opsi)) {
        const ul = document.createElement('div');
        ul.style.cssText = 'display:flex;flex-direction:column;gap:6px';
        soal.opsi.forEach(function (op) {
            const d = document.createElement('div');
            d.style.cssText = 'padding:8px 12px;border:1px solid #E2E8F0;border-radius:6px;background:#F8FAFC';
            d.textContent = op;
            ul.appendChild(d);
        });
        box.appendChild(ul);
    }

    document.getElementById('modalContohSoalTka').style.display = 'flex';
}

function tutupModalSoalTka() {
    document.getElementById('modalContohSoalTka').style.display = 'none';
}
</script>
@endsection
