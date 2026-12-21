@extends('layouts.app')

@section('title', 'Daftar Akun Pengguna Per-Sekolah & Per-Wilayah - SIMANTAP Super Admin')

@section('sidebar')
    @include('superadmin.partials.sidebar')
@endsection

@section('page_title', 'Daftar Pengguna Multi-Tenant')
@section('page_subtitle', 'Pemisahan akun pengguna berdasarkan sekolah dan wilayah operasional')

@section('header_actions')
    <a href="{{ route('superadmin.tenants.index') }}" class="btn btn-sm btn-ghost" style="border:1px solid #E4E7EC">
        <i class="fas fa-school"></i> Katalog Sekolah
    </a>
@endsection

@section('content')
<style>
    .user-tab-nav {
        display: flex;
        gap: 8px;
        margin-bottom: 20px;
        border-bottom: 2px solid #E5E7EB;
        padding-bottom: 2px;
        overflow-x: auto;
    }
    .user-tab-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 18px;
        font-size: 13.5px;
        font-weight: 600;
        color: #4B5563;
        text-decoration: none;
        border-radius: 8px 8px 0 0;
        transition: 0.15s;
        white-space: nowrap;
        border-bottom: 3px solid transparent;
        margin-bottom: -2px;
    }
    .user-tab-btn:hover {
        color: #4338CA;
        background: #F3F4F6;
    }
    .user-tab-btn.active {
        color: #4338CA;
        border-bottom-color: #4338CA;
        background: #EEF2FF;
    }
</style>

{{-- Tab Navigasi Pemisahan --}}
<nav class="user-tab-nav" aria-label="Tab Pemisahan Pengguna">
    <a href="{{ route('superadmin.users.index', array_merge(request()->except('tab'), ['tab' => 'semua'])) }}"
       @if($tab === 'semua') aria-current="page" @endif
       class="user-tab-btn {{ $tab === 'semua' ? 'active' : '' }}">
        <i class="fas fa-list" aria-hidden="true"></i> Semua Akun Pengguna
        <span class="tag" style="background:#E0E7FF;color:#3730A3;font-size:11px;padding:2px 8px;border-radius:99px">{{ $totalUsersPlatform }}</span>
    </a>
    <a href="{{ route('superadmin.users.index', array_merge(request()->except('tab'), ['tab' => 'per_sekolah'])) }}"
       @if($tab === 'per_sekolah') aria-current="page" @endif
       class="user-tab-btn {{ $tab === 'per_sekolah' ? 'active' : '' }}">
        <i class="fas fa-school" aria-hidden="true"></i> Pemisahan Per-Sekolah
        <span class="tag" style="background:#E0E7FF;color:#3730A3;font-size:11px;padding:2px 8px;border-radius:99px">{{ $rekapSekolah->count() }} Sekolah</span>
    </a>
    <a href="{{ route('superadmin.users.index', array_merge(request()->except('tab'), ['tab' => 'per_wilayah'])) }}"
       @if($tab === 'per_wilayah') aria-current="page" @endif
       class="user-tab-btn {{ $tab === 'per_wilayah' ? 'active' : '' }}">
        <i class="fas fa-map-marked-alt" aria-hidden="true"></i> Pemisahan Per-Wilayah
        <span class="tag" style="background:#E0E7FF;color:#3730A3;font-size:11px;padding:2px 8px;border-radius:99px">{{ $rekapWilayah->count() }} Wilayah</span>
    </a>
</nav>

