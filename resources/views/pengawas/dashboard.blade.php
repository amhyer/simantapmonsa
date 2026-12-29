@extends('layouts.app')

@section('title', 'Radar Mutu Satuan Pendidikan — Pengawas Sekolah')
@section('page_title', 'Radar Mutu & Pendampingan Pengawas Sekolah')
@section('page_subtitle', ($sekolah->nama_sekolah ?? 'Satuan Pendidikan Binaan') . ' · Kec. ' . ($activeKecamatan ?? 'Belum Diisi') . ' · Tahun Ajaran ' . $tahunAjaran . ' · Semester ' . $semester)

@section('sidebar')
    @include('pengawas.partials.sidebar')
@endsection

@section('header_actions')
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:nowrap">
        <a href="{{ route('pengawas.visitasi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester, 'target_tenant_id' => $activeTenantId]) }}" class="btn btn-sm btn-ghost" style="white-space:nowrap">
            <i class="fas fa-clipboard-list"></i> + Visitasi
        </a>
        <a href="{{ route('pengawas.laporan.pdf', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="white-space:nowrap">
            <i class="fas fa-file-pdf"></i> Laporan PDF
        </a>
    </div>
@endsection

@section('content')
    {{-- Filter Konteks & Pemilih Kecamatan / Sekolah Binaan --}}
    <div class="card" style="margin-bottom:16px">
        <div class="card-body" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px">
            <form method="GET" action="{{ route('pengawas.dashboard') }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <span style="font-size:12px;font-weight:700;color:var(--txt-2, #344054)"><i class="fas fa-calendar-alt"></i> Periode Pemantauan:</span>
                <input type="text" name="tahun_ajaran" value="{{ $tahunAjaran }}" placeholder="2026/2027"
                       style="width:110px;padding:7px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                <select name="semester" style="padding:7px 10px;border:1px solid var(--line, #D0D5DD);border-radius:8px;font-size:13px">
                    <option value="1" {{ $semester === 1 ? 'selected' : '' }}>Semester 1 (Ganjil)</option>
                    <option value="2" {{ $semester === 2 ? 'selected' : '' }}>Semester 2 (Genap)</option>
                </select>
                <button type="submit" class="btn btn-sm">Terapkan</button>
            </form>

            @if($sekolahBinaanList->count() > 1)
                <form method="POST" action="{{ route('pengawas.sekolah.ganti') }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    @csrf
                    @if(count($kecamatanList) > 1)
                        <label for="pengawas-filter-kecamatan" style="font-size:12px;font-weight:700;color:#175CD3"><i class="fas fa-map-marker-alt"></i> Kecamatan:</label>
                        <select id="pengawas-filter-kecamatan" style="padding:7px 10px;border:1px solid #84CAFF;border-radius:8px;font-size:13px">
                            <option value="">Semua Kecamatan ({{ count($kecamatanList) }})</option>
                            @foreach($kecamatanList as $kec)
                                <option value="{{ $kec }}" {{ $activeKecamatan === $kec ? 'selected' : '' }}>Kec. {{ $kec }}</option>
                            @endforeach
                        </select>
                    @endif
                    <label for="pengawas-select-sekolah" style="font-size:12px;font-weight:700;color:#175CD3"><i class="fas fa-school"></i> Sekolah Binaan:</label>
                    <select id="pengawas-select-sekolah" name="tenant_id" onchange="this.form.submit()" style="padding:7px 10px;border:1px solid #84CAFF;border-radius:8px;font-size:13px;font-weight:600">
                        @foreach($sekolahBinaanList as $sb)
                            <option value="{{ $sb['id'] }}" data-kecamatan="{{ $sb['kecamatan'] }}" {{ (int) $activeTenantId === (int) $sb['id'] ? 'selected' : '' }}>
                                {{ $sb['nama_sekolah'] }} — Kec. {{ $sb['kecamatan'] }}{{ $sb['npsn'] ? ' (' . $sb['npsn'] . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
    </div>

    {{-- Catatan Ruang Lingkup Privasi Pengawas --}}
    <div style="margin-bottom:14px;padding:10px 14px;border-radius:10px;border:1px solid var(--line, #E2E8F0);background:var(--surface-2, #F8FAFC);font-size:12.5px;color:var(--txt-2, #475467);display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:space-between">
        <div>
            <i class="fas fa-user-shield" style="color:#175CD3;margin-right:6px"></i>
            <strong>Ruang Lingkup Pengawas:</strong> Menampilkan sasaran <strong>Kepala Sekolah</strong> dan <strong>Guru</strong> pada sekolah binaan lintas kecamatan. Daftar nama individu siswa tidak ditampilkan pada akun Pengawas.
        </div>
        <a href="{{ route('pengawas.visitasi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}" style="font-size:12px;font-weight:600;color:#175CD3;text-decoration:none;white-space:nowrap">
            Observasi Lintas Sekolah &amp; Kecamatan &rarr;
        </a>
    </div>

    {{-- 4 Indikator Utama Radar Mutu Satuan Pendidikan --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:16px">
        <div class="card" style="border-left:4px solid #175CD3">
            <div class="card-body" style="padding:16px">
                <div style="font-size:12px;color:var(--muted, #667085);font-weight:600">Indeks Kesehatan Akademik</div>
                <div style="font-size:26px;font-weight:800;color:#175CD3;margin-top:4px">{{ $kpi['indeks_kesehatan'] }}%</div>
                <div style="font-size:11px;color:var(--muted, #667085);margin-top:4px">Gabungan Kelengkapan PM, SLA Kepsek &amp; Verifikasi</div>
            </div>
        </div>
        <div class="card" style="border-left:4px solid #027A48">
            <div class="card-body" style="padding:16px">
                <div style="font-size:12px;color:var(--muted, #667085);font-weight:600">Kesiapan Pembelajaran Mendalam</div>
                <div style="font-size:26px;font-weight:800;color:#027A48;margin-top:4px">{{ $kpi['rata_kelengkapan_pm'] }}%</div>
                <div style="font-size:11px;color:var(--muted, #667085);margin-top:4px">Rata-rata kelengkapan 9 dokumen ({{ $kpi['total_guru'] }} Guru)</div>
            </div>
        </div>
        <div class="card" style="border-left:4px solid #B54708">
            <div class="card-body" style="padding:16px">
                <div style="font-size:12px;color:var(--muted, #667085);font-weight:600">SLA Supervisi Kepala Sekolah</div>
                <div style="font-size:26px;font-weight:800;color:#B54708;margin-top:4px">{{ $kpi['sla_supervisi_kepsek'] }}%</div>
                <div style="font-size:11px;color:var(--muted, #667085);margin-top:4px">{{ $kpi['disetujui_kepsek'] }} Disetujui · {{ $kpi['revisi_kepsek'] }} Revisi · {{ $kpi['menunggu_kepsek'] }} Menunggu</div>
            </div>
        </div>
        <div class="card" style="border-left:4px solid #6941C6">
            <div class="card-body" style="padding:16px">
                <div style="font-size:12px;color:var(--muted, #667085);font-weight:600">Verifikasi &amp; Visitasi Pengawas</div>
                <div style="font-size:26px;font-weight:800;color:#6941C6;margin-top:4px">{{ $kpi['persen_verifikasi_pengawas'] }}%</div>
                <div style="font-size:11px;color:var(--muted, #667085);margin-top:4px">{{ $kpi['terverifikasi_pengawas'] }} Terverifikasi · {{ $kpi['total_visitasi'] }} Visitasi (Skor {{ $kpi['rata_skor_visitasi'] }}/4)</div>
            </div>
        </div>
    </div>

    {{-- Statistik Kepengawasan (Tanpa Daftar Siswa) --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px">
        <div class="card"><div class="card-body" style="padding:12px"><div style="font-size:11px;color:var(--muted, #667085)">Sekolah Binaan</div><div style="font-size:20px;font-weight:700">{{ max(1, $sekolahBinaanList->count()) }}</div></div></div>
        <div class="card"><div class="card-body" style="padding:12px"><div style="font-size:11px;color:var(--muted, #667085)">Kepala Sekolah Sasaran</div><div style="font-size:20px;font-weight:700">{{ $kepsekList->count() }}</div></div></div>
        <div class="card"><div class="card-body" style="padding:12px"><div style="font-size:11px;color:var(--muted, #667085)">Guru Diobservasi Kepsek</div><div style="font-size:20px;font-weight:700;color:#027A48">{{ $guruTerobservasiKepsek->count() }}</div></div></div>
        <div class="card"><div class="card-body" style="padding:12px"><div style="font-size:11px;color:var(--muted, #667085)">Total Guru Aktif</div><div style="font-size:20px;font-weight:700">{{ $kpi['total_guru'] }}</div></div></div>
        <div class="card"><div class="card-body" style="padding:12px"><div style="font-size:11px;color:var(--muted, #667085)">Realisasi Jurnal Mengajar</div><div style="font-size:20px;font-weight:700">{{ $kpi['total_jurnal'] }}</div></div></div>
    </div>

    {{-- Bagian 1: Kepala Sekolah yang Akan Diobservasi --}}
    <div class="card" style="margin-bottom:16px">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <strong><i class="fas fa-user-tie" style="color:#175CD3;margin-right:6px"></i> Kepala Sekolah yang Akan Diobservasi</strong>
            <span style="font-size:12px;color:var(--muted, #667085)">{{ $sekolah->nama_sekolah ?? 'Satuan Pendidikan Binaan' }} · Kec. {{ $activeKecamatan }}</span>
        </div>
        <div class="card-body" style="padding:0">
            @if($kepsekList->isEmpty())
                <div style="padding:20px;text-align:center;color:var(--muted, #667085)">Belum ada akun atau nama Kepala Sekolah tercatat pada sekolah binaan ini.</div>
            @else
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Nama Kepala Sekolah</th>
                                <th>Sekolah &amp; Kecamatan</th>
                                <th>Status Observasi Pengawas</th>
                                <th style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($kepsekList as $ks)
                                <tr>
                                    <td>
                                        <div style="font-weight:600">{{ $ks['nama_lengkap'] }}</div>
                                        @if($ks['nip'] !== '')
                                            <div style="font-size:11px;color:var(--muted, #667085)">NIP. {{ $ks['nip'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div>{{ $sekolah->nama_sekolah ?? 'Satuan Pendidikan Binaan' }}</div>
                                        <div style="font-size:11px;color:var(--muted, #667085)">Kec. {{ $activeKecamatan }}</div>
                                    </td>
                                    <td style="white-space:nowrap">
                                        @if($ks['jumlah_visitasi'] > 0)
                                            <span class="badge badge-success">Sudah Diobservasi ({{ $ks['jumlah_visitasi'] }}x)</span>
                                            @if($ks['terakhir_visitasi'])
                                                <div style="font-size:11px;color:var(--muted, #667085);margin-top:2px">Terakhir: {{ $ks['terakhir_visitasi'] }}</div>
                                            @endif
                                        @else
                                            <span class="badge badge-warning">Siap Diobservasi</span>
                                        @endif
                                    </td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('pengawas.visitasi.index', array_filter([
                                            'tahun_ajaran' => $tahunAjaran,
                                            'semester' => $semester,
                                            'kecamatan' => $activeKecamatan,
                                            'target_tenant_id' => $activeTenantId,
                                            'sasaran_id' => $ks['id'],
                                            'jenis_pendampingan' => 'supervisi_manajerial',
                                        ], fn ($v) => $v !== null && $v !== '')) }}" class="btn btn-sm">
                                            <i class="fas fa-clipboard-check"></i> Observasi Kepsek
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Bagian 2: Guru yang Sudah Diobservasi oleh Kepala Sekolah --}}
    <div class="card" style="margin-bottom:16px">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <strong><i class="fas fa-chalkboard-teacher" style="color:#027A48;margin-right:6px"></i> Guru yang Sudah Diobservasi oleh Kepala Sekolah ({{ $guruTerobservasiKepsek->count() }})</strong>
            <a href="{{ route('pengawas.supervisi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester, 'cakupan' => 'sudah_kepsek']) }}" class="btn btn-sm btn-ghost">
                Buka Matriks Lengkap &rarr;
            </a>
        </div>
        <div class="card-body" style="padding:0">
            @if($guruTerobservasiKepsek->isEmpty())
                <div style="padding:20px;text-align:center;color:var(--muted, #667085)">Belum ada guru yang disupervisi/diobservasi oleh Kepala Sekolah pada periode ini. Anda tetap dapat mengobservasi guru secara langsung melalui daftar di bawah atau menu E-Visitasi.</div>
            @else
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width:42px">No</th>
                                <th>Nama Guru</th>
                                <th style="text-align:center">Kelengkapan 9 Dokumen PM</th>
                                <th>Hasil Observasi Kepsek</th>
                                <th>Status Verifikasi Pengawas</th>
                                <th style="text-align:right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($guruTerobservasiKepsek->take(15) as $i => $row)
                                @php $sup = $row['supervisi']; @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        <div style="font-weight:600">{{ $row['guru']->nama_lengkap }}</div>
                                        @if($row['guru']->kelas_mata_pelajaran)
                                            <div style="font-size:11px;color:var(--muted, #667085)">{{ $row['guru']->kelas_mata_pelajaran }}</div>
                                        @endif
                                    </td>
                                    <td style="text-align:center;font-weight:700;white-space:nowrap;color:{{ $row['persen'] >= 80 ? '#027A48' : ($row['persen'] >= 50 ? '#B54708' : 'var(--bad)') }}">
                                        {{ $row['persen'] }}% ({{ $row['terisi'] }}/9)
                                    </td>
                                    <td style="white-space:nowrap"><span class="badge {{ $row['status_badge'] }}">{{ $row['status_label'] }}</span></td>
                                    <td style="white-space:nowrap">
                                        <span class="badge {{ $sup ? $sup->statusPengawasBadge() : 'badge-warning' }}">
                                            {{ $sup ? $sup->statusPengawasLabel() : 'Menunggu Verifikasi Pengawas' }}
                                        </span>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('pengawas.supervisi.show', ['guru' => $row['guru']->uuid, 'tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}"
                                           class="btn btn-sm btn-ghost">
                                            <i class="fas fa-search"></i> Verifikasi
                                        </a>
                                        <a href="{{ route('pengawas.visitasi.index', array_filter([
                                            'tahun_ajaran' => $tahunAjaran,
                                            'semester' => $semester,
                                            'kecamatan' => $activeKecamatan,
                                            'target_tenant_id' => $activeTenantId,
                                            'sasaran_id' => $row['guru']->id,
                                            'jenis_pendampingan' => 'supervisi_akademik',
                                        ], fn ($v) => $v !== null && $v !== '')) }}"
                                           class="btn btn-sm">
                                            <i class="fas fa-clipboard-check"></i> Observasi
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Bagian 3: Guru Lainnya di Sekolah Ini (Dapat Diobservasi Langsung oleh Pengawas) --}}
    @if($guruBelumDiobservasiKepsek->isNotEmpty())
        <div class="card" style="margin-bottom:16px">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                <strong><i class="fas fa-users" style="color:#B54708;margin-right:6px"></i> Guru Lainnya di Sekolah Ini — Dapat Diobservasi Langsung oleh Pengawas ({{ $guruBelumDiobservasiKepsek->count() }})</strong>
                <a href="{{ route('pengawas.supervisi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}" class="btn btn-sm btn-ghost">
                    Lihat Semua Guru &rarr;
                </a>
            </div>
            <div class="card-body" style="padding:0">
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width:42px">No</th>
                                <th>Nama Guru</th>
                                <th style="text-align:center">Kelengkapan 9 Dokumen PM</th>
                                <th>Status Supervisi Kepsek</th>
                                <th style="text-align:right">Aksi Observasi Pengawas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($guruBelumDiobservasiKepsek->take(15) as $i => $row)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        <div style="font-weight:600">{{ $row['guru']->nama_lengkap }}</div>
                                        @if($row['guru']->kelas_mata_pelajaran)
                                            <div style="font-size:11px;color:var(--muted, #667085)">{{ $row['guru']->kelas_mata_pelajaran }}</div>
                                        @endif
                                    </td>
                                    <td style="text-align:center;font-weight:700;white-space:nowrap;color:{{ $row['persen'] >= 80 ? '#027A48' : ($row['persen'] >= 50 ? '#B54708' : 'var(--bad)') }}">
                                        {{ $row['persen'] }}% ({{ $row['terisi'] }}/9)
                                    </td>
                                    <td style="white-space:nowrap"><span class="badge {{ $row['status_badge'] }}">{{ $row['status_label'] }}</span></td>
                                    <td style="text-align:right;white-space:nowrap">
                                        <a href="{{ route('pengawas.supervisi.show', ['guru' => $row['guru']->uuid, 'tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}"
                                           class="btn btn-sm btn-ghost">
                                            <i class="fas fa-search"></i> Periksa
                                        </a>
                                        <a href="{{ route('pengawas.visitasi.index', array_filter([
                                            'tahun_ajaran' => $tahunAjaran,
                                            'semester' => $semester,
                                            'kecamatan' => $activeKecamatan,
                                            'target_tenant_id' => $activeTenantId,
                                            'sasaran_id' => $row['guru']->id,
                                            'jenis_pendampingan' => 'supervisi_akademik',
                                        ], fn ($v) => $v !== null && $v !== '')) }}"
                                           class="btn btn-sm">
                                            <i class="fas fa-clipboard-check"></i> Observasi Guru
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- Riwayat E-Visitasi & Observasi Kelas Terbaru --}}
    <div class="card">
        <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
            <strong>Riwayat E-Visitasi &amp; Observasi Terbaru (Sekolah Aktif)</strong>
            <a href="{{ route('pengawas.visitasi.index', ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester]) }}" class="btn btn-sm btn-ghost">
                Kelola Visitasi Lintas Sekolah &rarr;
            </a>
        </div>
        <div class="card-body" style="padding:0">
            @if($visitasiTerbaru->isEmpty())
                <div style="padding:24px;text-align:center;color:var(--muted, #667085)">Belum ada catatan visitasi / observasi pada semester ini.</div>
            @else
                <div class="table-wrapper">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Jenis Pendampingan</th>
                                <th>Sasaran Diobservasi</th>
                                <th style="text-align:center">Skor Rubrik PM</th>
                                <th>Predikat</th>
                                <th style="text-align:right">Berita Acara PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($visitasiTerbaru as $v)
                                <tr>
                                    <td style="white-space:nowrap">{{ $v->tanggal_visitasi->format('d/m/Y') }}</td>
                                    <td>{{ $v->jenisLabel() }}</td>
                                    <td>
                                        <span class="badge {{ $v->guru?->peran === 'kepsek' ? 'badge-info' : ($v->guru ? 'badge-success' : 'badge-warning') }}" style="margin-right:4px">
                                            {{ $v->sasaranPeranLabel() }}
                                        </span>
                                        <span style="font-weight:600">{{ $v->sasaranNamaLabel() }}</span>
                                    </td>
                                    <td style="text-align:center;font-weight:700">{{ $v->rataRataSkor() }} / 4.00</td>
                                    <td><span class="badge badge-info">{{ $v->predikatObservasi() }}</span></td>
                                    <td style="text-align:right">
                                        <a href="{{ route('pengawas.visitasi.pdf', $v->uuid) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-ghost">
                                            <i class="fas fa-file-pdf"></i> PDF
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    @if($sekolahBinaanList->count() > 1 && count($kecamatanList) > 1)
        <script>
            (function () {
                var kecSel = document.getElementById('pengawas-filter-kecamatan');
                var sekSel = document.getElementById('pengawas-select-sekolah');
                if (!kecSel || !sekSel) return;
                var allOptions = Array.prototype.slice.call(sekSel.options);
                kecSel.addEventListener('change', function () {
                    var chosen = kecSel.value;
                    allOptions.forEach(function (opt) {
                        var match = !chosen || opt.getAttribute('data-kecamatan') === chosen;
                        opt.hidden = !match;
                        opt.disabled = !match;
                    });
                    var selectedOpt = sekSel.options[sekSel.selectedIndex];
                    if (selectedOpt && selectedOpt.hidden) {
                        var firstVisible = allOptions.find(function (opt) { return !opt.hidden; });
                        if (firstVisible) {
                            sekSel.value = firstVisible.value;
                            sekSel.form.submit();
                        }
                    }
                });
            })();
        </script>
    @endif
@endsection
