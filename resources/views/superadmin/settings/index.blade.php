@extends('layouts.app')

@section('title', 'Pengaturan Global Platform - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Pengaturan Global Platform')
@section('page_subtitle', 'Kelola banner pemeliharaan sistem, rekening resmi SPJ BOS, kuota default sekolah baru, dan kunci AI pusat tanpa edit .env')

@section('content')
<form method="POST" action="{{ route('superadmin.settings.update') }}">
    @csrf
    @method('PUT')

    <div class="grid grid-2" style="gap:20px;margin-bottom:20px">
        {{-- 1. Banner Pemeliharaan Sistem Global --}}
        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-bullhorn" style="color:#D97706;margin-right:8px"></i>Banner Mode Pemeliharaan Terjadwal</h3>
                <span class="tag {{ $banner['active'] ? 'tag-warn' : '' }}">{{ $banner['active'] ? 'SEDANG TAMPIL' : 'NONAKTIF' }}</span>
            </div>
            <div class="card-body">
                <label style="display:flex;align-items:center;gap:8px;padding:10px 12px;background:#FFFBEB;border:1px solid #FDE68A;border-radius:8px;cursor:pointer;margin-bottom:12px;font-size:13px">
                    <input type="checkbox" name="maintenance_banner_active" value="1" {{ ($plain['maintenance_banner_active'] ?? '0') === '1' ? 'checked' : '' }}>
                    <span><b>Tampilkan Banner Pengumuman di Atas Seluruh Halaman Sekolah</b></span>
                </label>

                <div class="form-group" style="margin-bottom:12px">
                    <label for="sa-maint-level" class="form-label">Tingkat Urgensi Warna Banner</label>
                    <select id="sa-maint-level" name="maintenance_banner_level" class="form-control">
                        <option value="info" {{ ($banner['level'] ?? '') === 'info' ? 'selected' : '' }}>Informasi Umum (Biru Indigo)</option>
                        <option value="warning" {{ ($banner['level'] ?? 'warning') === 'warning' ? 'selected' : '' }}>Peringatan Terjadwal (Kuning Amber)</option>
                        <option value="critical" {{ ($banner['level'] ?? '') === 'critical' ? 'selected' : '' }}>Darurat / Gangguan (Merah)</option>
                    </select>
                </div>

                <div class="form-group" style="margin:0">
                    <label for="sa-maint-msg" class="form-label">Teks Pengumuman Banner Global</label>
                    <textarea id="sa-maint-msg" name="maintenance_banner_message" class="form-control" rows="3" placeholder="Contoh: Pemeliharaan rutin server dijadwalkan Sabtu pukul 22.00–23.00 WITA. Mohon simpan pekerjaan rapor Anda.">{{ old('maintenance_banner_message', $plain['maintenance_banner_message'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        {{-- 2. Rekening & Identitas Resmi Tagihan SPJ BOS --}}
        <div class="card" id="rekening">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-university" style="color:#059669;margin-right:8px"></i>Identitas &amp; Rekening Resmi Invoice SPJ BOS</h3>
                <span class="tag tag-ok">Tampil di PDF</span>
            </div>
            <div class="card-body">
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="sa-bill-instansi" class="form-label">Nama Instansi / Penyedia</label>
                        <input id="sa-bill-instansi" type="text" name="billing_instansi" class="form-control" value="{{ old('billing_instansi', $billing['instansi_pengelola']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="sa-bill-npwp" class="form-label">NPWP Penyedia (Untuk SPJ Pajak)</label>
                        <input id="sa-bill-npwp" type="text" name="billing_npwp" class="form-control" value="{{ old('billing_npwp', $billing['npwp_pengelola']) }}" placeholder="Contoh: 01.234.567.8-801.000">
                    </div>
                </div>
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="sa-bill-bank" class="form-label">Nama Bank Tujuan</label>
                        <input id="sa-bill-bank" type="text" name="billing_bank_nama" class="form-control" value="{{ old('billing_bank_nama', $billing['bank_nama']) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="sa-bill-rek" class="form-label">Nomor Rekening</label>
                        <input id="sa-bill-rek" type="text" name="billing_bank_rekening" class="form-control" value="{{ old('billing_bank_rekening', $billing['bank_rekening']) }}" required>
                    </div>
                </div>
                <div class="grid grid-2" style="gap:10px">
                    <div class="form-group" style="margin:0">
                        <label for="sa-bill-an" class="form-label">Atas Nama Rekening</label>
                        <input id="sa-bill-an" type="text" name="billing_bank_atas_nama" class="form-control" value="{{ old('billing_bank_atas_nama', $billing['bank_atas_nama']) }}" required>
                    </div>
                    <div class="form-group" style="margin:0">
                        <label for="sa-bill-wa" class="form-label">Nomor WhatsApp Helpdesk Pusat</label>
                        <input id="sa-bill-wa" type="text" name="billing_kontak_wa" class="form-control" value="{{ old('billing_kontak_wa', $billing['kontak_wa']) }}" placeholder="Contoh: 0812-3456-7890">
                    </div>
                </div>
                <div class="form-group" style="margin:10px 0 0">
                    <label for="sa-support-email" class="form-label">Email Dukungan / Bantuan Publik (Opsional)</label>
                    <input id="sa-support-email" type="email" name="support_email" class="form-control" value="{{ old('support_email', $supportEmail ?? '') }}" placeholder="Contoh: support@simantap.sch.id (tampil di footer & halaman legal bila diisi)">
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-2" style="gap:20px;margin-bottom:20px">
        {{-- 3. Kuota Default Pendaftaran Sekolah Baru --}}
        <div class="card">
            <div class="card-header">
                <h3 style="margin:0"><i class="fas fa-sliders-h" style="color:#4338CA;margin-right:8px"></i>Standar Default Pendaftaran Sekolah Baru</h3>
            </div>
            <div class="card-body">
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="sa-def-siswa" class="form-label">Default Kuota Siswa</label>
                        <input id="sa-def-siswa" type="number" name="default_kuota_siswa" class="form-control" value="{{ old('default_kuota_siswa', $defaults['kuota_siswa']) }}" min="10" required>
                    </div>
                    <div class="form-group">
                        <label for="sa-def-storage" class="form-label">Default Storage Sekolah (MB)</label>
                        <input id="sa-def-storage" type="number" name="default_kuota_storage_mb" class="form-control" value="{{ old('default_kuota_storage_mb', $defaults['kuota_storage_mb']) }}" min="100" required>
                    </div>
                </div>
                <div class="grid grid-2" style="gap:10px;margin-bottom:10px">
                    <div class="form-group">
                        <label for="sa-def-ai" class="form-label">Default Plafon AI Harian</label>
                        <input id="sa-def-ai" type="number" name="default_kuota_ai_harian" class="form-control" value="{{ old('default_kuota_ai_harian', $defaults['kuota_ai_harian']) }}" min="10" required>
                    </div>
                    <div class="form-group">
                        <label for="sa-def-trial" class="form-label">Masa Uji Coba Awal (Hari)</label>
                        <input id="sa-def-trial" type="number" name="default_trial_days" class="form-control" value="{{ old('default_trial_days', $defaults['trial_days']) }}" min="0" required>
                    </div>
                </div>
                <div class="grid grid-2" style="gap:10px">
                    <div class="form-group" style="margin:0">
                        <label for="sa-platform-name" class="form-label">Nama Merek Platform (White-Label)</label>
                        <input id="sa-platform-name" type="text" name="platform_name" class="form-control" value="{{ old('platform_name', $platformName ?? '') }}" maxlength="80" placeholder="Kosongkan untuk default: {{ platformBrandName() }}">
                    </div>
                    <div class="form-group" style="margin:0">
                        <label for="sa-grace-days" class="form-label">Masa Tenggang Kedaluwarsa (Hari)</label>
                        <input id="sa-grace-days" type="number" name="subscription_grace_days" class="form-control" value="{{ old('subscription_grace_days', $graceDays ?? 0) }}" min="0" max="60">
                    </div>
                </div>
            </div>
        </div>

        {{-- 4. Kunci AI Gemini Terpusat (Terenkripsi) --}}
        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3 style="margin:0"><i class="fas fa-robot" style="color:#4338CA;margin-right:8px"></i>Kunci API Google Gemini Pusat (Shared Key)</h3>
                @if($hasSharedGeminiKey)
                    <span class="tag tag-ok">Tersimpan Terenkripsi</span>
                @elseif($envGeminiConfigured)
                    <span class="tag" style="background:#EEF2FF;color:#4338CA">Aktif via .env</span>
                @else
                    <span class="tag tag-warn">Belum Diisi</span>
                @endif
            </div>
            <div class="card-body">
                <p style="font-size:12.5px;color:var(--muted);margin-top:0;margin-bottom:10px">
                    Digunakan bersama oleh seluruh sekolah yang belum mengisi API Key mandiri (dibatasi sesuai plafon AI harian masing-masing sekolah). Disimpan terenkripsi AES-256.
                </p>
                <div class="form-group" style="margin-bottom:10px">
                    <label for="sa-gemini-shared-key" class="form-label">Perbarui Kunci API Gemini Baru (Kosongkan jika tidak diubah)</label>
                    <input id="sa-gemini-shared-key" type="password" name="gemini_shared_api_key" class="form-control" placeholder="{{ $hasSharedGeminiKey ? '•••••••••••••••••••••••• (Sudah terpasang)' : 'Masukkan AIzaSy...' }}" autocomplete="new-password">
                </div>
                @if($hasSharedGeminiKey)
                    <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--bad);cursor:pointer">
                        <input type="checkbox" name="hapus_gemini_key" value="1">
                        <span>Hapus kunci Gemini dari database (kembali gunakan nilai <code>.env</code>)</span>
                    </label>
                @endif
            </div>
        </div>
    </div>

    <div style="display:flex;justify-content:flex-end;margin-bottom:36px">
        <button type="submit" class="btn" style="background:#4338CA;color:#fff;font-weight:700;padding:10px 24px">
            <i class="fas fa-save"></i> Simpan Seluruh Pengaturan Platform
        </button>
    </div>
</form>
@endsection
