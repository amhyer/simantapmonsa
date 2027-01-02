@extends('layouts.app')

@section('title', 'Laporan & Rapor - SIMANTAP')

@section('sidebar')
    @include('guru.partials.sidebar')
@endsection

@section('page_title', 'Laporan & Rapor')
@section('page_subtitle', 'Rekap nilai seluruh siswa')

@section('header_actions')
    <a href="{{ route('guru.laporan.pdf', array_filter(['kelas' => $kelasFilter, 'semester_id' => $semesterId, 'mata_pelajaran' => $mapelFilter])) }}" class="btn btn-primary btn-sm" target="_blank">
        <i class="fas fa-file-pdf" style="margin-right:6px"></i>Download PDF
    </a>
    <button type="button" onclick="window.print()" class="btn btn-ghost btn-sm"><i class="fas fa-print" style="margin-right:6px"></i>Cetak</button>
@endsection

@section('content')
    <div class="guru-laporan-print">
    @php $kkmGuru = (int) getKKM(auth()->id()); @endphp
    <form method="GET" action="{{ route('guru.laporan.index') }}" style="margin-bottom:20px">
        <div class="card">
            <div class="card-body" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
                <div style="flex:1;min-width:150px">
                    <label class="form-label" for="fld-guru-laporan-kelas">Kelas</label>
                    <select id="fld-guru-laporan-kelas" name="kelas" onchange="this.form.submit()" class="form-control w-100">
                        <option value="">Semua Kelas</option>
                        @foreach($allKelas as $k)
                            <option value="{{ $k }}" {{ $kelasFilter == $k ? 'selected' : '' }}>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1;min-width:150px">
                    <label class="form-label" for="fld-guru-laporan-semester-id">Semester</label>
                    <select id="fld-guru-laporan-semester-id" name="semester_id" onchange="this.form.submit()" class="form-control w-100">
                        <option value="">Semua Semester</option>
                        @foreach($allSemesters as $s)
                            <option value="{{ $s->id }}" {{ $semesterId == $s->id ? 'selected' : '' }}>{{ $s->nama_semester ?? $s->id }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1;min-width:150px">
                    <label class="form-label" for="fld-guru-laporan-mata-pelajaran">Mata Pelajaran</label>
                    <select id="fld-guru-laporan-mata-pelajaran" name="mata_pelajaran" onchange="this.form.submit()" class="form-control w-100">
                        <option value="">Semua Mapel</option>
                        @foreach($allMapel as $m)
                            <option value="{{ $m }}" {{ $mapelFilter == $m ? 'selected' : '' }}>{{ $m }}</option>
                        @endforeach
                    </select>
                </div>
                @if($kelasFilter || $semesterId || $mapelFilter)
                    <a href="{{ route('guru.laporan.index') }}" class="btn btn-ghost btn-sm" style="margin-bottom:0">
                        <i class="fas fa-times" style="margin-right:4px"></i>Reset
                    </a>
                @endif
            </div>
        </div>
    </form>

    <div class="grid grid-4" style="margin-bottom:20px">
        <div class="stat-card primary">
            <i class="fas fa-users stat-icon"></i>
            <div class="stat-label">Total Siswa</div>
            <div class="stat-value">{{ $stats['total_siswa'] }}</div>
            <div class="stat-change">Aktif</div>
        </div>
        <div class="stat-card {{ $stats['rata_nilai'] >= $kkmGuru ? 'ok' : ($stats['rata_nilai'] > 0 ? 'bad' : 'primary') }}">
            <i class="fas fa-chart-line stat-icon"></i>
            <div class="stat-label">Rata-rata Nilai</div>
            <div class="stat-value">{{ $stats['rata_nilai'] > 0 ? formatAngka($stats['rata_nilai'], 1) : '—' }}</div>
            <div class="stat-change">KKM: {{ $kkmGuru }}</div>
        </div>
        <div class="stat-card ok">
            <i class="fas fa-check-circle stat-icon"></i>
            <div class="stat-label">Tuntas</div>
            <div class="stat-value">{{ $stats['tuntas'] }}</div>
            <div class="stat-change">{{ $stats['belum_tuntas'] }} belum tuntas · {{ $stats['belum_dinilai'] }} belum dinilai</div>
        </div>
        <div class="stat-card {{ $stats['rata_kehadiran'] >= 90 ? 'ok' : ($stats['rata_kehadiran'] >= 75 ? 'gold' : 'bad') }}">
            <i class="fas fa-calendar-check stat-icon"></i>
            <div class="stat-label">Rata-rata Kehadiran</div>
            <div class="stat-value">{{ $stats['rata_kehadiran'] }}%</div>
            <div class="stat-change">{{ $stats['total_siswa'] > 0 ? round($stats['rata_kehadiran'] * 0.01 * 200) : 0 }} / 200 hari</div>
        </div>
    </div>

    <div class="grid grid-2" style="margin-bottom:20px">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--navy)"></i>Distribusi Predikat</h3>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="chartPredikat"></canvas>
                </div>
            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--gold)"></i>Rata-rata per Mata Pelajaran</h3>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="chartMapel"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-table" style="margin-right:8px;color:var(--navy)"></i>Data Laporan Siswa</h3>
            <span class="tag tag-mut">{{ count($dataLaporan) }} siswa</span>
        </div>
        <div class="card-body tight">
            @if(count($dataLaporan))
                <div class="table-wrapper" role="region" aria-label="Data Laporan Siswa" tabindex="0">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Siswa</th>
                                <th style="text-align:center">NIS</th>
                                <th style="text-align:center">Kelas</th>
                                <th style="text-align:right">Nilai Akhir</th>
                                <th style="text-align:center">Predikat</th>
                                <th style="text-align:center">Mapel</th>
                                <th style="text-align:right">Kehadiran</th>
                                <th style="text-align:center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($dataLaporan as $i => $data)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        <div style="display:flex;align-items:center;gap:11px">
                                            <span class="avatar">{{ substr($data['siswa']->nama_peserta_didik, 0, 2) }}</span>
                                            <b>{{ $data['siswa']->nama_peserta_didik }}</b>
                                        </div>
                                    </td>
                                    <td style="text-align:center">{{ $data['siswa']->nis }}</td>
                                    <td style="text-align:center">{{ $data['siswa']->kelas }}</td>
                                    <td style="text-align:right">
                                        <b style="font-size:15px;{{ ($data['nilai_akhir'] ?? 0) >= $kkmGuru ? 'color:var(--ok)' : (($data['nilai_akhir'] ?? 0) > 0 ? 'color:var(--bad)' : '') }}">
                                            {{ ($data['nilai_akhir'] ?? 0) > 0 ? formatAngka($data['nilai_akhir'], 1) : '—' }}
                                        </b>
                                    </td>
                                    <td style="text-align:center">
                                        @if($data['predikat'])
                                            <span class="tag {{ $data['predikat']['kelas'] }}">{{ $data['predikat']['huruf'] }} · {{ $data['predikat']['label'] }}</span>
                                        @else
                                            <span class="tag tag-mut">—</span>
                                        @endif
                                    </td>
                                    <td style="text-align:center">
                                        @if($data['nilai_per_mapel']->count())
                                            <span style="font-size:12px;color:var(--muted)">{{ $data['nilai_per_mapel']->count() }} mapel</span>
                                        @else
                                            <span class="tag tag-mut">—</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right">
                                        <span style="{{ $data['kehadiran_persen'] >= 90 ? 'color:var(--ok)' : ($data['kehadiran_persen'] >= 75 ? 'color:var(--gold)' : 'color:var(--bad)') }}">
                                            <b>{{ $data['kehadiran_persen'] }}%</b>
                                        </span>
                                    </td>
                                    <td style="text-align:center">
                                        @if(($data['nilai_akhir'] ?? 0) >= $kkmGuru)
                                            <span class="tag tag-ok">Tuntas</span>
                                        @elseif(($data['nilai_akhir'] ?? 0) > 0)
                                            <span class="tag tag-bad">Belum Tuntas</span>
                                        @else
                                            <span class="tag tag-mut">Belum Dinilai</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @php
                    $firstLaporan = collect($dataLaporan)->first();
                    $detailNilai = $firstLaporan !== null ? ($firstLaporan['nilai_per_mapel'] ?? collect()) : collect();
                @endphp
                @if(count($dataLaporan) > 0 && $detailNilai->count() > 0)
                    <div style="margin-top:20px;padding:0 16px 16px">
                        <h3 style="font-size:14px;font-weight:700;margin-bottom:12px;color:var(--text)">
                            <i class="fas fa-layer-group" style="margin-right:6px;color:var(--navy)"></i>Detail Nilai per Mata Pelajaran
                        </h3>
                        <div class="table-wrapper" role="region" aria-label="Detail Nilai per Mata Pelajaran" tabindex="0">
                            <table style="width:100%;border-collapse:collapse">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Siswa</th>
                                        @php
                                            $allMapels = collect($dataLaporan)->flatMap(fn($d) => $d['nilai_per_mapel']->pluck('nama'))->unique()->sort()->values();
                                        @endphp
                                        @foreach($allMapels as $m)
                                            <th style="text-align:center">{{ $m }}</th>
                                        @endforeach
                                        <th style="text-align:right">Rata-rata</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($dataLaporan as $i => $data)
                                        <tr>
                                            <td>{{ $i + 1 }}</td>
                                            <td><b>{{ $data['siswa']->nama_peserta_didik }}</b></td>
                                            @foreach($allMapels as $m)
                                                @php
                                                    $mapelData = $data['nilai_per_mapel']->firstWhere('nama', $m);
                                                @endphp
                                                <td style="text-align:center">
                                                    @if($mapelData)
                                                        <b style="color:{{ $mapelData['rata_rata'] >= $kkmGuru ? 'var(--ok)' : 'var(--bad)' }}">{{ $mapelData['rata_rata'] }}</b>
                                                        <span style="font-size:10.5px;color:var(--muted)"> ({{ $mapelData['predikat'] }})</span>
                                                    @else
                                                        <span style="color:var(--muted)">—</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td style="text-align:right">
                                                <b style="font-size:14px">{{ formatAngka($data['nilai_akhir'], 1) }}</b>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @else
                <div class="empty-state">
                    <div class="icon" style="color:var(--navy)"><i class="fas fa-print"></i></div>
                    <h4>Belum ada data laporan</h4>
                    <p>Masukkan nilai siswa untuk melihat laporan.</p>
                </div>
            @endif
        </div>
    </div>
    </div>

    @push('scripts')
    @vite('resources/js/charts.js')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const kkm = {{ $kkmGuru }};
            const predikatLabels = ['A', 'B', 'C', 'D'];
            const predikatValues = [
                {{ $predikatDistribusi['A'] }},
                {{ $predikatDistribusi['B'] }},
                {{ $predikatDistribusi['C'] }},
                {{ $predikatDistribusi['D'] }}
            ];
            const predikatColors = ['rgba(18,128,92,0.75)', 'rgba(31,56,100,0.75)', 'rgba(184,134,11,0.75)', 'rgba(180,35,24,0.75)'];

            const ctx1 = document.getElementById('chartPredikat').getContext('2d');
            new Chart(ctx1, {
                type: 'bar',
                data: {
                    labels: predikatLabels,
                    datasets: [{
                        label: 'Jumlah Siswa',
                        data: predikatValues,
                        backgroundColor: predikatColors,
                        borderColor: predikatColors.map(c => c.replace('0.75', '1')),
                        borderWidth: 1.5,
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { min: 0, grid: { color: '#EDF0F5' }, ticks: { stepSize: 1 } },
                        x: { grid: { display: false } }
                    }
                }
            });

            @php
                $mapelAgg = collect($dataLaporan)->flatMap(fn($d) => $d['nilai_per_mapel'])
                    ->groupBy('nama')
                    ->map(fn($items) => round($items->avg('rata_rata'), 1))
                    ->sortDesc()
                    ->take(10);
            @endphp

            @if($mapelAgg->count())
                const mapelLabels = <x-chart-data :value="$mapelAgg->keys()->toArray()" />;
                const mapelValues = <x-chart-data :value="$mapelAgg->values()->toArray()" />;

                const ctx2 = document.getElementById('chartMapel').getContext('2d');
                new Chart(ctx2, {
                    type: 'bar',
                    data: {
                        labels: mapelLabels,
                        datasets: [{
                            label: 'Rata-rata',
                            data: mapelValues,
                            backgroundColor: mapelValues.map(v => v >= kkm ? 'rgba(18,128,92,0.75)' : 'rgba(180,35,24,0.75)'),
                            borderColor: mapelValues.map(v => v >= kkm ? '#12805C' : getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()),
                            borderWidth: 1.5,
                            borderRadius: 6
                        }, {
                            label: 'KKM',
                            data: Array(mapelLabels.length).fill(kkm),
                            type: 'line',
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
            @endif
        });
    </script>
    @endpush
@endsection
