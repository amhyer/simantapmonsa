@extends('layouts.app')

@section('title', 'Kehadiran Anak - SIMANTAP')

@section('sidebar')
    @include('ortu.partials.sidebar')
@endsection

@section('page_title', 'Kehadiran Anak')
@section('page_subtitle', 'Rekap kehadiran di sekolah')

@section('content')
    @if(!$anak)
        <div class="card">
            <div class="card-body">
                <div class="empty">
                    <div class="icon">👪</div>
                    <b>Belum ada anak terhubung</b>
                    <div>Hubungi guru untuk mendapatkan akses ke data anak Anda.</div>
                </div>
            </div>
        </div>
    @else
        <div class="card" style="margin-bottom:16px">
            <div class="card-body" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
                <span class="avatar avatar-lg">{{ substr($anak->nama_peserta_didik, 0, 2) }}</span>
                <div style="flex:1;min-width:190px">
                    <div style="font-size:11.5px;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:#667085">Kehadiran</div>
                    <div style="font-size:19px;font-weight:800;letter-spacing:-.4px">{{ $anak->nama_peserta_didik }}</div>
                    <div style="font-size:13px;color:#667085">{{ $anak->kelas }}</div>
                </div>
                <div style="text-align:right">
                    <div style="font-size:11.5px;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:#667085">Persentase Hadir</div>
                    <div style="font-size:34px;font-weight:800;letter-spacing:-1.5px;line-height:1.1;color:{{ $persentase >= 90 ? '#12805C' : ($persentase >= 75 ? '#B8860B' : 'var(--bad)') }}">{{ $total ? $persentase . '%' : '—' }}</div>
                </div>
            </div>
        </div>

        <p style="font-size:12px;color:#667085">Persentase berdasarkan hari yang sudah dicatat, bukan seluruh hari efektif sekolah.</p>
        @include('ortu.partials.pilih-anak', ['route' => 'ortu.kehadiran.index', 'terpilih' => $anak, 'anakList' => $anakList])
        <div class="card" style="margin:16px 0">
            <div class="card-header"><h3>Pengajuan izin / sakit</h3></div>
            <div class="card-body">
                <p style="font-size:13px;color:#667085;margin-bottom:12px">Ajukan untuk hari ini atau tujuh hari sebelumnya. Kehadiran berubah hanya setelah wali kelas menyetujui. Jangan tulis rincian diagnosis atau data medis yang tidak diperlukan.</p>
                <form method="POST" action="{{ route('ortu.kehadiran.izin.store') }}" style="display:grid;gap:12px">
                    @csrf
                    <input type="hidden" name="siswa_id" value="{{ $anak->id }}">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
                        <div class="form-group" style="margin-bottom:0">
                            <label class="form-label" for="izin-tanggal" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px">Tanggal</label>
                            <input id="izin-tanggal" class="form-control" type="date" name="tanggal" min="{{ today()->subDays(7)->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('tanggal', today()->toDateString()) }}" required style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;background:#fff">
                        </div>
                        <div class="form-group" style="margin-bottom:0">
                            <label class="form-label" for="izin-jenis" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px">Jenis</label>
                            <select id="izin-jenis" class="form-control" name="jenis" style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;background:#fff"><option value="I" @selected(old('jenis') === 'I')>Izin</option><option value="S" @selected(old('jenis') === 'S')>Sakit</option></select>
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom:0">
                        <label class="form-label" for="izin-alasan" style="display:block;font-size:12.5px;font-weight:600;margin-bottom:4px">Alasan</label>
                        <input id="izin-alasan" class="form-control" name="alasan" maxlength="500" value="{{ old('alasan') }}" placeholder="Contoh: Acara keluarga atau istirahat di rumah" required style="width:100%;padding:8px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;background:#fff">
                    </div>
                    @if($errors->any()) <div role="alert" style="color:var(--bad);font-size:13px">{{ $errors->first() }}</div> @endif
                    <div><button class="btn btn-primary btn-sm" type="submit">Kirim ke wali kelas</button></div>
                </form>
                @if($pengajuan->isNotEmpty())
                    <div class="table-wrapper table-mobile-cards"><table><thead><tr><th>Tanggal</th><th>Jenis</th><th>Status</th><th>Catatan wali</th></tr></thead><tbody>
                    @foreach($pengajuan as $item)
                        <tr><td data-label="Tanggal">{{ $item->tanggal->format('d/m/Y') }}</td><td data-label="Jenis">{{ $item->jenis === 'S' ? 'Sakit' : 'Izin' }}</td><td data-label="Status">{{ ucfirst($item->status) }}</td><td data-label="Catatan wali">{{ $item->catatan_pemeriksa ?? '—' }}</td></tr>
                    @endforeach
                    </tbody></table></div>
                @endif
            </div>
        </div>
        @php
            $totalSakit = $kehadiran->where('status', 'S')->count();
            $totalIzin = $kehadiran->where('status', 'I')->count();
            $totalAlpha = $kehadiran->where('status', 'A')->count();
        @endphp

        <div class="grid grid-4" style="margin-bottom:20px">
            <div class="stat-card ok">
                <i class="fas fa-check-circle stat-icon"></i>
                <div class="stat-label">Hadir</div>
                <div class="stat-value">{{ $totalHadir }}</div>
                <div class="stat-change">dari {{ $total }} hari tercatat</div>
            </div>
            <div class="stat-card gold">
                <i class="fas fa-procedures stat-icon"></i>
                <div class="stat-label">Sakit</div>
                <div class="stat-value">{{ $totalSakit }}</div>
                <div class="stat-change">hari</div>
            </div>
            <div class="stat-card primary">
                <i class="fas fa-file-medical stat-icon"></i>
                <div class="stat-label">Izin</div>
                <div class="stat-value">{{ $totalIzin }}</div>
                <div class="stat-change">hari</div>
            </div>
            <div class="stat-card bad">
                <i class="fas fa-times-circle stat-icon"></i>
                <div class="stat-label">Alpha</div>
                <div class="stat-value">{{ $totalAlpha }}</div>
                <div class="stat-change">hari</div>
            </div>
        </div>

        <div class="grid grid-2" style="margin-bottom:20px">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-chart-pie" style="margin-right:8px;color:var(--navy)"></i>Distribusi Kehadiran</h3>
                </div>
                <div class="card-body">
                    <div class="chart-container small">
                        <canvas id="chartKehadiran"></canvas>
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-chart-bar" style="margin-right:8px;color:var(--gold)"></i>Kehadiran per Bulan</h3>
                </div>
                <div class="card-body">
                    <div class="chart-container small">
                        <canvas id="chartBulanan"></canvas>
                    </div>
                </div>
            </div>
        </div>

        @if($kehadiran->count())
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-list" style="margin-right:8px;color:var(--navy)"></i>Riwayat Kehadiran</h3>
                    <span class="tag tag-primary">{{ $total }} hari tercatat</span>
                </div>
                <div class="card-body tight">
                    <div class="table-wrapper table-mobile-cards">
                        <table>
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Hari</th>
                                    <th style="text-align:center">Status</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($kehadiran->take(30) as $item)
                                    @php
                                        $statusInfo = match($item->status) {
                                            'H' => ['label' => 'Hadir', 'class' => 'tag-ok'],
                                            'S' => ['label' => 'Sakit', 'class' => 'tag-warn'],
                                            'I' => ['label' => 'Izin', 'class' => 'tag-primary'],
                                            'A' => ['label' => 'Alpha', 'class' => 'tag-bad'],
                                            default => ['label' => $item->status, 'class' => 'tag-mut'],
                                        };
                                        $hari = \Carbon\Carbon::parse($item->tanggal)->translatedFormat('l');
                                    @endphp
                                    <tr>
                                        <td data-label="Tanggal">{{ \Carbon\Carbon::parse($item->tanggal)->translatedFormat('d M Y') }}</td>
                                        <td data-label="Hari">{{ $hari }}</td>
                                        <td data-label="Status" style="text-align:center">
                                            <span class="tag {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span>
                                        </td>
                                        <td data-label="Keterangan">{{ $item->keterangan ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-body">
                    <div class="empty-state">
                        <div class="icon">🗓️</div>
                        <h4>Belum ada data kehadiran</h4>
                        <p>Data kehadiran dari guru akan muncul di sini.</p>
                    </div>
                </div>
            </div>
        @endif

        @push('scripts')
        @vite('resources/js/charts.js')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const ctx1 = document.getElementById('chartKehadiran').getContext('2d');
                new Chart(ctx1, {
                    type: 'doughnut',
                    data: {
                        labels: ['Hadir', 'Sakit', 'Izin', 'Alpha'],
                        datasets: [{
                            data: [{{ $totalHadir }}, {{ $totalSakit }}, {{ $totalIzin }}, {{ $totalAlpha }}],
                            backgroundColor: ['#12805C', '#B8860B', '#1F3864', getComputedStyle(document.documentElement).getPropertyValue('--bad').trim()],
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

                @php
                    $bulanData = $kehadiran->groupBy(function($item) {
                        return \Carbon\Carbon::parse($item->tanggal)->format('Y-m');
                    })->map(function($items) {
                        $total = $items->count();
                        $hadir = $items->where('status', 'H')->count();
                        return $total > 0 ? round($hadir / $total * 100, 1) : 0;
                    })->sortKeys()->toArray();
                @endphp

                if (Object.keys(<x-chart-data :value="$bulanData" />).length) {
                    const ctx2 = document.getElementById('chartBulanan').getContext('2d');
                    const bulanLabels = <x-chart-data :value="array_keys($bulanData)" />;
                    const bulanValues = <x-chart-data :value="array_values($bulanData)" />;
                    new Chart(ctx2, {
                        type: 'bar',
                        data: {
                            labels: bulanLabels.map(b => {
                                const [y, m] = b.split('-');
                                const bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                                return bulan[parseInt(m)] + ' ' + y;
                            }),
                            datasets: [{
                                label: '% Hadir',
                                data: bulanValues,
                                backgroundColor: bulanValues.map(v => v >= 90 ? 'rgba(18,128,92,0.75)' : (v >= 75 ? 'rgba(184,134,11,0.75)' : 'rgba(180,35,24,0.75)')),
                                borderColor: bulanValues.map(v => v >= 90 ? '#12805C' : (v >= 75 ? '#B8860B' : getComputedStyle(document.documentElement).getPropertyValue('--bad').trim())),
                                borderWidth: 1.5,
                                borderRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { min: 0, max: 100, grid: { color: '#EDF0F5' }, ticks: { callback: v => v + '%' } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            });
        </script>
        @endpush
    @endif
@endsection
