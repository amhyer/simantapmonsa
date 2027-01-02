@extends('layouts.app')

@section('title', 'Kelola Sekolah ' . $tenant->nama_sekolah . ' - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', $tenant->nama_sekolah)
@section('page_subtitle', 'NPSN: ' . $tenant->npsn . ($tenant->wilayah ? ' • Wilayah: ' . $tenant->wilayah : '') . ' • Subdomain: ' . $tenant->subdomain . ($tenant->domain_kustom ? ' • Domain: ' . $tenant->domain_kustom : ''))

@section('header_actions')
    <a href="{{ route('superadmin.tenants.index') }}" class="btn btn-sm btn-ghost" style="border:1px solid #E4E7EC">
        <i class="fas fa-arrow-left"></i> Kembali
    </a>
    <a href="{{ route('superadmin.notifications.index', ['tenant_id' => $tenant->id]) }}" class="btn btn-sm btn-ghost" style="border:1px solid #4338CA;color:#4338CA">
        <i class="fas fa-paper-plane"></i> Kirim Pesan
    </a>
    @if($admin)
        <form method="POST" action="{{ route('superadmin.tenants.impersonate', $tenant->uuid) }}" style="display:inline">
            @csrf
            <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff" title="Masuk langsung ke dasbor sekolah ini">
                <i class="fas fa-sign-in-alt"></i> Masuk Dasbor Sekolah
            </button>
        </form>
    @endif
    <form method="POST" action="{{ route('superadmin.tenants.toggle', $tenant->uuid) }}" style="display:inline">
        @csrf
        <button type="submit" class="btn btn-sm {{ $tenant->aktif ? 'btn-warn' : 'btn-primary' }}" onclick="return confirm('Ubah status akses sekolah ini?')">
            {{ $tenant->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
        </button>
    </form>
@endsection

@section('content')

@php
    $kuotaSiswa = $tenant->kuota_siswa ?: 500;
    $persenSiswa = $kuotaSiswa > 0 ? round(($totalSiswa / $kuotaSiswa) * 100) : 0;
    $sisaHari = $tenant->sisaHariLangganan();
@endphp

{{-- Kartu Ringkasan Status Resource & Langganan --}}
<div class="grid grid-4" style="margin-bottom:20px;align-items:stretch">
    <div class="stat-card" style="border-left:4px solid #4338CA">
        <i class="fas fa-cubes stat-icon" style="color:#4338CA"></i>
        <div class="stat-label">Paket Layanan SaaS</div>
        <div class="stat-value" style="color:#4338CA;font-size:20px;text-transform:uppercase">{{ $tenant->paket ?? 'STANDAR' }}</div>
        <div class="stat-change">{{ $tenant->labelPaket() }}</div>
    </div>
    <div class="stat-card {{ $persenSiswa > 90 ? 'bad' : ($persenSiswa > 75 ? 'gold' : 'ok') }}">
        <i class="fas fa-user-graduate stat-icon"></i>
        <div class="stat-label">Penggunaan Kuota Siswa</div>
        <div class="stat-value">{{ formatAngka($totalSiswa) }} <span style="font-size:14px;color:var(--muted)">/ {{ formatAngka($kuotaSiswa) }}</span></div>
        <div class="stat-change">{{ $persenSiswa }}% kapasitas terpakai</div>
    </div>
    <div class="stat-card {{ $sisaHari === null ? 'ok' : ($sisaHari < 0 ? 'bad' : ($sisaHari <= 30 ? 'gold' : 'ok')) }}">
        <i class="fas fa-calendar-check stat-icon"></i>
        <div class="stat-label">Masa Aktif Langganan</div>
        <div class="stat-value" style="font-size:18px">
            @if($sisaHari === null)
                UNLIMITED
            @elseif($sisaHari < 0)
                EXPIRED
            @else
                {{ $sisaHari }} HARI
            @endif
        </div>
        <div class="stat-change">
            @if($tenant->tgl_kedaluwarsa)
                Jatuh tempo: {{ $tenant->tgl_kedaluwarsa->translatedFormat('d M Y') }}
            @else
                Tanpa batas kedaluwarsa
            @endif
        </div>
    </div>
    <div class="stat-card {{ $tenant->aktif ? 'ok' : 'bad' }}">
        <i class="fas fa-shield-alt stat-icon"></i>
        <div class="stat-label">Status Akses Platform</div>
        <div class="stat-value" style="font-size:18px">{{ $tenant->aktif ? 'AKTIF' : 'DIBLOKIR' }}</div>
        <div class="stat-change">{{ $tenant->aktif ? 'Akses sistem terbuka normal' : 'Pengguna tidak dapat login' }}</div>
    </div>
</div>

@if($tenant->isPendingApproval())
    <div class="alert alert-warning" id="verifikasi-pendaftaran" style="margin-bottom:20px;background:#FFFBEB;border:1px solid #F59E0B;color:#92400E;padding:16px 20px;border-radius:10px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div>
            <b><i class="fas fa-user-clock"></i> Pendaftaran Sekolah Ini Menunggu Persetujuan Manual Super Admin</b>
            <div style="font-size:13px;margin-top:4px">
                Format NPSN (8 Digit): <b>Valid — Wajib Verifikasi Manual Kepemilikan di <a href="https://referensi.data.kemdikbud.go.id/pendidikan/npsn/{{ urlencode($tenant->npsn) }}" target="_blank" rel="noopener noreferrer" style="color:#92400E;text-decoration:underline">Referensi Kemendikdasmen ({{ $tenant->npsn }})</a></b> &bull;
                Status Email Operator: <b>{{ $tenant->isEmailVerified() ? 'Sudah Diverifikasi' : 'Belum Diverifikasi' }}</b>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <form method="POST" action="{{ route('superadmin.tenants.approve', $tenant->uuid) }}" style="display:block;min-width:290px">
                @csrf
                @if(!$tenant->isEmailVerified())
                    <input type="hidden" name="force_approve" value="1">
                @endif
                <label style="display:flex;gap:7px;align-items:flex-start;font-size:12.5px;margin-bottom:7px;cursor:pointer">
                    <input type="checkbox" name="cek_npsn_referensi" value="1" required style="margin-top:2px;flex-shrink:0">
                    <span>Nama, jenjang, dan alamat sekolah sudah cocok dengan NPSN <b>{{ $tenant->npsn }}</b> di <a href="https://referensi.data.kemdikbud.go.id/pendidikan/npsn/{{ urlencode($tenant->npsn) }}" target="_blank" rel="noopener noreferrer" style="color:#92400E;text-decoration:underline">Referensi Kemendikdasmen</a>.</span>
                </label>
                <label style="display:flex;gap:7px;align-items:flex-start;font-size:12.5px;margin-bottom:10px;cursor:pointer">
                    <input type="checkbox" name="cek_surat_tugas_operator" value="1" required style="margin-top:2px;flex-shrink:0">
                    <span>Operator pendaftar adalah petugas resmi sekolah (surat tugas/penugasan dari kepala sekolah sudah diperiksa).</span>
                </label>
                <button type="submit" class="btn btn-sm" style="background:#059669;color:#fff;font-weight:700">
                    <i class="fas fa-check-circle"></i> {{ $tenant->isEmailVerified() ? 'Setujui & Aktifkan Sekolah' : 'Setujui Manual (Tanpa Tunggu Email)' }}
                </button>
            </form>
            <form method="POST" action="{{ route('superadmin.tenants.reject', $tenant->uuid) }}" style="display:inline">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="fas fa-times-circle"></i> Tolak Pendaftaran
                </button>
            </form>
        </div>
    </div>
@endif

{{-- Alert Peringatan Jika Langganan Habis --}}
@if($tenant->isInGracePeriod())
    <div class="alert alert-warning" style="margin-bottom:20px;background:#FFFBEB;border:1px solid #F59E0B;color:#92400E;padding:14px 18px;border-radius:8px">
        <div style="display:flex;align-items:center;gap:12px">
            <i class="fas fa-hourglass-half" style="font-size:22px"></i>
            <div>
                <b>Masa Tenggang (Grace Period) Aktif — Sisa {{ $tenant->sisaHariGrace() }} Hari</b>
                <div>Tanggal jatuh tempo langganan sudah terlewati, namun sekolah masih diberi kelonggaran akses selama masa tenggang sebelum diblokir otomatis (402 Payment Required).</div>
            </div>
        </div>
    </div>
@elseif($tenant->isExpired())
    <div class="alert alert-danger" style="margin-bottom:20px;background:#FEF2F2;border:1px solid #F87171;color:var(--bad);padding:14px 18px;border-radius:8px">
        <div style="display:flex;align-items:center;gap:12px">
            <i class="fas fa-exclamation-triangle" style="font-size:22px"></i>
            <div>
                <b>Perhatian: Masa Langganan Sekolah Telah Berakhir!</b>
                <div>Pengguna dari sekolah ini akan menerima pesan pembatasan akses (402 Payment Required) hingga Super Admin memperbarui masa aktif langganan di bawah.</div>
            </div>
        </div>
    </div>
@elseif($sisaHari !== null && $sisaHari <= 30)
    <div class="alert alert-warning" style="margin-bottom:20px;background:#FFFBEB;border:1px solid #FCD34D;color:#92400E;padding:14px 18px;border-radius:8px">
        <div style="display:flex;align-items:center;gap:12px">
            <i class="fas fa-clock" style="font-size:22px"></i>
            <div>
                <b>Peringatan: Masa langganan tersisa {{ $sisaHari }} hari lagi.</b> Segera hubungi pihak sekolah terkait perpanjangan biaya hosting atau domain.
            </div>
        </div>
    </div>
@endif

<div class="grid grid-2" style="margin-bottom:20px">
    {{-- Form Pengaturan Paket, Kuota & Domain Kustom --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-sliders-h" style="margin-right:8px;color:#4338CA"></i>Pengaturan Paket, Kuota &amp; Domain</h3>
            <span class="tag" style="background:#EEF2FF;color:#4338CA;font-weight:700">Kontrol Pemilik</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('superadmin.tenants.update', $tenant->uuid) }}">
                @csrf
                @method('PUT')

                <div class="form-group" style="margin-bottom:14px">
                    <label for="fld-tenants-show-nama-sekolah" class="form-label">Nama Sekolah Resmi <span style="color:var(--bad)">*</span></label>
                    <input id="fld-tenants-show-nama-sekolah" type="text" name="nama_sekolah" class="form-control" value="{{ old('nama_sekolah', $tenant->nama_sekolah) }}" required>
                </div>

                <div class="grid grid-2" style="gap:12px;margin-bottom:14px">
                    <div class="form-group">
                        <label for="fld-tenants-show-wilayah" class="form-label">Wilayah / Kecamatan</label>
                        <input id="fld-tenants-show-wilayah" type="text" name="wilayah" class="form-control" value="{{ old('wilayah', $tenant->wilayah) }}" placeholder="Contoh: Kec. Makasar">
                    </div>
                    <div class="form-group">
                        <label for="fld-tenants-show-paket" class="form-label">Tingkat Paket SaaS <span style="color:var(--bad)">*</span></label>
                        <select id="fld-tenants-show-paket" name="paket" class="form-control" style="width:100%">
                            <option value="standar" {{ old('paket', $tenant->paket) === 'standar' ? 'selected' : '' }}>Standar (Shared Cloud)</option>
                            <option value="pro" {{ old('paket', $tenant->paket) === 'pro' ? 'selected' : '' }}>Pro (Custom Domain)</option>
                            <option value="enterprise" {{ old('paket', $tenant->paket) === 'enterprise' ? 'selected' : '' }}>Enterprise (Dedicated)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:14px">
                    <label for="fld-tenants-show-domain-kustom" class="form-label">Domain Kustom Sekolah</label>
                    <input id="fld-tenants-show-domain-kustom" type="text" name="domain_kustom" class="form-control @error('domain_kustom') is-invalid @enderror" value="{{ old('domain_kustom', $tenant->domain_kustom) }}" placeholder="Contoh: cbt.smpn1.sch.id">
                    @error('domain_kustom') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                @if($tenant->domain_kustom)
                    @php
                        $dnsMeta = is_array($tenant->meta) ? $tenant->meta : [];
                        $dnsSameDomain = ($dnsMeta['domain_kustom_dns_domain'] ?? $tenant->domain_kustom) === $tenant->domain_kustom;
                        $dnsStatus = $dnsSameDomain ? ($dnsMeta['domain_kustom_dns_status'] ?? null) : null;
                        $dnsMessage = $dnsSameDomain ? ($dnsMeta['domain_kustom_dns_message'] ?? null) : null;
                        $dnsVerifiedAt = $dnsSameDomain ? ($dnsMeta['domain_kustom_verified_at'] ?? null) : null;
                    @endphp
                    <div style="background:#F0FDF4;border:1px solid #BBF7D0;padding:10px 12px;border-radius:6px;font-size:12px;color:#166534;margin-bottom:14px">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
                            <div>
                                <i class="fas fa-info-circle"></i> <b>Petunjuk DNS Sekolah:</b> Arahkan CNAME <code>{{ $tenant->domain_kustom }}</code> ke host server {{ platformBrandName() }}.
                            </div>
                            @if($dnsStatus === 'verified' || $dnsStatus === 'resolved')
                                <span class="tag tag-ok" style="font-size:10.5px"><i class="fas fa-check-circle"></i> DNS Terverifikasi</span>
                            @elseif($dnsStatus)
                                <span class="tag tag-bad" style="font-size:10.5px"><i class="fas fa-times-circle"></i> {{ strtoupper($dnsStatus) }}</span>
                            @endif
                        </div>
                        @if($dnsMessage)
                            <div style="margin-top:6px;color:#334155">
                                {{ $dnsMessage }}
                                @if($dnsVerifiedAt)
                                    <span style="color:#64748B">({{ \Illuminate\Support\Carbon::parse($dnsVerifiedAt)->diffForHumans() }})</span>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                <div class="grid grid-3" style="gap:12px;margin-bottom:14px">
                    <div class="form-group">
                        <label for="fld-tenants-show-kuota-siswa" class="form-label">Batas Kuota Siswa (Akun)</label>
                        <input id="fld-tenants-show-kuota-siswa" type="number" name="kuota_siswa" class="form-control" value="{{ old('kuota_siswa', $tenant->kuota_siswa ?: 500) }}" min="10" max="100000" required>
                    </div>
                    <div class="form-group">
                        <label for="fld-tenants-show-kuota-storage-mb" class="form-label">Batas Kuota File/Storage (MB)</label>
                        <input id="fld-tenants-show-kuota-storage-mb" type="number" name="kuota_storage_mb" class="form-control" value="{{ old('kuota_storage_mb', $tenant->kuota_storage_mb ?: 2048) }}" min="100" max="1048576" required>
                    </div>
                    <div class="form-group">
                        @php
                            $defaultAiCap = \App\Services\Tenant\TenantQuotaService::defaultAiQuotaForPaket($tenant->paket);
                            $savedAiCap = is_array($tenant->meta) && !empty($tenant->meta['kuota_ai_harian']) ? (int) $tenant->meta['kuota_ai_harian'] : $defaultAiCap;
                        @endphp
                        <label for="fld-tenants-show-kuota-ai" class="form-label">Plafon AI Harian (Shared Key)</label>
                        <input id="fld-tenants-show-kuota-ai" type="number" name="kuota_ai_harian" class="form-control" value="{{ old('kuota_ai_harian', $savedAiCap) }}" min="10" max="50000">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:14px">
                    <label class="form-label" for="inputTglKedaluwarsa">Tanggal Kedaluwarsa Langganan</label>
                    <input type="date" name="tgl_kedaluwarsa" id="inputTglKedaluwarsa" class="form-control" value="{{ old('tgl_kedaluwarsa', $tenant->tgl_kedaluwarsa ? $tenant->tgl_kedaluwarsa->toDateString() : '') }}">
                    <div style="display:flex;gap:8px;margin-top:6px;flex-wrap:wrap">
                        <button type="button" class="btn btn-xs btn-ghost" onclick="setPerpanjang(6)">+6 Bulan</button>
                        <button type="button" class="btn btn-xs btn-ghost" onclick="setPerpanjang(12)">+1 Tahun</button>
                        <button type="button" class="btn btn-xs btn-ghost" onclick="document.getElementById('inputTglKedaluwarsa').value = ''">Kosongkan (Unlimited)</button>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:16px">
                    <label for="fld-tenants-show-catatan-langganan" class="form-label">Catatan Langganan &amp; Pembayaran Hosting</label>
                    <textarea id="fld-tenants-show-catatan-langganan" name="catatan_langganan" class="form-control" rows="2" placeholder="Contoh: Pembayaran hosting tahun 2026 lunas via transfer Bank BPD">{{ old('catatan_langganan', $tenant->catatan_langganan) }}</textarea>
                </div>

                <div style="display:flex;justify-content:flex-end">
                    <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff">
                        <i class="fas fa-save"></i> Simpan Perubahan Paket
                    </button>
                </div>
            </form>

            @if($tenant->domain_kustom)
                <div style="margin-top:14px;padding-top:14px;border-top:1px dashed var(--line);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
                    <span style="font-size:12.5px;color:var(--muted);font-weight:600">
                        <i class="fas fa-globe" style="color:#4338CA"></i> Verifikasi DNS Domain Kustom: <code>{{ $tenant->domain_kustom }}</code>
                    </span>
                    <form method="POST" action="{{ route('superadmin.tenants.verify-dns', $tenant->uuid) }}" style="margin:0;display:inline">
                        @csrf
                        <button type="submit" class="btn btn-xs" style="background:#EEF2FF;color:#4338CA;border:1px solid #C7D2FE;font-weight:700">
                            <i class="fas fa-search-location"></i> Cek DNS Domain Kustom
                        </button>
                    </form>
                </div>
            @endif

            <div style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--line);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
                <span style="font-size:12.5px;color:var(--muted);font-weight:600">
                    <i class="fas fa-bolt" style="color:#059669"></i> Perpanjangan Cepat &amp; Kirim Email Konfirmasi:
                </span>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @foreach([1 => '+1 Bulan', 6 => '+6 Bulan', 12 => '+1 Tahun'] as $bln => $lbl)
                        <form method="POST" action="{{ route('superadmin.tenants.extend', $tenant->uuid) }}" style="margin:0;display:inline">
                            @csrf
                            <input type="hidden" name="months" value="{{ $bln }}">
                            <button type="submit" class="btn btn-xs" style="background:#ECFDF5;color:#065F46;border:1px solid #A7F3D0;font-weight:600">
                                {{ $lbl }}
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Ringkasan Beban Resource & Aktivitas Database --}}
    <div style="display:flex;flex-direction:column;gap:20px">
        <div class="card" data-no-search>
            <div class="card-header" style="justify-content:space-between">
                <h3><i class="fas fa-server" style="margin-right:8px;color:#4338CA"></i>Beban Resource Ujian &amp; Database</h3>
                <form method="POST" action="{{ route('superadmin.monitoring.backup', $tenant->uuid) }}" style="margin:0">
                    @csrf
                    <button type="submit" class="btn btn-xs" style="background:#ECFDF5;border-color:#A7F3D0;color:#065F46;font-weight:700">
                        <i class="fas fa-database"></i> Buat Backup Sekolah
                    </button>
                </form>
            </div>
            <div class="card-body">
                <div class="table-wrapper">
                    <table style="width:100%;font-size:13px;line-height:2">
                        <tr>
                            <td style="color:var(--muted)">Wilayah / Kecamatan</td>
                            <td><b>{{ $tenant->wilayah ?? '—' }}</b></td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Bank Soal CBT</td>
                            <td><b>{{ formatAngka($cbtBankCount) }}</b> paket soal</td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Sesi Ujian Aktif &amp; Riwayat</td>
                            <td><b>{{ formatAngka($cbtSessionCount) }}</b> sesi ujian</td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Hasil Ujian Tersimpan</td>
                            <td><b>{{ formatAngka($cbtResultCount) }}</b> riwayat nilai siswa</td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Total Akun Guru &amp; Pegawai</td>
                            <td>
                                <b>{{ formatAngka($totalGuru + $totalKepsek + $totalTendik) }}</b> pengguna
                                <span style="font-size:11.5px;color:var(--muted)">({{ $totalGuru }} Guru, {{ $totalKepsek }} Kepsek, {{ $totalTendik }} Tendik)</span>
                            </td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">URL Portal Sekolah</td>
                            <td>
                                @php $portalLoginUrl = $tenant->portalUrl('/login'); @endphp
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                                    <code id="tenantPortalUrlText">{{ $portalLoginUrl }}</code>
                                    <button type="button" class="btn btn-xs btn-ghost" onclick="salinTeksPortal('tenantPortalUrlText', this)" title="Salin URL Portal">
                                        <i class="fas fa-copy"></i> Salin
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Pemakaian Storage Aktual</td>
                            <td>
                                <b>{{ formatAngka($storageStatus['used_mb'] ?? 0, 2) }} MB</b>
                                <span style="font-size:11.5px;color:var(--muted)">/ {{ formatAngka($storageStatus['limit_mb'] ?? ($tenant->kuota_storage_mb ?: 2048)) }} MB ({{ $storageStatus['percent'] ?? 0 }}%)</span>
                            </td>
                        </tr>
                        <tr>
                            <td style="color:var(--muted)">Pemakaian AI Hari Ini</td>
                            <td>
                                <b>{{ formatAngka($aiQuotaStatus['used_today'] ?? 0) }}</b>
                                <span style="font-size:11.5px;color:var(--muted)">/ {{ formatAngka($aiQuotaStatus['cap'] ?? 60) }} permintaan harian</span>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        {{-- Administrator Utama --}}
        <div class="card" data-no-search>
            <div class="card-header">
                <h3><i class="fas fa-user-shield" style="margin-right:8px;color:#B8860B"></i>Administrator Utama Sekolah</h3>
            </div>
            <div class="card-body">
                @if($admin)
                    <div style="display:flex;align-items:center;gap:14px;margin-bottom:12px">
                        <div style="width:44px;height:44px;border-radius:50%;background:#4338CA;color:#fff;display:flex;align-items:center;justify-content:center;font-size:16px;font-weight:700">
                            {{ substr($admin->nama_lengkap, 0, 2) }}
                        </div>
                        <div>
                            <div style="font-weight:700;font-size:14px">{{ $admin->nama_lengkap }}</div>
                            <div style="font-size:12px;color:var(--muted)">Username: <b>{{ $admin->nama_pengguna }}</b></div>
                        </div>
                    </div>
                    <div class="table-wrapper">
                        <table style="width:100%;font-size:12.5px;line-height:1.8">
                            <tr>
                                <td style="width:110px;color:var(--muted)">Email</td>
                                <td>{{ $admin->email ?? '—' }}</td>
                            </tr>
                            <tr>
                                <td style="color:var(--muted)">Status Akun</td>
                                <td>
                                    @if($admin->aktif)
                                        <span class="tag tag-ok">Aktif</span>
                                    @else
                                        <span class="tag tag-bad">Nonaktif</span>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>

                    <div style="margin-top:14px;padding-top:14px;border-top:1px solid #E4E7EC">
                        <form method="POST" action="{{ route('superadmin.tenants.impersonate', $tenant->uuid) }}" style="margin-bottom:10px">
                            @csrf
                            <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff;width:100%">
                                <i class="fas fa-sign-in-alt"></i> Masuk sebagai Admin Ini
                            </button>
                        </form>

                        <details style="font-size:12.5px">
                            <summary style="cursor:pointer;color:#4338CA;font-weight:600">
                                <i class="fas fa-key"></i> Reset Sandi Akun Admin Sekolah
                            </summary>
                            <form method="POST" action="{{ route('superadmin.tenants.reset-admin-password', $tenant->uuid) }}" style="margin-top:10px">
                                @csrf
                                <div class="form-group" style="margin-bottom:8px">
                                    <input type="password" name="password_baru" class="form-control form-control-sm" placeholder="Password baru (min 8 karakter)" required>
                                </div>
                                <button type="submit" class="btn btn-xs btn-warn" onclick="return confirm('Reset kata sandi admin ini?')">
                                    Simpan Password Baru
                                </button>
                            </form>
                        </details>

                        @if($admin->hasMfaEnabled())
                            <form method="POST" action="{{ route('superadmin.tenants.reset-admin-mfa', $tenant->uuid) }}" style="margin-top:10px">
                                @csrf
                                <button type="submit" class="btn btn-danger btn-xs" style="width:100%" onclick="return confirm('Reset MFA / Authenticator untuk admin sekolah ini? Sesi aktif admin akan dicabut.')">
                                    <i class="fas fa-shield-xmark"></i> Reset MFA Admin Sekolah
                                </button>
                            </form>
                        @endif
                    </div>
                @else
                    <div class="empty-state" style="padding:16px">
                        <p>Belum ada akun administrator yang terdaftar pada sekolah ini.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Kontrol Modul Layanan Sekolah (Feature Flags per Tenant) --}}
        @php
            $featMeta = is_array($tenant->meta['features'] ?? null) ? $tenant->meta['features'] : [];
            $fErapor = $featMeta['erapor'] ?? true;
            $fCbt = $featMeta['cbt'] ?? true;
            $fAi = $featMeta['ai'] ?? true;
            $fPresensi = $featMeta['presensi'] ?? true;
        @endphp
        <div class="card">
            <div class="card-header" style="justify-content:space-between">
                <h3><i class="fas fa-toggle-on" style="margin-right:8px;color:#4338CA"></i>Kontrol Modul Layanan Sekolah</h3>
                <span class="tag" style="background:#EEF2FF;color:#4338CA;font-size:11px">Feature Flags</span>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('superadmin.tenants.features.update', $tenant->uuid) }}">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-2" style="gap:10px;margin-bottom:12px;font-size:12.5px">
                        <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;cursor:pointer">
                            <input type="checkbox" name="feat_erapor" value="1" {{ $fErapor ? 'checked' : '' }}>
                            <span><b>e-Rapor &amp; Transkrip</b></span>
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;cursor:pointer">
                            <input type="checkbox" name="feat_cbt" value="1" {{ $fCbt ? 'checked' : '' }}>
                            <span><b>CBT, Tryout &amp; TKA</b></span>
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;cursor:pointer">
                            <input type="checkbox" name="feat_ai" value="1" {{ $fAi ? 'checked' : '' }}>
                            <span><b>AI Pembelajaran (Gemini)</b></span>
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;cursor:pointer">
                            <input type="checkbox" name="feat_presensi" value="1" {{ $fPresensi ? 'checked' : '' }}>
                            <span><b>Presensi QR &amp; Mesin</b></span>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-xs btn-primary" style="background:#4338CA;border-color:#4338CA;width:100%;justify-content:center">
                        <i class="fas fa-save"></i> Simpan Izin Modul Sekolah
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- Pengguna Terbaru di Sekolah Ini --}}
<div class="card">
    <div class="card-header" style="justify-content:space-between">
        <h3><i class="fas fa-users" style="margin-right:8px;color:#4338CA"></i>Akun Pengguna Terdaftar ({{ $recentUsers->count() }} Terbaru)</h3>
        <a href="{{ route('superadmin.users.index', ['tenant_id' => $tenant->id]) }}" class="btn btn-ghost btn-sm">Lihat Semua Pengguna</a>
    </div>
    <div class="card-body tight">
        @if($recentUsers->count() > 0)
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 14px;text-align:left;color:#667085">Nama Lengkap</th>
                            <th style="padding:10px 14px;text-align:left;color:#667085">Username</th>
                            <th style="padding:10px 14px;text-align:center;color:#667085">Peran</th>
                            <th style="padding:10px 14px;text-align:center;color:#667085">Status</th>
                            <th style="padding:10px 14px;text-align:right;color:#667085">Terdaftar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentUsers as $u)
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:10px 14px;font-weight:600">{{ $u->nama_lengkap }}</td>
                                <td style="padding:10px 14px;font-family:monospace">{{ $u->nama_pengguna }}</td>
                                <td style="padding:10px 14px;text-align:center">
                                    <span class="tag" style="background:#F2F4F7;text-transform:uppercase;font-size:10.5px">
                                        {{ $u->peran }}
                                    </span>
                                </td>
                                <td style="padding:10px 14px;text-align:center">
                                    @if($u->aktif)
                                        <span class="tag tag-ok">Aktif</span>
                                    @else
                                        <span class="tag tag-bad">Nonaktif</span>
                                    @endif
                                </td>
                                <td style="padding:10px 14px;text-align:right;color:var(--muted)">
                                    {{ $u->created_at ? $u->created_at->diffForHumans() : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="empty-state" style="padding:24px">
                <p>Belum ada akun lain di sekolah ini.</p>
            </div>
        @endif
    </div>
</div>

{{-- Zona Bahaya: Hapus Sekolah & Tarik Data ke Pusat --}}
<div class="card" style="margin-top:20px;margin-bottom:44px;border:1px solid #FECACA">
    <div class="card-header" style="background:#FEF2F2;justify-content:space-between">
        <h3 style="color:var(--bad)"><i class="fas fa-exclamation-triangle" style="margin-right:8px"></i>Tindakan Khusus: Hapus / Lepas Sekolah</h3>
        <span class="tag tag-bad">Zona Bahaya</span>
    </div>
    <div class="card-body">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">
            <div style="max-width:700px">
                <div style="font-weight:700;font-size:14px;color:var(--bad);margin-bottom:4px">
                    Hapus Pendaftaran Sekolah "{{ $tenant->nama_sekolah }}" dari Sistem
                </div>
                <div style="font-size:12.5px;color:#4B5563;line-height:1.5">
                    <b>Tindakan Permanen:</b> Menghapus sekolah ini akan menghapus permanen sekolah beserta seluruh data siswa, rombel, akun pengguna yang terikat pada sekolah ini. Tindakan ini tidak dapat dibatalkan.
                </div>
            </div>
            <form method="POST" action="{{ route('superadmin.tenants.destroy', $tenant->uuid) }}" data-confirm="PERINGATAN: Apakah Anda yakin ingin menghapus permanen sekolah {{ $tenant->nama_sekolah }} beserta seluruh data di dalamnya? Tindakan ini tidak dapat dibatalkan!">
                @csrf
                @method('DELETE')
                <input type="hidden" name="force" value="1">
                <button type="submit" class="btn btn-sm btn-bad">
                    <i class="fas fa-trash-alt"></i> Hapus Permanen Sekolah
                </button>
            </form>
        </div>
    </div>
</div>

<script>
function setPerpanjang(months) {
    const d = new Date();
    d.setMonth(d.getMonth() + months);
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    document.getElementById('inputTglKedaluwarsa').value = `${yyyy}-${mm}-${dd}`;
}

function salinTeksPortal(elementId, btn) {
    const el = document.getElementById(elementId);
    if (!el || !navigator.clipboard) return;
    navigator.clipboard.writeText(el.textContent.trim()).then(function () {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check"></i> Tersalin';
        setTimeout(function () { btn.innerHTML = orig; }, 1800);
    });
}
</script>
@endsection
