<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Statistik TKA Nasional — {{ platformBrandName() }}</title>
    <meta name="description" content="Pantau statistik nasional Tes Kemampuan Akademik (TKA) Kemendikdasmen per jenjang, status, moda, dan provinsi melalui {{ platformBrandName() }}.">
    <link rel="canonical" href="{{ route('tka.statistik') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    {{-- Font Awesome & gaya lokal dibundel sendiri via Vite — bukan dari
        jsdelivr / cdnjs. Lihat resources/css/tka-statistik.css --}}
    @vite('resources/css/tka-statistik.css')
    @vite('resources/js/charts.js')
    <style>
        :root { --navy: #1F3864; --gold: #B8860B; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8f9fa; }
        html[data-theme="dark"] body { background: #0f172a; color: #f1f5f9; }
        html[data-theme="dark"] .card { background: #1e293b !important; color: #f1f5f9; border: 1px solid #334155 !important; }
        html[data-theme="dark"] .card-header { background: #162033 !important; border-color: #334155 !important; color: #f8fafc; }
        html[data-theme="dark"] h3, html[data-theme="dark"] h4, html[data-theme="dark"] h5, html[data-theme="dark"] h6, html[data-theme="dark"] a { color: #f8fafc !important; }
        html[data-theme="dark"] .text-muted { color: #94a3b8 !important; }
        html[data-theme="dark"] .table { color: #e2e8f0; }
        html[data-theme="dark"] .table td, html[data-theme="dark"] .table th { border-color: #334155; }
    </style>
    <script>try{if(window.localStorage.getItem('simantap-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>

@php
    $peserta = $tka['peserta'] ?? null;
    $total = $peserta['total'] ?? [];
    $rekap = $peserta['rekap'] ?? [];
    $tanggal = $peserta['tanggal'] ?? [];
    $capes = $peserta['capes'] ?? [];
    $lastUpdate = $tka['last_update'] ?? '-';
    $fmtNum = function ($val) {
        $clean = is_string($val) ? str_replace('.', '', $val) : $val;
        return (int) $clean;
    };
@endphp

<main id="tka-statistik" class="py-5">
    <div class="container">
        <div class="text-center mb-4">
            <a href="/" style="text-decoration:none;color:var(--navy)"><i class="fas fa-arrow-left"></i> Kembali ke Beranda</a>
            <h1 class="font-weight-bold mt-2" style="color:var(--navy)">Statistik TKA Nasional</h1>
            <p class="text-muted">Data Tes Kemampuan Akademik — Tahun 2026 dari tka.kemendikdasmen.go.id</p>
            @if($lastUpdate !== '-')
                <small class="text-muted">Pembaruan Terakhir: {{ $lastUpdate }}</small>
            @endif
        </div>

        @if(isset($tka['error']))
            <div class="alert alert-warning text-center">
                <i class="fas fa-exclamation-triangle"></i>
                Data TKA belum tersedia. Silakan coba lagi nanti.
            </div>
        @else
            <div class="row mb-4">
                <div class="col-sm-3">
                    <div class="card border-0 shadow-sm text-center">
                        <div class="card-body">
                            <div class="bg-primary mx-auto mb-2" style="width:50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center">
                                <i class="fas fa-building text-white"></i>
                            </div>
                            <h4 class="fw-bold mb-0" style="color:var(--navy)">{{ formatAngka($fmtNum($total['jm_sek_daftar'] ?? 0)) }}</h4>
                            <small class="text-muted">Satuan Pendidikan</small>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="card border-0 shadow-sm text-center">
                        <div class="card-body">
                            <div class="bg-info mx-auto mb-2" style="width:50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center">
                                <i class="fas fa-user text-white"></i>
                            </div>
                            <h4 class="fw-bold mb-0" style="color:var(--navy)">{{ formatAngka($fmtNum($total['jm_pes_t'] ?? 0)) }}</h4>
                            <small class="text-muted">Calon Peserta</small>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="card border-0 shadow-sm text-center">
                        <div class="card-body">
                            <div class="bg-success mx-auto mb-2" style="width:50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center">
                                <i class="fas fa-user-check text-white"></i>
                            </div>
                            <h4 class="fw-bold mb-0" style="color:var(--navy)">{{ formatAngka($fmtNum($total['jm_daftar_t'] ?? 0)) }}</h4>
                            <small class="text-muted">Pendaftar Lengkap</small>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="card border-0 shadow-sm text-center">
                        <div class="card-body">
                            <div class="bg-warning mx-auto mb-2" style="width:50px;height:50px;border-radius:50%;display:flex;align-items:center;justify-content:center">
                                <i class="fas fa-user-times text-white"></i>
                            </div>
                            <h4 class="fw-bold mb-0" style="color:var(--navy)">{{ formatAngka($fmtNum($total['jm_tidak'] ?? 0)) }}</h4>
                            <small class="text-muted">Belum Lengkap</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-sm-6">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <h6 class="text-center fw-bold">Grafik Calon Peserta Harian</h6>
                            <canvas role="img" aria-label="Calon peserta per hari, data tersedia dalam tabel harian" id="tka-chart-capes-harian" height="200"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <h6 class="text-center fw-bold">Grafik Pendaftar Harian (Kumulatif)</h6>
                            <canvas role="img" aria-label="Jumlah kumulatif pendaftar, data tersedia dalam tabel harian" id="tka-chart-kumulatif" height="200"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            @include('landing.partials.tka-daily')

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Rekap Pendaftaran per Jenjang</h6>
                    <div class="table-wrapper">
                        <table class="table table-bordered table-striped table-sm">
                            <thead style="background:var(--navy);color:#fff">
                                <tr>
                                    <th class="text-center" rowspan="2">No</th>
                                    <th class="text-center" rowspan="2">Jenjang</th>
                                    <th class="text-center" colspan="2">Satuan Pendidikan</th>
                                    <th class="text-center" colspan="3">Calon Peserta</th>
                                    <th class="text-center" colspan="3">Pendaftar Lengkap</th>
                                </tr>
                                <tr>
                                    <th class="text-center">Jumlah</th>
                                    <th class="text-center">Mendaftar</th>
                                    <th class="text-center">L</th>
                                    <th class="text-center">P</th>
                                    <th class="text-center">Jumlah</th>
                                    <th class="text-center">L</th>
                                    <th class="text-center">P</th>
                                    <th class="text-center">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rekap as $i => $row)
                                    <tr>
                                        <td class="text-center">{{ $i + 1 }}</td>
                                        <td>{{ $row['nm_jenjang'] ?? '-' }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_sek'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_sek_daftar'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_pes_l'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_pes_p'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_pes_t'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_daftar_l'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_daftar_p'] ?? 0)) }}</td>
                                        <td class="text-end">{{ formatAngka($fmtNum($row['jm_daftar_t'] ?? 0)) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="text-center text-muted">Data belum tersedia</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var labels = @json($tanggal['label'] ?? []);
    var dataHarian = @json($capes['data'] ?? []);
    var dataKumulatif = @json($tanggal['kumulatif'] ?? []);

    if (labels.length > 0 && typeof Chart !== 'undefined') {
        var canvas1 = document.getElementById('tka-chart-capes-harian');
        if (canvas1) {
            new Chart(canvas1, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Calon Peserta',
                        data: dataHarian,
                        borderColor: '#1F3864',
                        backgroundColor: 'rgba(31,56,100,0.1)',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 3
                    }]
                },
                options: { responsive: true, plugins: { legend: { display: false } } }
            });
        }

        var canvas2 = document.getElementById('tka-chart-kumulatif');
        if (canvas2) {
            new Chart(canvas2, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Kumulatif',
                        data: dataKumulatif,
                        borderColor: '#28a745',
                        backgroundColor: 'rgba(40,167,69,0.1)',
                        fill: true,
                        tension: 0.4,
                        pointRadius: 3
                    }]
                },
                options: { responsive: true, plugins: { legend: { display: false } } }
            });
        }
    }
});
</script>

</body>
</html>
