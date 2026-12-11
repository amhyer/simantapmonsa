@extends('layouts.app')

@section('title', 'Katalog Sekolah (Tenant) - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Katalog Sekolah Terdaftar')
@section('page_subtitle', 'Kelola semua tenant sekolah, paket langganan, kuota, dan custom domain')

@section('content')
<style>
    :root {
        --navy: #4338CA;
        --navy-light: #6366F1;
        --navy-dark: #312E81;
    }
</style>

@if(($pendingApprovalCount ?? 0) > 0)
    <div class="alert alert-warning" style="margin-bottom:20px;background:#FFFBEB;border:1px solid #F59E0B;color:#92400E;padding:14px 18px;border-radius:10px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
        <div style="display:flex;align-items:center;gap:10px">
            <i class="fas fa-user-check" style="font-size:20px;color:#D97706"></i>
            <div>
                <b>{{ $pendingApprovalCount }} Pendaftaran Sekolah Baru Menunggu Persetujuan!</b>
                <div style="font-size:12.5px">Periksa NPSN serta status verifikasi email sekolah sebelum mengaktifkan akses tenant.</div>
            </div>
        </div>
        <a href="{{ route('superadmin.tenants.index', ['status' => 'pending']) }}" class="btn btn-sm" style="background:#D97706;color:#fff;font-weight:700">
            <i class="fas fa-filter"></i> Tampilkan Antrean Persetujuan ({{ $pendingApprovalCount }})
        </a>
    </div>
@endif

