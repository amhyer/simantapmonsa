@extends('layouts.admin-with-tabs')

@section('title', 'Mapping Mapel Ijazah - SIMANTAP')

@section('page_title', 'Mapping Mapel Ijazah')
@section('page_subtitle', 'Atur mata pelajaran, kelompok, dan urutan tampil pada Transkrip Nilai Ijazah')

@section('content')
    @include('admin.partials.subtabs', [
        'label' => 'Pengaturan Transkrip Ijazah',
        'items' => [
            ['route' => 'admin.transkrip.setting', 'label' => 'Setting Transkrip', 'icon' => 'fas fa-cog'],
            ['route' => 'admin.transkrip.nomor', 'label' => 'Nomor Ijazah', 'icon' => 'fas fa-id-card'],
            ['route' => 'admin.transkrip.mapping-mapel', 'label' => 'Mapping Mapel Ijazah', 'icon' => 'fas fa-random'],
            ['route' => 'admin.transkrip.input', 'label' => 'Input Nilai', 'icon' => 'fas fa-edit'],
            ['route' => 'admin.transkrip.import', 'label' => 'Import Nilai', 'icon' => 'fas fa-file-upload'],
            ['route' => 'admin.transkrip.cetak', 'label' => 'Cetak Transkrip', 'icon' => 'fas fa-print'],
        ],
    ])
    <div style="margin-bottom:16px;padding:12px 16px;border-radius:10px;background:#EEF4FF;border:1px solid #C7D7FE;color:#1E3A8A;font-size:13px">
        <i class="fas fa-info-circle" style="margin-right:6px"></i>
        Silakan aktifkan dan tentukan <strong>Mapel Transkrip (Ya)</strong> untuk mata pelajaran yang ditampilkan pada Transkrip Nilai Ijazah. Pengaktifan mapel dapat dilakukan melalui <a href="{{ route('admin.mapel.index') }}" style="font-weight:700;text-decoration:underline">Data Mata Pelajaran</a>.
    </div>

    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Filter Kurikulum &amp; Tingkat</h3>
        </div>
        <div class="card-body">
            <form method="GET" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                <div>
                    <label for="mm-kurikulum" class="form-label">Kurikulum Sekolah</label>
                    <select id="mm-kurikulum" name="kurikulum" class="form-control" onchange="this.form.submit()">
                        <option value="Kurikulum SD Merdeka" @selected($kurikulum === 'Kurikulum SD Merdeka')>Kurikulum SD Merdeka</option>
                        <option value="Kurikulum 2013" @selected($kurikulum === 'Kurikulum 2013')>Kurikulum 2013</option>
                    </select>
                </div>
                <div>
                    <label for="mm-tingkat" class="form-label">Tingkat</label>
                    <select id="mm-tingkat" name="tingkat" class="form-control" onchange="this.form.submit()">
                        @foreach(['6', '5', '4', '3', '2', '1'] as $t)
                            <option value="{{ $t }}" @selected($tingkat === $t)>Tingkat {{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Tampilkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Mapping Mapel Transkrip Ijazah — {{ $kurikulum }} (Tingkat {{ $tingkat }})</h3>
            <span class="tag tag-mut">{{ $mapel->count() }} mapel</span>
        </div>
        <div class="card-body tight">
            @if($mapel->isNotEmpty())
                <form action="{{ route('admin.transkrip.mapping-mapel.update') }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse">
                            <thead>
                                <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                    <th style="padding:11px 14px;text-align:center;width:50px">No</th>
                                    <th style="padding:11px 14px;text-align:left">Nama Mapel</th>
                                    <th style="padding:11px 14px;text-align:left">Kelompok</th>
                                    <th style="padding:11px 14px;text-align:center;width:100px">No Urut</th>
                                    <th style="padding:11px 14px;text-align:center;width:160px">Mapel Transkrip</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($mapel as $idx => $m)
                                    @php
                                        $opsiKelompok = ['', 'Kelompok A', 'Kelompok B', 'Muatan Lokal'];
                                        $klpSekarang = (string) ($m->kelompok ?? '');
                                    @endphp
                                    <tr>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">{{ $idx + 1 }}</td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                            <b>{{ $m->nama }}</b>
                                            @if(!empty($m->kode))
                                                <span style="font-size:12px;color:#667085">({{ $m->kode }})</span>
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                            <select name="mapel[{{ $m->id }}][kelompok]" class="form-control">
                                                @foreach($opsiKelompok as $opt)
                                                    <option value="{{ $opt }}" {{ $klpSekarang === $opt ? 'selected' : '' }}>{{ $opt === '' ? 'Tanpa Kelompok' : $opt }}</option>
                                                @endforeach
                                                @if($klpSekarang !== '' && !in_array($klpSekarang, $opsiKelompok, true))
                                                    <option value="{{ $klpSekarang }}" selected>{{ $klpSekarang }}</option>
                                                @endif
                                            </select>
                                        </td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            <input type="number" name="mapel[{{ $m->id }}][urutan]" value="{{ $m->urutan ?? 0 }}" min="0" max="999" class="form-control" style="width:80px;text-align:center;margin:auto">
                                        </td>
                                        <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center">
                                            <select name="mapel[{{ $m->id }}][masuk_transkrip]" class="form-control">
                                                <option value="1" {{ $m->masuk_transkrip ? 'selected' : '' }}>Ya (Tampilkan)</option>
                                                <option value="0" {{ $m->masuk_transkrip ? '' : 'selected' }}>Tidak</option>
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div style="padding:14px">
                        <button type="submit" class="btn btn-sm">Simpan Perubahan</button>
                    </div>
                </form>
            @else
                <div class="empty-state">
                    <div class="icon">📚</div>
                    <h4>Belum ada mata pelajaran aktif</h4>
                    <p>Aktifkan mata pelajaran terlebih dahulu di menu Data Mata Pelajaran.</p>
                </div>
            @endif
        </div>
    </div>
@endsection
