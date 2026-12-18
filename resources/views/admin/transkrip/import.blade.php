@extends('layouts.admin-with-tabs')

@section('title', 'Import Nilai Transkrip - SIMANTAP')

@section('page_title', 'Import Nilai Transkrip')
@section('page_subtitle', 'Unggah CSV nilai akhir per siswa per mapel')

@section('content')
    @include('admin.partials.subtabs', [
        'label' => 'Transkrip Ijazah',
        'items' => [
            ['route' => 'admin.transkrip.setting', 'label' => 'Setting Transkrip', 'icon' => 'fas fa-cog'],
            ['route' => 'admin.transkrip.nomor', 'label' => 'Nomor Ijazah', 'icon' => 'fas fa-id-card'],
            ['route' => 'admin.transkrip.mapping-mapel', 'label' => 'Mapping Mapel Ijazah', 'icon' => 'fas fa-random'],
            ['route' => 'admin.transkrip.input', 'label' => 'Input Nilai', 'icon' => 'fas fa-edit'],
            ['route' => 'admin.transkrip.import', 'label' => 'Import Nilai', 'icon' => 'fas fa-file-upload'],
            ['route' => 'admin.transkrip.cetak', 'label' => 'Cetak Transkrip', 'icon' => 'fas fa-print'],
        ],
    ])
    <div class="card" style="margin-bottom:16px">
        <div class="card-header">
            <h3>Format CSV</h3>
            <a href="{{ route('admin.transkrip.import.template') }}" class="btn btn-sm">Unduh Template</a>
        </div>
        <div class="card-body">
            <p style="font-size:14px;color:#344054;margin:0 0 8px">Header wajib: <code>nisn,kode_mapel,nilai_akhir</code>. Kolom <code>kode_mapel</code> diisi kode mapel (atau nama bila kode kosong). Nilai 0-100; baris tak valid dilewati.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Unggah File</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.transkrip.import.store') }}" method="POST" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap">
                @csrf
                <div>
                    <label for="fld-transkrip-import-file" class="form-label">File CSV (maks 2MB)</label>
                    <input id="fld-transkrip-import-file" type="file" name="file" accept=".csv,.txt" required class="form-control">
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Import</button>
                </div>
            </form>
            @error('file')
                <div style="color:var(--bad);font-size:13px;margin-top:8px">{{ $message }}</div>
            @enderror
        </div>
    </div>
@endsection

