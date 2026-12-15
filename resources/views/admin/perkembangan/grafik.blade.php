@extends('layouts.admin-with-tabs')

@section('title', 'Grafik Nilai Rapor - SIMANTAP')

@section('page_title', 'Grafik Nilai Rapor')
@section('page_subtitle', 'Sebaran predikat dan rata-rata per kelas')

@section('content')
    <div class="card" style="margin-bottom:16px">
        <div class="card-body">
            <form action="{{ route('admin.perkembangan.grafik') }}" method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div style="flex:1;min-width:180px">
                    <label for="fld-perkembangan-grafik-kelas" style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Pilih Kelas</label>
                    <select id="fld-perkembangan-grafik-kelas" name="kelas" onchange="this.form.submit()" style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px">
                        <option value="">Semua Kelas</option>
                        @foreach($kelasList as $k)
                            <option value="{{ $k }}" {{ $kelasFilter === $k ? 'selected' : '' }}>{{ $k }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="flex:1.5;min-width:220px">
                    <label for="fld-perkembangan-grafik-siswa" style="font-weight:600;font-size:13px;display:block;margin-bottom:6px">Pilih Siswa (Riwayat Smt 1–12)</label>
                    <select id="fld-perkembangan-grafik-siswa" name="siswa_id" onchange="this.form.submit()" style="width:100%;padding:8px 12px;border:1px solid #E4E7EC;border-radius:8px">
                        <option value="">Semua Siswa (Rekap Kelas)</option>
                        @foreach(($siswaList ?? collect()) as $sw)
                            <option value="{{ $sw->id }}" {{ ($siswaId ?? null) == $sw->id ? 'selected' : '' }}>{{ $sw->nama_peserta_didik }} ({{ $sw->kelas ?? '-' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                    @if($kelasFilter || ($siswaId ?? null))
                        <a href="{{ route('admin.perkembangan.grafik') }}" class="btn btn-sm btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    @if(!empty($siswaTerpilih))
        <div class="card" style="margin-bottom:16px">
            <div class="card-header">
                <h3>Riwayat Nilai Rapor — {{ $siswaTerpilih->nama_peserta_didik }} ({{ $siswaTerpilih->kelas ?? '-' }})</h3>
                <span class="tag tag-mut">{{ $riwayatMapel->count() }} mapel</span>
            </div>
            <div class="card-body">
                @if($riwayatMapel->isNotEmpty())
                    <div style="display:grid;gap:8px;margin-bottom:16px">
                        @foreach($riwayatMapel as $rm)
                            @php $pct = min(100, max(0, (float) ($rm['rata'] ?? 0))); @endphp
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                                <span style="min-width:170px;max-width:210px;font-size:12.5px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $rm['mapel'] }}</span>
                                <div style="flex:1;min-width:140px;background:#EEF2F6;border-radius:6px;height:18px;overflow:hidden">
                                    <div style="width:{{ $pct }}%;background:linear-gradient(90deg,#741212,#059669);height:18px;border-radius:6px;display:flex;align-items:center;justify-content:flex-end;padding-right:8px;font-size:10.5px;font-weight:700;color:#fff">
                                        {{ $rm['rata'] ?? '-' }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                    <th style="padding:10px 12px;text-align:center;width:45px">No</th>
                                    <th style="padding:10px 12px;text-align:left">Nama Mapel</th>
                                    @for($s = 1; $s <= 12; $s++)
                                        <th style="padding:10px 8px;text-align:center;font-size:11px">Smt. {{ $s }}</th>
                                    @endfor
                                    <th style="padding:10px 12px;text-align:center">Rata-Rata</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($riwayatMapel as $idx => $rm)
                                    <tr>
                                        <td style="padding:9px 12px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                        <td style="padding:9px 12px;border-bottom:1px solid #E4E7EC"><b>{{ $rm['mapel'] }}</b></td>
                                        @for($s = 1; $s <= 12; $s++)
                                            <td style="padding:9px 8px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $rm['slots'][$s] !== null ? number_format($rm['slots'][$s], 2) : '-' }}</td>
                                        @endfor
                                        <td style="padding:9px 12px;border-bottom:1px solid #E4E7EC;text-align:center"><b>{{ $rm['rata'] !== null ? number_format($rm['rata'], 2) : '-' }}</b></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p style="font-size:13px;color:#667085">Belum ada riwayat nilai rapor untuk siswa ini.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Total nilai</div><div class="value">{{ $total }}</div></div>
        @foreach(['A', 'B', 'C', 'D'] as $p)
            <div class="stat"><div class="label">Predikat {{ $p }}</div><div class="value">{{ $sebaran[$p]['jumlah'] }} ({{ $sebaran[$p]['persen'] }}%)</div></div>
        @endforeach
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Sebaran Predikat{{ $kelasFilter ? ' — ' . $kelasFilter : '' }}</h3>
        </div>
        <div class="card-body">
            @foreach(['A' => 'var(--ok)', 'B' => 'var(--navy)', 'C' => '#B8860B', 'D' => 'var(--bad)'] as $p => $warna)
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">
                    <b style="width:20px">{{ $p }}</b>
                    <div style="flex:1;background:#EEF2F6;border-radius:6px;height:18px">
                        <div style="width:{{ $sebaran[$p]['persen'] }}%;background:{{ $warna }};height:18px;border-radius:6px"></div>
                    </div>
                    <span style="font-size:12px;color:#667085;width:110px;text-align:right">{{ $sebaran[$p]['jumlah'] }} ({{ $sebaran[$p]['persen'] }}%)</span>
                </div>
            @endforeach
            @if(!$total)
                <p style="font-size:13px;color:#667085">Belum ada nilai e-rapor{{ $kelasFilter ? ' untuk kelas ini' : '' }}.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Rata-rata per Kelas</h3>
        </div>
        <div class="card-body tight">
            @if($perKelas->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kelas</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Jumlah</th>
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Rata-rata</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $maksKelas = max(1, $perKelas->max('rata')); @endphp
                            @foreach($perKelas as $k)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC"><b>{{ $k['kelas'] }}</b></td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $k['jumlah'] }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <div style="display:flex;align-items:center;gap:10px">
                                            <div style="flex:1;background:#EEF2F6;border-radius:6px;height:14px">
                                                <div style="width:{{ round($k['rata'] / $maksKelas * 100) }}%;background:var(--navy);height:14px;border-radius:6px"></div>
                                            </div>
                                            <b style="width:50px;text-align:right">{{ $k['rata'] }}</b>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <div class="icon">📊</div>
                    <h4>Belum ada data</h4>
                </div>
            @endif
        </div>
    </div>
@endsection

