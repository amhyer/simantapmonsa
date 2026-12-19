@extends('layouts.admin-with-tabs')

@section('title', 'Setting Transkrip - SIMANTAP')

@section('page_title', 'Setting Transkrip')
@section('page_subtitle', 'Kop penerbitan transkrip nilai ijazah')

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
    <div class="card">
        <div class="card-header">
            <h3>Setting Transkrip</h3>
        </div>
        <div class="card-body">
            <form action="{{ route('admin.transkrip.setting.update') }}" method="POST" style="display:grid;gap:12px;max-width:560px">
                @csrf
                @method('PUT')
                <div>
                    <label for="fld-transkrip-setting-tempat" class="form-label">1. Tempat Penerbitan</label>
                    <input id="fld-transkrip-setting-tempat" type="text" name="tempat" value="{{ old('tempat', $setting['tempat'] ?? '') }}" maxlength="100" placeholder="Makassar" class="form-control">
                </div>
                <div>
                    <label for="fld-transkrip-setting-tahun-lulus" class="form-label">2. Tahun Pelajaran Lulus</label>
                    <input id="fld-transkrip-setting-tahun-lulus" type="text" name="tahun_lulus" value="{{ old('tahun_lulus', $setting['tahun_lulus'] ?? '') }}" maxlength="9" placeholder="2025/2026" class="form-control">
                </div>
                <div>
                    <label for="fld-transkrip-setting-nip-kepala-sekolah" class="form-label">3. NIP Kepala Sekolah</label>
                    <input id="fld-transkrip-setting-nip-kepala-sekolah" type="text" name="nip_kepala_sekolah" value="{{ old('nip_kepala_sekolah', $setting['nip_kepala_sekolah'] ?? '') }}" maxlength="50" class="form-control">
                    <small style="color:#667085">Nama kepala sekolah diambil otomatis dari Profil Sekolah.</small>
                </div>
                <div>
                    <label for="fld-transkrip-setting-keterangan" class="form-label">4. Keterangan Kaki Transkrip</label>
                    <textarea id="fld-transkrip-setting-keterangan" name="keterangan" rows="3" maxlength="500" class="form-control">{{ old('keterangan', $setting['keterangan'] ?? '') }}</textarea>
                </div>
                <div>
                    <button type="submit" class="btn btn-sm">Simpan Setting</button>
                </div>
            </form>
        </div>
    </div>
@endsection