{{-- Form Tambah Sekolah Baru (Collapsible) --}}
<details class="card" id="tambah" style="margin-bottom:20px" {{ $errors->any() || request('tambah') === '1' ? 'open' : '' }}>
    <summary class="card-header" style="cursor:pointer;display:flex;align-items:center;justify-content:space-between">
        <h3 style="margin:0"><i class="fas fa-plus-circle" style="margin-right:8px;color:#4338CA"></i>Daftarkan Sekolah Baru &amp; Atur Paket</h3>
        <span class="btn btn-sm btn-ghost" style="pointer-events:none">Buka / Tutup Form</span>
    </summary>
    <div class="card-body">
        @unless(config('simantap.multi_tenant_enabled', false))
            <div class="alert alert-warning" role="alert" style="margin-bottom:16px;background:#FFFBEB;border:1px solid #F59E0B;color:#92400E;padding:14px 18px;border-radius:10px">
                <b>Mode satu sekolah aktif.</b>
                Pendaftaran sekolah baru dinonaktifkan karena <code>SIMANTAP_MULTI_TENANT=false</code>.
                Satu baris sekolah baru membuat akun tanpa <code>tenant_id</code> ditolak (403).
                Aktifkan mode multi-sekolah sebelum mendaftarkan sekolah.
            </div>
        @endunless
        <form method="POST" action="{{ route('superadmin.tenants.store') }}">
            @csrf
            <fieldset @disabled(! config('simantap.multi_tenant_enabled', false)) style="border:0;padding:0;margin:0;min-width:0">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px">
                <div style="font-weight:700;font-size:14px;color:#4338CA">
                    <i class="fas fa-school"></i> 1. Identitas &amp; Domain Sekolah (Auto-Lookup Kemendikdasmen)
                </div>
                <span id="superLookupStatus" style="font-size:12px;color:var(--muted)">Ketik 8 digit NPSN lalu klik <b>Tarik Kemdikbud</b></span>
            </div>
            <input type="hidden" name="jenjang" id="fld-superadmin-jenjang" value="{{ old('jenjang', 'SD') }}">
            <input type="hidden" name="kepala_sekolah" id="fld-superadmin-kepsek" value="{{ old('kepala_sekolah') }}">
            <input type="hidden" name="alamat" id="fld-superadmin-alamat" value="{{ old('alamat') }}">
            <input type="hidden" name="kota" id="fld-superadmin-kota" value="{{ old('kota') }}">
            <input type="hidden" name="telepon" id="fld-superadmin-telepon" value="{{ old('telepon') }}">
            <div class="grid grid-4" style="gap:16px;margin-bottom:16px">
                <div class="form-group">
                    <label for="fld-superadmin-tenants-npsn" class="form-label">NPSN Resmi <span style="color:var(--bad)">*</span></label>
                    <div style="display:flex;gap:6px">
                        <input id="fld-superadmin-tenants-npsn" type="text" name="npsn" maxlength="8" class="form-control @error('npsn') is-invalid @enderror" value="{{ old('npsn') }}" required placeholder="8 digit NPSN">
                        <button type="button" id="btnSuperLookupNpsn" onclick="tarikNpsnSuperAdmin()" class="btn btn-xs" style="background:#4338CA;border-color:#4338CA;color:#fff;flex-shrink:0" title="Tarik otomatis data sekolah dari Referensi Kemendikdasmen">
                            <i class="fas fa-cloud-download-alt"></i> Tarik
                        </button>
                    </div>
                    @error('npsn') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-nama-sekolah" class="form-label">Nama Sekolah <span style="color:var(--bad)">*</span></label>
                    <input id="fld-superadmin-tenants-nama-sekolah" type="text" name="nama_sekolah" oninput="autoSlugSubdomain(this.value)" class="form-control @error('nama_sekolah') is-invalid @enderror" value="{{ old('nama_sekolah') }}" required placeholder="Otomatis terisi dari NPSN">
                    @error('nama_sekolah') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-wilayah" class="form-label">Wilayah / Kecamatan</label>
                    <input id="fld-superadmin-tenants-wilayah" type="text" name="wilayah" class="form-control @error('wilayah') is-invalid @enderror" value="{{ old('wilayah') }}" placeholder="Contoh: Kec. Makasar">
                    @error('wilayah') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-subdomain" class="form-label">Subdomain Bawaan <span style="color:var(--bad)">*</span></label>
                    <input id="fld-superadmin-tenants-subdomain" type="text" name="subdomain" class="form-control @error('subdomain') is-invalid @enderror" value="{{ old('subdomain') }}" required placeholder="Contoh: smpn1makassar">
                    <small style="color:var(--muted)">Akan diakses di <code>subdomain.domain.com</code></small>
                    @error('subdomain') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div style="font-weight:700;font-size:14px;color:#4338CA;margin-bottom:12px;padding-top:10px;border-top:1px solid #E4E7EC">
                <i class="fas fa-cubes"></i> 2. Paket Layanan, Kuota &amp; Custom Domain
            </div>
            <div class="grid grid-4" style="gap:16px;margin-bottom:16px">
                <div class="form-group">
                    <label for="fld-superadmin-tenants-paket" class="form-label">Tingkat Paket SaaS <span style="color:var(--bad)">*</span></label>
                    <select id="fld-superadmin-tenants-paket" name="paket" class="form-control">
                        <option value="standar" {{ old('paket', 'standar') === 'standar' ? 'selected' : '' }}>Standar (Shared Cloud)</option>
                        <option value="pro" {{ old('paket') === 'pro' ? 'selected' : '' }}>Pro (Custom Domain Sendiri)</option>
                        <option value="enterprise" {{ old('paket') === 'enterprise' ? 'selected' : '' }}>Enterprise (Dedicated Hosting/DB)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-domain-kustom" class="form-label">Domain Kustom Sekolah</label>
                    <input id="fld-superadmin-tenants-domain-kustom" type="text" name="domain_kustom" class="form-control @error('domain_kustom') is-invalid @enderror" value="{{ old('domain_kustom') }}" placeholder="Contoh: ujian.smpn1.sch.id">
                    <small style="color:var(--muted)">Opsional (bila sekolah punya domain sendiri)</small>
                    @error('domain_kustom') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-kuota-siswa" class="form-label">Batas Kuota Siswa (Akun)</label>
                    <input id="fld-superadmin-tenants-kuota-siswa" type="number" name="kuota_siswa" class="form-control" value="{{ old('kuota_siswa', 500) }}" min="10" max="100000">
                    <small style="color:var(--muted)">Kapasitas maksimal siswa aktif</small>
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-tgl-kedaluwarsa" class="form-label">Jatuh Tempo / Kedaluwarsa</label>
                    <input id="fld-superadmin-tenants-tgl-kedaluwarsa" type="date" name="tgl_kedaluwarsa" class="form-control" value="{{ old('tgl_kedaluwarsa') }}">
                    <small style="color:var(--muted)">Kosongkan untuk tanpa batas waktu</small>
                </div>
            </div>

            <div style="font-weight:700;font-size:14px;color:#4338CA;margin-bottom:12px;padding-top:10px;border-top:1px solid #E4E7EC">
                <i class="fas fa-user-shield"></i> 3. Akun Administrator Utama Sekolah
            </div>
            <div class="grid grid-4" style="gap:16px;margin-bottom:16px">
                <div class="form-group">
                    <label for="fld-superadmin-tenants-admin-nama" class="form-label">Nama Lengkap Admin <span style="color:var(--bad)">*</span></label>
                    <input id="fld-superadmin-tenants-admin-nama" type="text" name="admin_nama" class="form-control @error('admin_nama') is-invalid @enderror" value="{{ old('admin_nama') }}" required placeholder="Contoh: Operator Sekolah">
                    @error('admin_nama') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-admin-user" class="form-label">Nama Pengguna (Username) <span style="color:var(--bad)">*</span></label>
                    <input id="fld-superadmin-tenants-admin-user" type="text" name="admin_user" class="form-control @error('admin_user') is-invalid @enderror" value="{{ old('admin_user') }}" required placeholder="admin_smpn1">
                    @error('admin_user') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-admin-email" class="form-label">Email Admin</label>
                    <input id="fld-superadmin-tenants-admin-email" type="email" name="admin_email" class="form-control @error('admin_email') is-invalid @enderror" value="{{ old('admin_email') }}" placeholder="Otomatis: username@simantap.sch.id">
                    @error('admin_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="form-group">
                    <label for="fld-superadmin-tenants-admin-password" class="form-label">Kata Sandi Awal <span style="color:var(--bad)">*</span></label>
                    <input id="fld-superadmin-tenants-admin-password" type="password" name="admin_password" class="form-control @error('admin_password') is-invalid @enderror" required placeholder="Minimal 8 karakter">
                    @error('admin_password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px">
                <button type="submit" id="btn-daftarkan-sekolah" class="btn btn-sm" style="background:#4338CA;color:#fff" @disabled(! config('simantap.multi_tenant_enabled', false))>
                    <i class="fas fa-save"></i> Daftarkan Sekolah &amp; Buat Akun
                </button>
            </div>
            </fieldset>
        </form>
    </div>
</details>

{{-- Search & Filter Bar --}}
<div class="card" style="margin-bottom:20px">
    <div class="card-body" style="padding:16px">
        <form method="GET" action="{{ route('superadmin.tenants.index') }}" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            <div style="flex:2;min-width:220px">
                <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Cari nama sekolah, NPSN, subdomain, atau domain kustom...">
            </div>
            <div style="flex:1;min-width:140px">
                <select name="paket" class="form-control" onchange="this.form.submit()">
                    <option value="">Semua Paket</option>
                    <option value="standar" {{ $paket === 'standar' ? 'selected' : '' }}>Standar (Shared)</option>
                    <option value="pro" {{ $paket === 'pro' ? 'selected' : '' }}>Pro (Custom Domain)</option>
                    <option value="enterprise" {{ $paket === 'enterprise' ? 'selected' : '' }}>Enterprise (Dedicated)</option>
                </select>
            </div>
            <div style="flex:1;min-width:140px">
                <select name="langganan" class="form-control" onchange="this.form.submit()">
                    <option value="">Semua Langganan</option>
                    <option value="aktif" {{ $langganan === 'aktif' ? 'selected' : '' }}>Masih Aktif</option>
                    <option value="warning" {{ $langganan === 'warning' ? 'selected' : '' }}>Segera Habis (&le; 30 hari)</option>
                    <option value="expired" {{ $langganan === 'expired' ? 'selected' : '' }}>Kedaluwarsa (Expired)</option>
                </select>
            </div>
            <div style="flex:1;min-width:130px">
                <select name="status" class="form-control" onchange="this.form.submit()">
                    <option value="">Semua Akses</option>
                    <option value="1" {{ $status === '1' ? 'selected' : '' }}>Akses Aktif</option>
                    <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Menunggu Persetujuan</option>
                    <option value="0" {{ $status === '0' ? 'selected' : '' }}>Akses Nonaktif</option>
                </select>
            </div>
            <div style="min-width:120px">
                <select name="per_page" class="form-control" onchange="this.form.submit()" title="Jumlah baris yang ditampilkan">
                    <option value="10" {{ ($perPageParam ?? '10') === '10' ? 'selected' : '' }}>Tampil: 10</option>
                    <option value="20" {{ ($perPageParam ?? '10') === '20' ? 'selected' : '' }}>Tampil: 20</option>
                    <option value="50" {{ ($perPageParam ?? '10') === '50' ? 'selected' : '' }}>Tampil: 50</option>
                    <option value="100" {{ ($perPageParam ?? '10') === '100' ? 'selected' : '' }}>Tampil: 100</option>
                    <option value="all" {{ ($perPageParam ?? '10') === 'all' ? 'selected' : '' }}>Tampil: Semua</option>
                </select>
            </div>
            <button type="submit" class="btn btn-sm" style="background:#4338CA;color:#fff">
                <i class="fas fa-search"></i> Filter
            </button>
            @if($search !== '' || $status !== null || $paket !== null || $langganan !== null)
                <a href="{{ route('superadmin.tenants.index') }}" class="btn btn-ghost btn-sm">Reset</a>
            @endif
        </form>
    </div>
</div>

{{-- Tabel Data Tenants --}}
<div class="card">
    <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
        <h3><i class="fas fa-school" style="margin-right:8px;color:#4338CA"></i>Daftar Sekolah &amp; Status Resource</h3>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <form method="POST" action="{{ route('superadmin.tenants.bulk-destroy-expired') }}" style="margin:0" onsubmit="return confirm('PERINGATAN: Seluruh sekolah yang telah melewati masa aktif langganan hosting atau nonaktif akan DIHAPUS PERMANEN dari sistem beserta seluruh data akun dan nilainya. Lanjutkan?')">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger" style="display:inline-flex;align-items:center;gap:6px">
                    <i class="fas fa-calendar-times"></i> Hapus Sekolah Expired Hosting
                </button>
            </form>
            <span class="tag tag-mut">{{ $tenants->total() }} total sekolah</span>
        </div>
    </div>
    <div class="card-body tight">
        @if($tenants->count() > 0)
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 12px;text-align:center;width:36px;color:#667085">No</th>
                            <th style="padding:10px 12px;text-align:left;color:#667085">Sekolah &amp; Wilayah</th>
                            <th style="padding:10px 12px;text-align:left;color:#667085">Domain &amp; Admin</th>
                            <th style="padding:10px 12px;text-align:center;color:#667085">Paket &amp; Langganan</th>
                            <th style="padding:10px 12px;text-align:center;color:#667085">Siswa &amp; PTK</th>
                            <th style="padding:10px 12px;text-align:center;color:#667085">Status</th>
                            <th style="padding:10px 12px;text-align:center;color:#667085">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tenants as $i => $tenant)
                            @php
                                $siswaCount = $siswaCounts->get($tenant->id, 0);
                                $guruCount = $guruCounts->get($tenant->id, 0);
                                $tendikCount = isset($tendikCounts) ? $tendikCounts->get($tenant->id, 0) : 0;
                                $adminUser = $adminUsers->get($tenant->id);
                                $kuotaSiswa = $tenant->kuota_siswa ?: 500;
                                $persenKuota = $kuotaSiswa > 0 ? round(($siswaCount / $kuotaSiswa) * 100) : 0;
                                $sisaHari = $tenant->sisaHariLangganan();
                            @endphp
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:10px 12px;text-align:center;color:var(--muted)">
                                    {{ $tenants->firstItem() + $i }}
                                </td>
                                <td style="padding:10px 12px;max-width:250px">
                                    <div style="font-weight:700;line-height:1.35">
                                        <a href="{{ route('superadmin.tenants.show', $tenant->uuid) }}" style="color:#4338CA;text-decoration:none">
                                            {{ $tenant->nama_sekolah }}
                                        </a>
                                    </div>
                                    <div style="font-size:11px;color:var(--muted);margin-top:2px">
                                        <span style="font-family:monospace">NPSN: {{ $tenant->npsn }}</span>
                                        @if($tenant->wilayah) &bull; {{ $tenant->wilayah }} @endif
                                    </div>
                                </td>
                                <td style="padding:10px 12px;max-width:210px">
                                    <div>
                                        <span style="display:inline-block;max-width:195px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:bottom;background:#EEF2FF;color:#4338CA;padding:2px 7px;border-radius:6px;font-size:11.5px;font-weight:600" title="{{ $tenant->subdomain }}.simantap.sch.id">
                                            {{ $tenant->subdomain }}.simantap.sch.id
                                        </span>
                                    </div>
                                    @if($tenant->domain_kustom)
                                        <div style="margin-top:3px">
                                            <span style="display:inline-block;max-width:195px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:bottom;background:#ECFDF5;color:#047857;padding:2px 7px;border-radius:6px;font-size:11px;font-weight:700" title="{{ $tenant->domain_kustom }}">
                                                <i class="fas fa-globe" style="margin-right:3px"></i>{{ $tenant->domain_kustom }}
                                            </span>
                                        </div>
                                    @endif
                                    @if($adminUser)
                                        <div style="margin-top:3px;font-size:11px;color:#64748B;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:195px" title="{{ $adminUser->nama_pengguna }} ({{ $adminUser->email ?? '—' }})">
                                            Admin: <b>{{ $adminUser->nama_pengguna }}</b>
                                        </div>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    <div>
                                        @if($tenant->paket === 'enterprise')
                                            <span class="tag" style="background:#F3E8FF;color:#6B21A8;font-weight:700;font-size:11px">Enterprise</span>
                                        @elseif($tenant->paket === 'pro')
                                            <span class="tag" style="background:#E0E7FF;color:#3730A3;font-weight:700;font-size:11px">Pro</span>
                                        @else
                                            <span class="tag" style="background:#F2F4F7;color:#344054;font-size:11px">Standar</span>
                                        @endif
                                    </div>
                                    <div style="margin-top:4px;font-size:11px">
                                        @if($sisaHari === null)
                                            <span style="color:var(--muted)">Tanpa Batas</span>
                                        @elseif($sisaHari < 0)
                                            <span style="color:var(--bad);font-weight:700">Expired ({{ abs($sisaHari) }} hr)</span>
                                        @elseif($sisaHari <= 30)
                                            <span style="color:#B45309;font-weight:700">{{ $sisaHari }} hari lagi</span>
                                        @else
                                            <span style="color:#027A48;font-weight:600">{{ $sisaHari }} hari</span>
                                        @endif
                                    </div>
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    <div style="font-weight:700;font-size:12px">
                                        {{ $siswaCount }} <span style="font-weight:400;color:var(--muted)">/ {{ $kuotaSiswa }} siswa</span>
                                    </div>
                                    <div style="width:70px;background:#E4E7EC;border-radius:4px;height:4px;margin:3px auto;overflow:hidden">
                                        <div style="background:{{ $persenKuota > 90 ? 'var(--bad)' : ($persenKuota > 75 ? '#F59E0B' : '#4338CA') }};width:{{ min(100, $persenKuota) }}%;height:100%"></div>
                                    </div>
                                    <div style="font-size:10.5px;color:#64748B">{{ $guruCount }} Guru &bull; {{ $tendikCount }} Tendik</div>
                                </td>
                                <td style="padding:10px 12px;text-align:center;white-space:nowrap">
                                    @if($tenant->isPendingApproval())
                                        <span class="tag tag-warn">Menunggu Persetujuan</span>
                                        <div style="font-size:10.5px;color:#64748B;margin-top:3px">
                                            {{ $tenant->isEmailVerified() ? 'Email Terverifikasi' : 'Email Belum Verifikasi' }} &bull;
                                            <a href="https://referensi.data.kemdikbud.go.id/pendidikan/npsn/{{ urlencode($tenant->npsn) }}" target="_blank" rel="noopener noreferrer" style="color:#4338CA;text-decoration:underline" title="Verifikasi kepemilikan NPSN di Referensi Kemendikdasmen">Cek NPSN</a>
                                        </div>
                                    @elseif($tenant->isRejectedApproval())
                                        <span class="tag tag-bad">Ditolak</span>
                                    @elseif($tenant->aktif)
                                        <span class="tag tag-ok">Aktif</span>
                                    @else
                                        <span class="tag tag-bad">Nonaktif</span>
                                    @endif
                                </td>
                                <td style="padding:11px 14px;text-align:center;white-space:nowrap">
                                    <div style="display:inline-flex;gap:5px;justify-content:center;align-items:center">
                                        @if($tenant->isPendingApproval())
                                            <form method="POST" action="{{ route('superadmin.tenants.approve', $tenant->uuid) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="btn btn-xs btn-primary" style="background:#059669;border-color:#059669;color:#fff;font-weight:700" title="Setujui pendaftaran dan aktifkan sekolah">
                                                    <i class="fas fa-check"></i> Setujui
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('superadmin.tenants.reject', $tenant->uuid) }}" style="display:inline">
                                                @csrf
                                                <button type="submit" class="btn btn-xs btn-outline-danger" title="Tolak pendaftaran sekolah">
                                                    <i class="fas fa-times"></i> Tolak
                                                </button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('superadmin.tenants.impersonate', $tenant->uuid) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs" style="background:#EEF2FF;border-color:#C7D2FE;color:#4338CA;font-weight:700" title="Masuk langsung ke dasbor sekolah ini">
                                                <i class="fas fa-sign-in-alt"></i> Masuk
                                            </button>
                                        </form>
                                        <a href="{{ route('superadmin.tenants.show', $tenant->uuid) }}" class="btn btn-ghost btn-xs" title="Kelola Sekolah">
                                            <i class="fas fa-sliders-h"></i> Kelola
                                        </a>
                                        <button type="button" class="btn btn-ghost btn-xs" onclick="salinWelcomeKit(@js($tenant->nama_sekolah), @js($tenant->npsn), @js($tenant->subdomain), @js($adminUser?->nama_pengguna ?? ('admin_' . $tenant->npsn)))" title="Salin Paket Info Akses Sekolah (WhatsApp)">
                                            <i class="fas fa-share-nodes" style="color:#059669"></i>
                                        </button>
                                        <form method="POST" action="{{ route('superadmin.tenants.toggle', $tenant->uuid) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs {{ $tenant->aktif ? 'btn-warn' : 'btn-primary' }}" onclick="return confirm('Ubah status aktifasi?')" title="{{ $tenant->aktif ? 'Nonaktifkan Akses Sekolah' : 'Aktifkan Akses Sekolah' }}">
                                                <i class="fas {{ $tenant->aktif ? 'fa-pause' : 'fa-play' }}"></i>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('superadmin.tenants.destroy', $tenant->uuid) }}" style="display:inline" onsubmit="return confirm('PERINGATAN: Yakin ingin menghapus permanen sekolah {{ addslashes($tenant->nama_sekolah) }}? Seluruh akun pengguna, data siswa, rombel, dan nilainya akan dihapus permanen.')">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="force" value="1">
                                            <button type="submit" class="btn btn-xs btn-outline-danger" title="Hapus permanen sekolah ini">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding:16px">
                {{ $tenants->links() }}
            </div>
        @else
            <div class="empty-state" style="padding:32px">
                <h4>Tidak ada data sekolah ditemukan</h4>
                <p>Coba gunakan kata kunci pencarian atau filter yang lain.</p>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[href]');
        if (!link) return;
        const target = new URL(link.href, window.location.href);
        if (target.pathname === window.location.pathname && target.hash === '#tambah') {
            const form = document.getElementById('tambah');
            if (form) form.open = true;
        }
    });

    function autoSlugSubdomain(nama) {
        const subInput = document.getElementById('fld-superadmin-tenants-subdomain');
        if (!subInput || subInput.dataset.manual === '1') return;
        const slug = String(nama || '')
            .toLowerCase()
            .replace(/^upt\s+spf\s+/i, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 28);
        subInput.value = slug;
    }

    document.getElementById('fld-superadmin-tenants-subdomain')?.addEventListener('input', function () {
        this.dataset.manual = this.value.trim() !== '' ? '1' : '';
    });

    function escHtml(t) { const d = document.createElement('div'); d.textContent = t ?? ''; return d.innerHTML; }
    async function tarikNpsnSuperAdmin() {
        const npsnEl = document.getElementById('fld-superadmin-tenants-npsn');
        const statusEl = document.getElementById('superLookupStatus');
        const btn = document.getElementById('btnSuperLookupNpsn');
        const npsn = (npsnEl?.value || '').trim();

        if (!/^\d{8}$/.test(npsn)) {
            statusEl.style.color = 'var(--bad)';
            statusEl.textContent = 'NPSN harus 8 digit angka resmi.';
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
        statusEl.style.color = '#4338CA';
        statusEl.textContent = 'Menarik data dari Referensi Kemendikdasmen...';

        try {
            const resp = await fetch('{{ url("/api/sekolah/lookup") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ npsn })
            });
            const json = await resp.json();
            if (!resp.ok || !json.success || !json.data) {
                throw new Error(json.message || 'Data NPSN tidak ditemukan di Kemendikdasmen.');
            }
            const d = json.data;
            const namaEl = document.getElementById('fld-superadmin-tenants-nama-sekolah');
            const wilEl = document.getElementById('fld-superadmin-tenants-wilayah');
            const adminNamaEl = document.getElementById('fld-superadmin-tenants-admin-nama');
            const adminUserEl = document.getElementById('fld-superadmin-tenants-admin-user');
            const adminEmailEl = document.getElementById('fld-superadmin-tenants-admin-email');

            if (d.nama_sekolah && namaEl) {
                namaEl.value = d.nama_sekolah;
                autoSlugSubdomain(d.nama_sekolah);
            }
            if (wilEl) {
                wilEl.value = [d.kecamatan, d.kota].filter(Boolean).join(', ');
            }
            if (d.jenjang) document.getElementById('fld-superadmin-jenjang').value = d.jenjang;
            if (d.kepala_sekolah) document.getElementById('fld-superadmin-kepsek').value = d.kepala_sekolah;
            if (d.alamat) document.getElementById('fld-superadmin-alamat').value = d.alamat;
            if (d.kota) document.getElementById('fld-superadmin-kota').value = d.kota;
            if (d.telepon) document.getElementById('fld-superadmin-telepon').value = d.telepon;

            if (adminNamaEl && !adminNamaEl.value.trim()) {
                adminNamaEl.value = d.nama_operator || ('Operator ' + (d.nama_sekolah || npsn));
            }
            if (adminUserEl && !adminUserEl.value.trim()) {
                adminUserEl.value = 'admin_' + npsn;
            }
            if (adminEmailEl && !adminEmailEl.value.trim() && d.email) {
                adminEmailEl.value = d.email;
            }

            statusEl.style.color = '#059669';
            statusEl.innerHTML = '<i class="fas fa-check-circle"></i> Data <b>' + escHtml(d.nama_sekolah || npsn) + '</b> berhasil ditarik otomatis!';
        } catch (e) {
            statusEl.style.color = 'var(--bad)';
            statusEl.textContent = e.message || 'Gagal menarik data NPSN.';
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-cloud-download-alt"></i> Tarik';
        }
    }

    function salinWelcomeKit(namaSekolah, npsn, subdomain, adminUsername) {
        const teks = [
            '*Paket Aktivasi Sekolah — SIMANTAP*',
            'Sekolah: ' + namaSekolah + ' (NPSN: ' + npsn + ')',
            'Link Portal: ' + window.location.origin + '/login',
            'Subdomain Sekolah: https://' + subdomain + '.simantap.sch.id',
            'Username Operator: ' + adminUsername,
            '',
            'Langkah Awal Operator:',
            '1. Login menggunakan akun Operator di atas.',
            '2. Buka Dasbor -> Tarik Data Dapodik atau Restore file .xsp e-Rapor.',
            '3. Buka Data Pengguna -> Generate Semua Pengguna untuk Guru & Siswa.'
        ].join('\n');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(teks);
            if (typeof showToast === 'function') {
                showToast('Paket info akses sekolah disalin (siap tempel ke WhatsApp)!', 'success');
            }
        }
    }
</script>
@endpush