@if($tab === 'per_sekolah')
    {{-- TAB 2: PEMISAHAN PER-SEKOLAH --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-school" style="margin-right:8px;color:#4338CA"></i>Rekapitulasi Akun Berdasarkan Sekolah</h3>
            <span class="tag tag-mut">{{ $rekapSekolah->count() }} sekolah terdaftar</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:11px 14px;text-align:center;width:40px;color:#667085">No</th>
                            <th style="padding:11px 14px;text-align:left;color:#667085">Nama Sekolah</th>
                            <th style="padding:11px 14px;text-align:left;color:#667085">Wilayah / Kecamatan</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Total Akun</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Siswa</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Guru</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Admin</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Tendik/Kepsek</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rekapSekolah as $idx => $s)
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:11px 14px;text-align:center;color:var(--muted)">{{ $idx + 1 }}</td>
                                <td style="padding:11px 14px">
                                    <div style="font-weight:700">
                                        <a href="{{ route('superadmin.tenants.show', $s->uuid) }}" style="color:#4338CA;text-decoration:none">
                                            {{ $s->nama_sekolah }}
                                        </a>
                                    </div>
                                    <div style="font-size:11px;color:var(--muted);font-family:monospace">NPSN: {{ $s->npsn }}</div>
                                </td>
                                <td style="padding:11px 14px">
                                    @if($s->wilayah)
                                        <span class="tag" style="background:#ECFDF5;color:#047857;font-weight:600">
                                            <i class="fas fa-map-pin" style="margin-right:4px"></i>{{ $s->wilayah }}
                                        </span>
                                    @else
                                        <span style="color:var(--muted);font-style:italic">Belum diatur</span>
                                    @endif
                                </td>
                                <td style="padding:11px 14px;text-align:center;font-weight:700;font-size:14px;color:#4338CA">
                                    {{ formatAngka($s->total_akun) }}
                                </td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($s->siswa_count) }}</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($s->guru_count) }}</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($s->admin_count) }}</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($s->tendik_count) }}</td>
                                <td style="padding:11px 14px;text-align:center">
                                    <div style="display:flex;gap:6px;justify-content:center">
                                        <a href="{{ route('superadmin.users.index', ['tenant_id' => $s->id, 'tab' => 'semua']) }}" class="btn btn-xs" style="background:#EEF2FF;color:#4338CA;font-weight:600" title="Buka daftar akun sekolah ini">
                                            <i class="fas fa-users"></i> Buka Akun
                                        </a>
                                        <form method="POST" action="{{ route('superadmin.tenants.impersonate', $s->uuid) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-ghost" title="Masuk ke sekolah ini">
                                                <i class="fas fa-sign-in-alt"></i> Masuk
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" style="text-align:center;padding:24px;color:var(--muted)">Belum ada data sekolah terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@elseif($tab === 'per_wilayah')
    {{-- TAB 3: PEMISAHAN PER-WILAYAH --}}
    <div class="card">
        <div class="card-header" style="justify-content:space-between">
            <h3><i class="fas fa-map-marked-alt" style="margin-right:8px;color:#4338CA"></i>Rekapitulasi Akun Pengguna Berdasarkan Wilayah</h3>
            <span class="tag tag-mut">{{ $rekapWilayah->count() }} wilayah</span>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse;font-size:13px">
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:11px 14px;text-align:center;width:40px;color:#667085">No</th>
                            <th style="padding:11px 14px;text-align:left;color:#667085">Wilayah / Kecamatan</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Jumlah Sekolah</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Total Akun</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Siswa</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Guru</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Admin</th>
                            <th style="padding:11px 14px;text-align:center;color:#667085">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rekapWilayah as $idx => $w)
                            <tr style="border-bottom:1px solid #F2F4F7">
                                <td style="padding:11px 14px;text-align:center;color:var(--muted)">{{ $idx + 1 }}</td>
                                <td style="padding:11px 14px;font-weight:700">
                                    <span class="tag" style="background:#ECFDF5;color:#047857;font-size:13px;padding:4px 10px">
                                        <i class="fas fa-map-marker-alt" style="margin-right:6px"></i>{{ $w->wilayah }}
                                    </span>
                                </td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($w->total_sekolah) }} sekolah</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:700;font-size:14px;color:#4338CA">
                                    {{ formatAngka($w->total_akun) }}
                                </td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($w->total_siswa) }}</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($w->total_guru) }}</td>
                                <td style="padding:11px 14px;text-align:center;font-weight:600">{{ formatAngka($w->total_admin) }}</td>
                                <td style="padding:11px 14px;text-align:center">
                                    <a href="{{ route('superadmin.users.index', ['wilayah' => $w->wilayah, 'tab' => 'semua']) }}" class="btn btn-xs" style="background:#4338CA;color:#fff;font-weight:600">
                                        <i class="fas fa-search"></i> Buka Akun Wilayah Ini
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;padding:24px;color:var(--muted)">Belum ada data wilayah sekolah yang terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@else
    {{-- TAB 1: SEMUA AKUN (DENGAN FILTER MULTI-TINGKAT) --}}
    <div class="card" style="margin-bottom:20px">
        <div class="card-body" style="padding:16px">
            <form method="GET" action="{{ route('superadmin.users.index') }}" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
                <input type="hidden" name="tab" value="semua">
                
                {{-- Search keyword --}}
                <div style="flex:2;min-width:200px">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Cari nama pengguna, username, email...">
                </div>

                {{-- Filter Wilayah --}}
                <div style="flex:1;min-width:160px">
                    <select name="wilayah" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Wilayah</option>
                        @foreach($wilayahList as $w)
                            <option value="{{ $w }}" {{ $wilayah === $w ? 'selected' : '' }}>{{ $w }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Filter Sekolah --}}
                <div style="flex:1.5;min-width:180px">
                    <select name="tenant_id" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Sekolah</option>
                        <option value="unassigned" {{ $tenantId === 'unassigned' ? 'selected' : '' }} style="color:#B45309;font-weight:700">
                            📦 Tanpa Sekolah / Ditarik ke Pusat ({{ $totalUnassigned }})
                        </option>
                        @foreach($tenantsList as $t)
                            <option value="{{ $t->id }}" {{ (string)$tenantId === (string)$t->id ? 'selected' : '' }}>
                                {{ $t->nama_sekolah }} {{ $t->wilayah ? "({$t->wilayah})" : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Filter Peran --}}
                <div style="flex:1;min-width:140px">
                    <select name="peran" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Peran</option>
                        <option value="super_admin" {{ $peran === 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                        <option value="admin" {{ $peran === 'admin' ? 'selected' : '' }}>Admin Sekolah</option>
                        <option value="guru" {{ $peran === 'guru' ? 'selected' : '' }}>Guru</option>
                        <option value="kepsek" {{ $peran === 'kepsek' ? 'selected' : '' }}>Kepala Sekolah</option>
                        <option value="tendik" {{ $peran === 'tendik' ? 'selected' : '' }}>Tendik</option>
                        <option value="siswa" {{ $peran === 'siswa' ? 'selected' : '' }}>Siswa</option>
                        <option value="ortu" {{ $peran === 'ortu' ? 'selected' : '' }}>Orang Tua</option>
                    </select>
                </div>

                {{-- Pilihan Jumlah Baris --}}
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
                    <i class="fas fa-filter"></i> Filter
                </button>
                @if($search !== '' || $peran !== null || $wilayah !== null || $tenantId !== null)
                    <a href="{{ route('superadmin.users.index') }}" class="btn btn-ghost btn-sm">Reset</a>
                @endif
            </form>
        </div>
    </div>

    {{-- Indikator Filter Aktif --}}
    @if($wilayah || $tenantId)
        <div style="margin-bottom:14px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span style="font-size:12.5px;color:var(--muted)">Menampilkan hasil untuk:</span>
            @if($wilayah)
                <span class="tag" style="background:#ECFDF5;color:#047857;font-weight:700">
                    <i class="fas fa-map-marker-alt" style="margin-right:4px"></i> Wilayah: {{ $wilayah }}
                </span>
            @endif
            @if($tenantId === 'unassigned')
                <span class="tag" style="background:#FEF3C7;color:#92400E;font-weight:700">
                    <i class="fas fa-archive" style="margin-right:4px"></i> Sekolah: Ditarik ke Pusat / Tanpa Sekolah
                </span>
            @elseif($tenantId)
                @php $tObj = $tenantsList->firstWhere('id', $tenantId); @endphp
                <span class="tag" style="background:#EEF2FF;color:#4338CA;font-weight:700">
                    <i class="fas fa-school" style="margin-right:4px"></i> Sekolah: {{ $tObj?->nama_sekolah ?? $tenantId }}
                </span>
            @endif
            <a href="{{ route('superadmin.users.index') }}" style="font-size:12px;color:var(--bad);text-decoration:none;margin-left:4px">
                <i class="fas fa-times-circle"></i> Hapus Filter
            </a>
        </div>
    @endif

    {{-- Tabel Pengguna --}}
    <form method="POST" action="{{ route('superadmin.users.bulk-destroy') }}" id="bulkDeleteForm" data-confirm="PERINGATAN: Yakin ingin menghapus seluruh akun yang dipilih secara permanen?">
        @csrf
        <div class="card">
            <div class="card-header" style="justify-content:space-between;flex-wrap:wrap;gap:10px">
                <h3><i class="fas fa-users" style="margin-right:8px;color:#4338CA"></i>Daftar Akun Pengguna</h3>
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <button type="submit" id="btnBulkDelete" class="btn btn-sm btn-outline-danger" style="display:none">
                        <i class="fas fa-trash-alt"></i> Hapus Akun Terpilih (<span id="selectedCount">0</span>)
                    </button>
                    <span class="tag tag-mut">{{ $users->total() }} akun ditemukan</span>
                </div>
            </div>
            <div class="card-body tight">
                @if($users->count() > 0)
                    <div class="table-wrapper">
                        <table style="width:100%;border-collapse:collapse;font-size:13px">
                            <thead>
                                <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                    <th style="padding:11px 14px;text-align:center;width:30px">
                                        <input type="checkbox" id="selectAllUsers" onclick="toggleSelectAllUsers(this)" style="cursor:pointer">
                                    </th>
                                    <th style="padding:11px 14px;text-align:center;width:40px;color:#667085">No</th>
                                    <th style="padding:11px 14px;text-align:left;color:#667085">Wilayah</th>
                                    <th style="padding:11px 14px;text-align:left;color:#667085">Sekolah (Tenant)</th>
                                    <th style="padding:11px 14px;text-align:left;color:#667085">Nama Lengkap</th>
                                    <th style="padding:11px 14px;text-align:left;color:#667085">Username / Email</th>
                                    <th style="padding:11px 14px;text-align:center;color:#667085">Peran</th>
                                    <th style="padding:11px 14px;text-align:center;color:#667085">Status</th>
                                    <th style="padding:11px 14px;text-align:right;color:#667085">Terakhir Masuk</th>
                                    <th style="padding:11px 14px;text-align:center;color:#667085;width:80px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($users as $i => $u)
                                    <tr style="border-bottom:1px solid #F2F4F7">
                                        <td style="padding:11px 14px;text-align:center">
                                            @if($u->id !== auth()->id() && $u->peran !== 'super_admin')
                                                <input type="checkbox" name="user_ids[]" value="{{ $u->id }}" class="user-checkbox" onchange="updateSelectedCount()" style="cursor:pointer">
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px;text-align:center;color:var(--muted)">
                                            {{ $users->firstItem() + $i }}
                                        </td>
                                        <td style="padding:11px 14px">
                                            @if($u->tenant && $u->tenant->wilayah)
                                                <a href="{{ route('superadmin.users.index', ['wilayah' => $u->tenant->wilayah]) }}"
                                                   style="text-decoration:none">
                                                    <span class="tag" style="background:#ECFDF5;color:#047857;font-weight:600;font-size:11px">
                                                        {{ $u->tenant->wilayah }}
                                                    </span>
                                                </a>
                                            @else
                                                <span style="color:var(--muted);font-size:11px">—</span>
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px">
                                            @if($u->tenant)
                                                <a href="{{ route('superadmin.tenants.show', $u->tenant->uuid) }}" style="font-weight:600;color:#4338CA;text-decoration:none">
                                                    {{ $u->tenant->nama_sekolah }}
                                                </a>
                                                <div style="font-size:11px;color:var(--muted)">NPSN: {{ $u->tenant->npsn }}</div>
                                            @elseif($u->peran === 'super_admin')
                                                <span class="tag" style="background:#EEF2FF;color:#4338CA;font-weight:700">Super Admin Pusat</span>
                                            @else
                                                <div>
                                                    <span class="tag" style="background:#FEF3C7;color:#92400E;font-weight:700">
                                                        <i class="fas fa-archive" style="margin-right:4px"></i>Ditarik ke Pusat
                                                    </span>
                                                </div>
                                                <div style="font-size:11px;color:var(--muted);margin-top:2px">Menunggu penugasan sekolah</div>
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px;font-weight:600">{{ $u->nama_lengkap }}</td>
                                        <td style="padding:11px 14px">
                                            <span style="font-family:monospace">{{ $u->nama_pengguna }}</span>
                                            @if($u->email)
                                                <div style="font-size:11px;color:var(--muted)">{{ $u->email }}</div>
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px;text-align:center">
                                            @php
                                                $roleStyle = match($u->peran) {
                                                    'super_admin' => 'background:#EEF2FF;color:#4338CA;font-weight:700',
                                                    'admin' => 'background:#ECFDF5;color:#047857;font-weight:700',
                                                    'kepsek' => 'background:#F3E8FF;color:#6B21A8;font-weight:700',
                                                    'guru' => 'background:#EFF8FF;color:#175CD3;font-weight:700',
                                                    'tendik' => 'background:#ECFEFF;color:#0E7490;font-weight:700',
                                                    'siswa' => 'background:#FFFAEB;color:#B54708;font-weight:700',
                                                    default => 'background:#F2F4F7;color:#344054;font-weight:600',
                                                };
                                            @endphp
                                            <span class="tag" style="{{ $roleStyle }};text-transform:uppercase;font-size:10.5px">
                                                {{ $u->peran }}
                                            </span>
                                        </td>
                                        <td style="padding:11px 14px;text-align:center">
                                            @if($u->aktif)
                                                <span class="tag tag-ok">Aktif</span>
                                            @else
                                                <span class="tag tag-bad">Nonaktif</span>
                                            @endif
                                        </td>
                                        <td style="padding:11px 14px;text-align:right;color:var(--muted)">
                                            {{ $u->terakhir_masuk ? \Carbon\Carbon::parse($u->terakhir_masuk)->diffForHumans() : '—' }}
                                        </td>
                                        <td style="padding:11px 14px;text-align:center;white-space:nowrap">
                                            @if($u->id !== auth()->id())
                                                <div style="display:inline-flex;gap:4px;align-items:center">
                                                    <button type="button" class="btn btn-xs btn-ghost" title="Reset Kata Sandi & Salin WhatsApp" onclick="resetSandiSuperAdmin({{ $u->id }}, @js($u->nama_lengkap), @js($u->nama_pengguna))">
                                                        <i class="fas fa-key" style="color:#D97706"></i>
                                                    </button>
                                                    @if($u->hasMfaEnabled())
                                                        <button type="button" class="btn btn-xs btn-warn" title="Reset MFA Darurat (Pengguna Ganti Perangkat)" onclick="if(confirm('Reset MFA untuk {{ addslashes($u->nama_lengkap) }}?')) { document.getElementById('reset-mfa-{{ $u->id }}').submit(); }">
                                                            <i class="fas fa-shield-xmark"></i> MFA
                                                        </button>
                                                    @endif
                                                    <button type="button" class="btn btn-xs btn-ghost" title="{{ $u->aktif ? 'Nonaktifkan Akun' : 'Aktifkan Akun' }}" onclick="document.getElementById('toggle-user-{{ $u->id }}').submit()">
                                                        <i class="fas {{ $u->aktif ? 'fa-ban' : 'fa-check' }}" style="color:{{ $u->aktif ? '#64748B' : '#059669' }}"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-xs btn-outline-danger" title="Hapus akun permanen" onclick="if(confirm('Yakin ingin menghapus permanen akun {{ addslashes($u->nama_lengkap ?? $u->nama_pengguna) }}?')) { document.getElementById('delete-user-{{ $u->id }}').submit(); }">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </div>
                                            @else
                                                <span class="tag tag-mut" style="font-size:10px">Sesi Anda</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div style="padding:16px">
                        {{ $users->links() }}
                    </div>
                @else
                    <div class="empty-state" style="padding:32px">
                        <h4>Tidak ada pengguna ditemukan</h4>
                        <p>Coba gunakan kata kunci pencarian atau filter wilayah/sekolah yang lain.</p>
                    </div>
                @endif
            </div>
        </div>
    </form>

    {{-- Form tersembunyi untuk aksi perorangan agar valid HTML di luar tabel --}}
    @foreach($users as $u)
        @if($u->id !== auth()->id())
            <form id="delete-user-{{ $u->id }}" method="POST" action="{{ route('superadmin.users.destroy', $u->id) }}" style="display:none">
                @csrf
                @method('DELETE')
            </form>
            <form id="toggle-user-{{ $u->id }}" method="POST" action="{{ route('superadmin.users.toggle-active', $u->id) }}" style="display:none">
                @csrf
            </form>
            @if($u->hasMfaEnabled())
                <form id="reset-mfa-{{ $u->id }}" method="POST" action="{{ route('superadmin.users.reset-mfa', $u->id) }}" style="display:none">
                    @csrf
                </form>
            @endif
        @endif
    @endforeach

    {{-- Modal Hasil Reset Sandi Super Admin --}}
    <div id="modalSuperResetPass" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:1000;align-items:center;justify-content:center;padding:16px">
        <div style="background:#fff;border-radius:12px;max-width:460px;width:100%;padding:24px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,0.25)">
            <div style="width:52px;height:52px;border-radius:50%;background:#EEF2FF;color:#4338CA;display:flex;align-items:center;justify-content:center;font-size:24px;margin:0 auto 12px">
                <i class="fas fa-key"></i>
            </div>
            <h3 style="margin:0 0 6px;font-size:17px">Kata Sandi Berhasil Direset</h3>
            <p id="superResetText" style="font-size:13px;color:var(--muted);margin-bottom:14px"></p>
            <div style="background:#F8FAFC;border:1.5px dashed #4338CA;border-radius:8px;padding:10px;margin-bottom:16px;display:flex;align-items:center;justify-content:center;gap:8px;flex-wrap:wrap">
                <code id="superResetCode" style="font-size:18px;font-weight:800;color:#4338CA;letter-spacing:1px"></code>
                <button type="button" class="btn btn-xs" style="background:#059669;border-color:#059669;color:#fff" onclick="salinSuperResetWa()">
                    <i class="fas fa-share-nodes"></i> Salin Info WA
                </button>
            </div>
            <button type="button" class="btn btn-sm btn-primary" style="background:#4338CA;border-color:#4338CA" onclick="document.getElementById('modalSuperResetPass').style.display='none'">Selesai</button>
        </div>
    </div>

    <script>
    let superResetMeta = { nama: '', username: '', password: '' };

    async function resetSandiSuperAdmin(id, nama, username) {
        const ok = await window.simantapConfirm('Reset kata sandi untuk ' + nama + ' (' + username + ')?', { title: 'Reset Kata Sandi Pengguna', confirmText: 'Ya, Reset' });
        if (!ok) return;
        fetch('/superadmin/users/' + id + '/reset-password', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).then(r => r.json()).then(d => {
            if (!d.success) throw new Error(d.message || 'Gagal mereset kata sandi.');
            superResetMeta = { nama, username, password: d.password_baru };
            document.getElementById('superResetText').textContent = d.message;
            document.getElementById('superResetCode').textContent = d.password_baru;
            document.getElementById('modalSuperResetPass').style.display = 'flex';
        }).catch(err => showToast(err.message || 'Gagal mereset kata sandi', 'error'));
    }

    function salinSuperResetWa() {
        const teks = [
            '*Pemulihan Akses Akun SIMANTAP*',
            'Nama: ' + superResetMeta.nama,
            'Username: ' + superResetMeta.username,
            'Password Baru: ' + superResetMeta.password,
            'Link Login: ' + window.location.origin + '/login',
            '_Harap segera mengganti kata sandi setelah masuk._'
        ].join('\n');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(teks);
            showToast('Info login berhasil disalin untuk WhatsApp!', 'success');
        }
    }
    function toggleSelectAllUsers(master) {
        const checkboxes = document.querySelectorAll('.user-checkbox');
        checkboxes.forEach(cb => cb.checked = master.checked);
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const selected = document.querySelectorAll('.user-checkbox:checked').length;
        const countEl = document.getElementById('selectedCount');
        const btn = document.getElementById('btnBulkDelete');
        if (countEl) countEl.textContent = selected;
        if (btn) btn.style.display = selected > 0 ? 'inline-flex' : 'none';
    }
    </script>
@endif
@endsection
