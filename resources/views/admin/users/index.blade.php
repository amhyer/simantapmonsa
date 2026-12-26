@extends('layouts.admin-with-tabs')

@section('title', 'Data Pengguna - SIMANTAP')

@section('page_title', 'Data Pengguna')
@section('page_subtitle', 'Kelola akun Administrator, Guru, Siswa, Orang Tua, Kepala Sekolah, dan Tendik')

@section('header_actions')
    <button type="button" onclick="bukaModalTambah()" class="btn btn-sm" style="background:#059669;border-color:#059669;color:#fff">
        <i class="fas fa-user-plus"></i> Tambah Pengguna
    </button>
    <button type="button" onclick="generateSemuaPengguna()" class="btn btn-sm btn-secondary">
        <i class="fas fa-wand-magic-sparkles"></i> Generate Semua Pengguna
    </button>
    <button type="button" onclick="document.getElementById('modalResetMassal').showModal()" class="btn btn-sm btn-secondary">
        <i class="fas fa-key"></i> Reset &amp; Ekspor Massal
    </button>
    <a href="{{ route('admin.users.akun-massal') }}" class="btn btn-sm btn-ghost">Akun Massal</a>
@endsection

@section('content')
    @if(session('ekspor_sandi_url'))
        <div style="margin-bottom:16px;padding:12px 16px;border-radius:10px;background:#FEF3C7;border:1px solid #F59E0B;color:#92400E;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div style="font-size:13px;font-weight:600">
                <i class="fas fa-exclamation-triangle" style="margin-right:6px"></i>
                Password tidak dapat dilihat lagi; unduh dan bagikan dengan aman. Jika unduhan gagal, jalankan reset ulang untuk akun yang sama dengan opsi sertakan.
            </div>
            <a href="{{ session('ekspor_sandi_url') }}" class="btn btn-sm" style="background:#92400E;color:#fff;font-weight:700">
                <i class="fas fa-download"></i> Unduh Daftar Password Awal (Sekali Unduh)
            </a>
        </div>
    @endif
    @php
        $roles = ['all' => 'Semua', 'admin' => 'Administrator', ...\App\Services\Admin\UserAccountService::ROLE_LABELS, 'tanpa-akun' => 'Belum Punya Akun'];
        $ptkData = isset($ptkList) ? $ptkList : collect();
        $tanpaAkunTotal = $tanpaAkunCount ?? $siswaWithoutUser->total();
    @endphp

    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat"><div class="label">Total akun</div><div class="value">{{ $roleCounts->sum() }}</div></div>
        <div class="stat gold"><div class="label">Guru</div><div class="value">{{ ($roleCounts['guru'] ?? 0) }}</div></div>
        <div class="stat ok"><div class="label">Siswa</div><div class="value">{{ ($roleCounts['siswa'] ?? 0) }}</div></div>
        <div class="stat"><div class="label">Tanpa akun</div><div class="value">{{ $tanpaAkunTotal }}</div></div>
    </div>

    {{-- Navigasi Tab Role (Administrator, Guru, Siswa, dll.) --}}
    <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;align-items:center;justify-content:space-between">
        <div class="tab-strip" role="tablist" aria-label="Filter Peran Pengguna">
            @foreach($roles as $key => $label)
                @php $count = match ($key) { 'all' => $roleCounts->sum(), 'tanpa-akun' => $tanpaAkunTotal, default => $roleCounts[$key] ?? 0 }; @endphp
                <a href="{{ route('admin.users.index', array_merge($filters, ['peran' => $key])) }}" role="tab"
                   aria-selected="{{ $role === $key ? 'true' : 'false' }}" id="tab-{{ $key }}"
                   class="btn btn-sm tab-btn {{ $role === $key ? 'active-tab' : 'btn-ghost' }}">{{ $label }} ({{ $count }})</a>
            @endforeach
        </div>

        @if(!\App\Modules\Tenant\Contexts\TenantContext::check() && (($roleCounts['guru'] ?? 0) || ($roleCounts['siswa'] ?? 0) || ($roleCounts['ortu'] ?? 0)))
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                @if(($roleCounts['guru'] ?? 0))
                    <button type="button" onclick="hapusSemua('guru', {{ ($roleCounts['guru'] ?? 0) }})" class="btn btn-sm btn-outline-danger">Hapus Semua Guru</button>
                @endif
                @if(($roleCounts['siswa'] ?? 0))
                    <button type="button" onclick="hapusSemua('siswa', {{ ($roleCounts['siswa'] ?? 0) }})" class="btn btn-sm btn-outline-danger">Hapus Semua Siswa</button>
                @endif
                @if(($roleCounts['ortu'] ?? 0))
                    <button type="button" onclick="hapusSemua('ortu', {{ ($roleCounts['ortu'] ?? 0) }})" class="btn btn-sm btn-outline-danger">Hapus Semua Orang Tua</button>
                @endif
            </div>
        @endif
    </div>

    @if($role !== 'tanpa-akun')
    <div class="card">
        <div class="card-header" style="flex-wrap:wrap;gap:10px">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <h3 id="tableTitle" style="margin:0;margin-right:8px">{{ $role === 'all' ? 'Semua Akun' : 'Data Pengguna — '.$roles[$role] }}</h3>
                <button type="button" onclick="copyTableData()" class="btn btn-sm btn-ghost">
                    <i class="fas fa-copy"></i> Copy
                </button>
                <button type="button" onclick="exportTableCsv()" class="btn btn-sm btn-ghost">
                    <i class="fas fa-file-excel"></i> Excel
                </button>
                <button type="button" onclick="exportTablePdf()" class="btn btn-sm btn-ghost">
                    <i class="fas fa-file-pdf"></i> Pdf
                </button>
                <button type="button" onclick="printTableData()" class="btn btn-sm btn-ghost">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
            <form method="GET" action="{{ route('admin.users.index') }}" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <input type="hidden" name="peran" value="{{ $role }}">
                <label style="font-size:12px;color:var(--muted);display:flex;align-items:center;gap:6px;font-weight:500" for="pageSizeSelect">
                    Tampilkan
                    <select id="pageSizeSelect" name="per_page" onchange="this.form.requestSubmit()" style="padding:5px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12.5px;font-weight:600;color:var(--text);background:#fff;cursor:pointer">
                        @foreach([10, 20, 50, 100] as $limit)
                            <option value="{{ $limit }}" @selected($limit === $users->perPage())>{{ $limit }}</option>
                        @endforeach
                    </select>
                </label>
                @if($daftarKelasFilter->isNotEmpty())
                    <select id="filterKelasSelect" name="kelas" onchange="this.form.requestSubmit()" aria-label="Filter Kelas" style="padding:6px 10px;border:1px solid #CBD5E1;border-radius:8px;font-size:12.5px;color:var(--text);background:#fff;cursor:pointer">
                        <option value="">Semua Kelas / Mapel</option>
                        @foreach($daftarKelasFilter as $klsOpt)
                            <option value="{{ $klsOpt }}" @selected(($filters['kelas'] ?? '') === $klsOpt)>{{ $klsOpt }}</option>
                        @endforeach
                    </select>
                @endif
                <label for="searchUser">Cari pengguna</label>
                <input type="search" id="searchUser" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150" placeholder="Username, nama, email, kelas" class="form-control" style="max-width:220px">
                <button type="submit" class="btn btn-sm btn-primary">Cari</button>
            </form>
        </div>
        <div class="card-body tight">
            <div class="table-wrapper">
                <table style="width:100%;border-collapse:collapse" id="userTable" data-no-search>
                    <thead>
                        <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                            <th style="padding:10px 12px;text-align:center;font-size:11.5px;text-transform:uppercase;color:#667085;width:48px">No</th>
                            <th style="padding:10px 12px;text-align:left;font-size:11.5px;text-transform:uppercase;color:#667085">Username</th>
                            <th style="padding:10px 12px;text-align:left;font-size:11.5px;text-transform:uppercase;color:#667085">Nama Pengguna</th>
                            <th style="padding:10px 12px;text-align:left;font-size:11.5px;text-transform:uppercase;color:#667085">e-mail</th>
                            <th style="padding:10px 12px;text-align:center;font-size:11.5px;text-transform:uppercase;color:#667085">Level</th>
                            <th style="padding:10px 12px;text-align:center;font-size:11.5px;text-transform:uppercase;color:#667085">Status Aktif</th>
                            <th style="padding:10px 12px;text-align:center;font-size:11.5px;text-transform:uppercase;color:#667085">Login Terakhir</th>
                            <th style="padding:10px 12px;text-align:center;font-size:11.5px;text-transform:uppercase;color:#667085">Status Online</th>
                            <th style="padding:10px 12px;text-align:right;font-size:11.5px;text-transform:uppercase;color:#667085">Opsi</th>
                        </tr>
                    </thead>
                    <tbody id="userBody">
                        @php
                            $peranLabels = ['admin' => 'Administrator', 'guru' => 'Guru', 'siswa' => 'Siswa', 'ortu' => 'Orang Tua', 'kepsek' => 'Kepala Sekolah', 'tendik' => 'Tenaga Kependidikan'];
                            $peranColors = ['admin' => 'tag-bad', 'guru' => 'tag-gold', 'siswa' => 'tag-ok', 'ortu' => 'tag-mut', 'kepsek' => 'tag-gold', 'tendik' => 'tag-primary'];
                        @endphp
                        @foreach($users as $idx => $u)
                            @php
                                $rawEmail = $u->email ?: ($u->nama_pengguna . '@simantap.sch.id');
                                $emailTampil = str_replace('@erapor.id', '@simantap.sch.id', $rawEmail);
                                $isOnline = $u->terakhir_masuk && $u->terakhir_masuk->greaterThanOrEqualTo(now()->subMinutes(15));
                                $userKelasLabel = $studentClasses[$u->id] ?? trim((string) $u->kelas_mata_pelajaran);
                            @endphp
                            <tr data-role="{{ $u->peran }}" data-kelas="{{ strtolower(trim((string) $userKelasLabel)) }}" data-search="{{ strtolower($u->nama_lengkap . ' ' . $u->nama_pengguna . ' ' . $emailTampil . ' ' . $userKelasLabel) }}">
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:center;font-size:12.5px" class="col-no">{{ $users->firstItem() + $idx }}</td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC">
                                    <code style="background:#EEF2F9;padding:2px 8px;border-radius:6px;font-size:12.5px;font-weight:700">{{ $u->nama_pengguna }}</code>
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC">
                                    <div style="display:flex;align-items:center;gap:9px">
                                        <span class="avatar" style="width:30px;height:30px;font-size:11px">{{ substr($u->nama_lengkap, 0, 2) }}</span>
                                        <div>
                                            <b>{{ $u->nama_lengkap }}</b>
                                            @if($u->dapodik_id)
                                                <span style="display:inline-block;background:#EEF2F9;color:var(--navy);font-size:9px;padding:1px 5px;border-radius:4px;font-weight:600;margin-left:4px" title="Data dari Dapodik">DAPODIK</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;font-size:12.5px;color:var(--muted)">{{ $emailTampil }}</td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:center">
                                    <span class="tag {{ $peranColors[$u->peran] ?? 'tag-mut' }}">{{ $peranLabels[$u->peran] ?? $u->peran }}</span>
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:center">
                                    @if($u->aktif)
                                        <span class="tag tag-ok">Aktif</span>
                                    @else
                                        <span class="tag tag-bad">Tidak Aktif</span>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:center;font-size:12px;color:var(--muted)">
                                    {{ $u->terakhir_masuk ? $u->terakhir_masuk->format('Y-m-d H:i:s') : '-' }}
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:center">
                                    @if($isOnline)
                                        <span class="tag tag-ok">Online</span>
                                    @else
                                        <span class="tag tag-mut">Offline</span>
                                    @endif
                                </td>
                                <td style="padding:10px 12px;border-bottom:1px solid #E4E7EC;text-align:right;white-space:nowrap">
                                    <div style="position:relative;display:inline-block" class="opsi-wrap">
                                        <button type="button" onclick="toggleOpsiMenu(this, event)" class="btn btn-sm" style="background:#0284C7;color:#fff;border:none;padding:5px 11px;border-radius:6px;font-size:12px">
                                            Opsi <i class="fas fa-caret-down" style="margin-left:4px"></i>
                                        </button>
                                        <div class="opsi-dropdown" style="display:none;position:absolute;right:0;top:100%;margin-top:4px;background:#fff;border:1px solid #E4E7EC;border-radius:8px;box-shadow:0 6px 18px rgba(0,0,0,0.14);min-width:175px;z-index:120;text-align:left;overflow:hidden">
                                            <button type="button" data-reset-trigger onclick="resetPassPengguna('{{ $u->id }}', @js($u->nama_lengkap), @js($u->nama_pengguna))" style="display:flex;align-items:center;gap:8px;width:100%;padding:8px 12px;border:none;background:none;font-size:12.5px;cursor:pointer;color:var(--text)">
                                                <i class="fas fa-key" style="width:14px;color:#D97706"></i> Reset Password
                                            </button>
                                            @if($u->nama_pengguna !== 'admin' && $u->id !== auth()->id())
                                                <button type="button" onclick="toggleAktifPengguna('{{ $u->id }}', @js($u->nama_lengkap), {{ $u->aktif ? 'true' : 'false' }})" style="display:flex;align-items:center;gap:8px;width:100%;padding:8px 12px;border:none;background:none;font-size:12.5px;cursor:pointer;color:var(--text)">
                                                    @if($u->aktif)
                                                        <i class="fas fa-ban" style="width:14px;color:var(--bad)"></i> Non Aktifkan
                                                    @else
                                                        <i class="fas fa-check" style="width:14px;color:#059669"></i> Aktifkan
                                                    @endif
                                                </button>
                                            @endif
                                            @if($u->peran === 'guru' && $u->aktif)
                                                <form method="POST" action="{{ route('admin.users.impersonate', $u) }}" style="margin:0">
                                                    @csrf
                                                    <button type="submit" style="display:flex;align-items:center;gap:8px;width:100%;padding:8px 12px;border:none;background:none;font-size:12.5px;cursor:pointer;color:#059669;font-weight:600">
                                                        <i class="fas fa-sign-in-alt" style="width:14px"></i> Login Akun Guru
                                                    </button>
                                                </form>
                                            @endif
                                            <a href="{{ route('admin.users.edit', $u) }}" style="display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12.5px;color:var(--text);text-decoration:none">
                                                <i class="fas fa-edit" style="width:14px;color:var(--navy)"></i> Ubah Detail
                                            </a>
                                            @if($u->nama_pengguna !== 'admin')
                                                <div style="border-top:1px solid #F2F4F7"></div>
                                                <button type="button" onclick="hapusUser('{{ $u->id }}', @js($u->nama_lengkap))" style="display:flex;align-items:center;gap:8px;width:100%;padding:8px 12px;border:none;background:none;font-size:12.5px;cursor:pointer;color:var(--bad)">
                                                    <i class="fas fa-trash" style="width:14px"></i> Hapus Pengguna
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div id="emptyState" @if($users->isNotEmpty()) hidden @endif style="padding:40px;text-align:center;color:#667085">
                <div style="font-size:40px;margin-bottom:8px">👤</div>
                <b>Tidak ada data ditemukan</b>
            </div>

            <div id="paginationFooter" style="padding:12px 16px">
                <div role="status">Menampilkan {{ $users->firstItem() ?? 0 }} sampai {{ $users->lastItem() ?? 0 }} dari {{ $users->total() }} data</div>
                {{ $users->links() }}
            </div>
        </div>
    </div>

    @else
    {{-- Kartu Siswa Belum Punya Akun --}}
    <div class="card" style="margin-top:16px" id="siswaTanpaAkunCard">
        <div class="card-header" style="flex-wrap:wrap;gap:10px">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <h3 style="margin:0">Siswa Belum Punya Akun</h3>
                <a href="{{ route('admin.users.akun-massal') }}" class="btn btn-sm" style="background:#B8860B;color:#fff">Buat Akun Massal</a>
            </div>
            <form method="GET" action="{{ route('admin.users.index') }}" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <input type="hidden" name="peran" value="tanpa-akun">
                <label style="font-size:12px;color:var(--muted);display:flex;align-items:center;gap:6px;font-weight:500" for="tanpaAkunPageSizeSelect">
                    Tampilkan
                    <select id="tanpaAkunPageSizeSelect" name="per_page" onchange="this.form.requestSubmit()" style="padding:5px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12.5px;font-weight:600;color:var(--text);background:#fff;cursor:pointer">
                        @foreach([10, 20, 50, 100] as $limit)
                            <option value="{{ $limit }}" @selected($limit === $siswaWithoutUser->perPage())>{{ $limit }}</option>
                        @endforeach
                    </select>
                </label>
                @if($daftarKelasFilter->isNotEmpty())
                    <select id="tanpaAkunKelasSelect" name="kelas" onchange="this.form.requestSubmit()" aria-label="Filter Kelas Siswa Tanpa Akun" style="padding:6px 10px;border:1px solid #CBD5E1;border-radius:8px;font-size:12.5px;color:var(--text);background:#fff;cursor:pointer">
                        <option value="">Semua Kelas</option>
                        @foreach($daftarKelasFilter as $klsOpt)
                            <option value="{{ $klsOpt }}" @selected(($filters['kelas'] ?? '') === $klsOpt)>{{ $klsOpt }}</option>
                        @endforeach
                    </select>
                @endif
                <label for="searchTanpaAkun">Cari siswa</label>
                <input type="search" id="searchTanpaAkun" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150" placeholder="Nama, NIS, NISN, kelas" class="form-control" style="max-width:220px">
                <button type="submit" class="btn btn-sm btn-primary">Cari</button>
            </form>
        </div>
        <div class="card-body tight">
            @if($siswaWithoutUser->count())
                <div class="table-wrapper">
                    <table style="width:100%;border-collapse:collapse" id="siswaTanpaAkunTable" data-no-search>
                        <thead>
                            <tr style="background:#FAFBFD;border-bottom:1px solid #E4E7EC">
                                <th style="padding:11px 14px;text-align:center;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085;width:48px">No</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Nama Siswa</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">NIS / NISN</th>
                                <th style="padding:11px 14px;text-align:left;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Kelas</th>
                                <th style="padding:11px 14px;text-align:right;font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#667085">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($siswaWithoutUser as $idx => $s)
                                <tr>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:center;font-size:12.5px">{{ $siswaWithoutUser->firstItem() + $idx }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">
                                        <div style="display:flex;align-items:center;gap:11px">
                                            <span class="avatar">{{ substr($s->nama_peserta_didik, 0, 2) }}</span>
                                            <b>{{ $s->nama_peserta_didik }}</b>
                                        </div>
                                    </td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC"><code style="background:#EEF2F9;padding:2px 8px;border-radius:6px;font-size:12.5px">{{ $s->nisn ?? $s->nis }}</code></td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC">{{ $s->kelas ?? '-' }}</td>
                                    <td style="padding:11px 14px;border-bottom:1px solid #E4E7EC;text-align:right">
                                        <a href="{{ route('admin.users.create') }}?peran=siswa&siswa_id={{ $s->id }}" class="btn btn-ghost btn-sm">Buat Akun</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div id="tanpaAkunPaginationFooter" style="padding:12px 16px">
                    <div role="status">Menampilkan {{ $siswaWithoutUser->firstItem() ?? 0 }} sampai {{ $siswaWithoutUser->lastItem() ?? 0 }} dari {{ $siswaWithoutUser->total() }} data</div>
                    {{ $siswaWithoutUser->links() }}
                </div>
            @elseif($tanpaAkunTotal > 0)
                <div class="empty" style="padding:30px"><div class="icon">🔍</div><b>Tidak ada siswa tanpa akun yang cocok dengan filter</b></div>
            @else
                <div class="empty" style="padding:30px"><div class="icon">✅</div><b>Semua siswa sudah punya akun</b></div>
            @endif
        </div>
    </div>

    @endif

    {{-- Modal #modal_pengguna: Tambah Data Pengguna (ala e-Rapor SD) --}}
    <dialog class="account-dialog" id="modal_pengguna" aria-label="Tambah data pengguna">
        <div style="background:#fff;border-radius:12px;max-width:520px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,0.25);overflow:hidden">
            <div style="padding:14px 20px;background:var(--navy);color:#fff;display:flex;align-items:center;justify-content:space-between">
                <h3 style="margin:0;font-size:16px;color:#fff"><i class="fas fa-user-plus" style="margin-right:8px"></i>Tambah Data Pengguna</h3>
                <button type="button" aria-label="Tutup dialog" onclick="tutupModalTambah()" style="background:none;border:none;color:#fff;font-size:18px;cursor:pointer">&times;</button>
            </div>
            <form method="POST" action="{{ route('admin.users.store') }}" style="padding:20px">
                @csrf
                <div class="form-group" style="margin-bottom:12px">
                    <label class="form-label" for="modal_level">Level Pengguna</label>
                    <select name="peran" id="modal_level" class="form-control" onchange="onChangeLevelModal(this.value)" required>
                        <option value="">-- Pilih Level Pengguna --</option>
                        <option value="admin">Administrator</option>
                        <option value="guru">Guru</option>
                        <option value="siswa">Siswa</option>
                        <option value="ortu">Orang Tua</option>
                        <option value="kepsek">Kepala Sekolah</option>
                        <option value="tendik">Tenaga Kependidikan</option>
                    </select>
                </div>

                {{-- Pilih Guru dari Data PTK --}}
                <div id="wrap_pilih_guru" style="display:none;margin-bottom:12px">
                    <label class="form-label" for="select_guru_modal">Pilih Guru (Data PTK)</label>
                    <select id="select_guru_modal" class="form-control" onchange="onSelectGuruModal(this)">
                        <option value="">-- Pilih Guru --</option>
                        @foreach($ptkData as $ptk)
                            @php
                                $unameGuru = $ptk->nip ?: ($ptk->nuptk ?: '');
                                $namaGuruFull = trim(($ptk->gelar_depan ? $ptk->gelar_depan . ' ' : '') . $ptk->nama . ($ptk->gelar_belakang ? ', ' . $ptk->gelar_belakang : ''));
                            @endphp
                            <option value="{{ $ptk->id }}" data-username="{{ $unameGuru }}" data-nama="{{ $namaGuruFull ?: $ptk->nama }}">
                                {{ $namaGuruFull ?: $ptk->nama }} ({{ $unameGuru ?: 'Tanpa NIP' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Pilih Siswa dari Data Siswa --}}
                <div id="wrap_pilih_siswa" style="display:none;margin-bottom:12px">
                    <label class="form-label" for="select_siswa_modal">Pilih Peserta Didik</label>
                    <select id="select_siswa_modal" class="form-control" onchange="onSelectSiswaModal(this)">
                        <option value="">-- Pilih Siswa --</option>
                        @foreach($siswa as $s)
                            @php $unameSiswa = $s->nisn ?: $s->nis; @endphp
                            <option value="{{ $s->id }}" data-username="{{ $unameSiswa }}" data-nama="{{ $s->nama_peserta_didik }}" data-kelas="{{ $s->kelas }}">
                                {{ $s->nama_peserta_didik }} — {{ $s->kelas ?? '-' }} ({{ $unameSiswa }})
                            </option>
                        @endforeach
                    </select>
                    <input type="hidden" name="terhubung_dengan[]" id="modal_terhubung_siswa" disabled>
                </div>

                <div class="form-group" style="margin-bottom:12px">
                    <label class="form-label" for="modal_username">Username</label>
                    <input type="text" name="nama_pengguna" id="modal_username" class="form-control" placeholder="NIP / NISN / Username" required>
                </div>

                <div class="form-group" style="margin-bottom:12px">
                    <label class="form-label" for="modal_password">Password (Min. 8 karakter)</label>
                    <input type="password" name="kata_sandi" id="modal_password" class="form-control" minlength="8" placeholder="Minimal 8 karakter" required>
                </div>

                <div class="form-group" style="margin-bottom:12px">
                    <label class="form-label" for="modal_nama">Nama Lengkap</label>
                    <input type="text" name="nama_lengkap" id="modal_nama" class="form-control" placeholder="Nama lengkap pengguna" required>
                </div>

                <div class="form-group" style="margin-bottom:16px">
                    <label class="form-label" for="modal_email">e-mail (Opsional)</label>
                    <input type="email" name="email" id="modal_email" class="form-control" placeholder="contoh@simantap.sch.id">
                </div>

                <input type="hidden" name="kelas_mata_pelajaran" id="modal_kelas">
                <input type="hidden" name="aktif" value="1">

                <div style="display:flex;justify-content:flex-end;gap:8px;border-top:1px solid #E4E7EC;padding-top:14px">
                    <button type="button" onclick="tutupModalTambah()" class="btn btn-sm btn-secondary">
                        <i class="fas fa-times"></i> Batal
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="fas fa-save"></i> Simpan
                    </button>
                </div>
            </form>
        </div>
    </dialog>

    {{-- Modal Hasil Reset Password Instan (ala SweetAlert2 e-Rapor SD) --}}
    <dialog class="account-dialog" id="modal_reset_pass" aria-label="Hasil reset kata sandi">
        <div style="background:#fff;border-radius:12px;max-width:460px;width:100%;padding:24px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,0.25)">
            <div style="width:56px;height:56px;border-radius:50%;background:#ECFDF5;color:#059669;display:flex;align-items:center;justify-content:center;font-size:28px;margin:0 auto 12px">
                <i class="fas fa-check-circle"></i>
            </div>
            <h3 style="margin:0 0 8px;font-size:18px">Ubah Password!</h3>
            <p id="reset_pass_text" style="font-size:13.5px;color:var(--text);line-height:1.6;margin-bottom:14px"></p>
            <div style="background:#F8FAFC;border:1.5px dashed var(--navy);border-radius:8px;padding:10px;margin-bottom:14px;display:flex;align-items:center;justify-content:center;gap:10px;flex-wrap:wrap">
                <code id="reset_pass_code" style="font-size:18px;font-weight:800;color:var(--navy);letter-spacing:1px"></code>
                <button type="button" onclick="salinPasswordBaru()" class="btn btn-xs btn-ghost" title="Salin Password Saja">
                    <i class="fas fa-copy"></i> Salin Sandi
                </button>
                <button type="button" onclick="salinInfoLoginWa()" class="btn btn-xs" style="background:#059669;border-color:#059669;color:#fff" title="Salin Format Pesan Siap Kirim WhatsApp">
                    <i class="fas fa-share-nodes"></i> Salin Info Login (WA)
                </button>
            </div>
            <button type="button" onclick="document.getElementById('modal_reset_pass').close()" class="btn btn-primary" style="min-width:120px;justify-content:center">
                OK, Sudah Dicatat
            </button>
        </div>
    </dialog>

    {{-- Modal Konfirmasi & Hasil Generate Semua Pengguna (ala SweetAlert2 e-Rapor SD) --}}
    <dialog class="account-dialog" id="modal_generate_semua" aria-label="Generate semua pengguna">
        <div style="background:#fff;border-radius:12px;max-width:480px;width:100%;padding:24px;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,0.25)">
            <div id="gen_icon_wrap" style="width:56px;height:56px;border-radius:50%;background:#FEF3C7;color:#D97706;display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto 12px">
                <i id="gen_icon" class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 id="gen_title" style="margin:0 0 8px;font-size:18px">Apakah Anda Yakin?</h3>
            <p id="gen_desc" style="font-size:13.5px;color:var(--text);line-height:1.6;margin-bottom:18px">
                Semua Data Pengguna untuk <b>Guru (PTK)</b> dan <b>Siswa</b> yang belum memiliki akun akan dibuat otomatis sesuai <b>NIP</b>, <b>NISN</b>, atau nama di database.
            </p>
            <div id="gen_actions_confirm" style="display:flex;justify-content:center;gap:10px">
                <button type="button" id="btn_ya_generate" onclick="eksekusiGenerateSemua()" class="btn btn-primary" style="min-width:120px;justify-content:center">
                    <i class="fas fa-check"></i> Ya, Buat!
                </button>
                <button type="button" id="btn_batal_generate" onclick="tutupModalGenerate(true)" class="btn btn-secondary" style="min-width:110px;justify-content:center">
                    <i class="fas fa-times"></i> Batal!
                </button>
            </div>
            <div id="gen_actions_done" style="display:none;justify-content:center">
                <button type="button" onclick="location.reload()" class="btn btn-primary" style="min-width:140px;justify-content:center">
                    OK, Muat Ulang
                </button>
            </div>
        </div>
    </dialog>

    <dialog class="account-dialog" id="modalResetMassal" aria-label="Reset dan ekspor sandi massal">
        <div style="background:#fff;border-radius:14px;max-width:540px;width:100%;padding:24px;box-shadow:0 20px 50px rgba(0,0,0,0.25)">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">
                <h3 style="margin:0;font-size:17px;font-weight:800;color:#1F3864">Reset &amp; Ekspor Sandi Massal</h3>
                <button type="button" aria-label="Tutup dialog" onclick="document.getElementById('modalResetMassal').close()" style="background:none;border:none;font-size:18px;cursor:pointer">&times;</button>
            </div>
            <form method="POST" action="{{ route('admin.users.reset-massal') }}" id="formResetMassal">
                @csrf
                <div style="margin-bottom:12px">
                    <div id="lbl-peran-target" style="font-size:12.5px;font-weight:700;display:block;margin-bottom:6px">Peran Target</div>
                    <div role="group" aria-labelledby="lbl-peran-target" style="display:flex;flex-wrap:wrap;gap:10px;font-size:13px">
                        <label><input type="checkbox" name="peran[]" value="siswa" checked> Siswa</label>
                        <label><input type="checkbox" name="peran[]" value="ortu"> Orang Tua</label>
                        <label><input type="checkbox" name="peran[]" value="guru"> Guru</label>
                        <label><input type="checkbox" name="peran[]" value="tendik"> Tendik</label>
                        <label><input type="checkbox" name="peran[]" value="kepsek"> Kepsek</label>
                    </div>
                </div>
                <div style="margin-bottom:12px">
                    <label style="font-size:12.5px;font-weight:700;display:block;margin-bottom:4px" for="rm_kelas">Filter Kelas (opsional, khusus siswa)</label>
                    <input type="text" name="kelas" id="rm_kelas" class="form-control" placeholder="Contoh: 1A atau biarkan kosong untuk semua">
                </div>
                <div style="margin-bottom:10px;font-size:13px">
                    <label style="display:block;margin-bottom:6px">
                        <input type="checkbox" name="hanya_belum_login" value="1" checked> Hanya yang belum pernah login
                    </label>
                    <label style="display:block;color:#B45309">
                        <input type="checkbox" name="sertakan_sudah_diterbitkan" value="1"> Sertakan akun yang password awalnya sudah diterbitkan (akan membatalkan CSV lama)
                    </label>
                </div>
                <div id="rm_preview_box" style="display:none;margin-bottom:12px;padding:10px 12px;border-radius:8px;background:#EFF6FF;border:1px solid #BFDBFE;font-size:12.5px;color:#1E3A8A"></div>
                <div style="margin-bottom:12px">
                    <label for="fld-admin-users-password-admin" style="font-size:12.5px;font-weight:700;display:block;margin-bottom:4px">Konfirmasi Kata Sandi Administrator <span style="color:var(--bad)">*</span></label>
                    <input id="fld-admin-users-password-admin" type="password" name="password_admin" class="form-control" required placeholder="Masukkan kata sandi Anda">
                </div>
                <div style="margin-bottom:14px;padding:10px 12px;border-radius:8px;background:#FEF3C7;border:1px solid #F59E0B;font-size:12px;color:#92400E">
                    Password tidak dapat dilihat lagi; unduh dan bagikan dengan aman. Jika unduhan gagal, jalankan reset ulang untuk akun yang sama dengan opsi sertakan.
                </div>
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px">
                    <button type="button" autofocus onclick="this.closest('dialog').close()" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="button" onclick="pratinjauResetMassal()" class="btn btn-secondary btn-sm">Pratinjau Jumlah</button>
                    <button type="submit" class="btn btn-primary btn-sm">Reset &amp; Siapkan Ekspor</button>
                </div>
            </form>
        </div>
    </dialog>
@endsection

@push('scripts')
<script>


    // Pertahankan Tab di dalam dialog, termasuk saat bidang dinamis berubah.
    document.querySelectorAll('dialog.account-dialog').forEach(dialog => {
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.stopPropagation(); // Biarkan browser menutup dialog teratas.
                return;
            }
            if (event.key !== 'Tab') return;
            const controls = [...dialog.querySelectorAll('button, input, select, textarea, a[href], [tabindex]')]
                .filter(el => el.tabIndex >= 0 && !el.matches(':disabled') && el.getClientRects().length && getComputedStyle(el).visibility === 'visible');
            const first = controls[0];
            const last = controls.at(-1);
            if (!first || event.target === (event.shiftKey ? first : last)) {
                event.preventDefault();
                (event.shiftKey ? last : first)?.focus();
            }
        });
    });

    // Dropdown Opsi per baris
    function toggleOpsiMenu(btn, e) {
        e.stopPropagation();
        const menu = btn.parentElement.querySelector('.opsi-dropdown');
        document.querySelectorAll('.opsi-dropdown').forEach(d => {
            if (d !== menu) d.style.display = 'none';
        });
        menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
    }
    document.addEventListener('click', function(event) {
        // Pemicu reset harus tetap terlihat agar fokus dapat dikembalikan.
        if (event.target.closest('[data-reset-trigger], #simantapConfirmModal, #modal_reset_pass')) return;
        document.querySelectorAll('.opsi-dropdown').forEach(d => d.style.display = 'none');
    });

    // Modal Tambah Pengguna
    function bukaModalTambah() {
        document.getElementById('modal_pengguna').showModal();
    }
    function tutupModalTambah() {
        document.getElementById('modal_pengguna').close();
    }
    function onChangeLevelModal(level) {
        document.getElementById('wrap_pilih_guru').style.display = level === 'guru' ? 'block' : 'none';
        document.getElementById('wrap_pilih_siswa').style.display = level === 'siswa' ? 'block' : 'none';
        const siswaInput = document.getElementById('modal_terhubung_siswa');
        if (level !== 'siswa') {
            siswaInput.disabled = true;
            siswaInput.value = '';
        }
    }
    function onSelectGuruModal(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;
        const uname = opt.getAttribute('data-username') || '';
        const nama = opt.getAttribute('data-nama') || '';
        document.getElementById('modal_username').value = uname;
        document.getElementById('modal_nama').value = nama;
        if (uname) document.getElementById('modal_email').value = uname + '@simantap.sch.id';
    }
    function onSelectSiswaModal(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) return;
        const uname = opt.getAttribute('data-username') || '';
        const nama = opt.getAttribute('data-nama') || '';
        const kelas = opt.getAttribute('data-kelas') || '';
        document.getElementById('modal_username').value = uname;
        document.getElementById('modal_nama').value = nama;
        document.getElementById('modal_kelas').value = kelas;
        if (uname) document.getElementById('modal_email').value = uname + '@simantap.sch.id';
        const siswaInput = document.getElementById('modal_terhubung_siswa');
        siswaInput.disabled = false;
        siswaInput.value = opt.value;
    }

    // Generate Semua Pengguna
    function generateSemuaPengguna() {
        const modal = document.getElementById('modal_generate_semua');
        document.getElementById('gen_icon_wrap').style.background = '#FEF3C7';
        document.getElementById('gen_icon_wrap').style.color = '#D97706';
        document.getElementById('gen_icon').className = 'fas fa-exclamation-triangle';
        document.getElementById('gen_title').textContent = 'Apakah Anda Yakin?';
        document.getElementById('gen_desc').innerHTML = 'Semua Data Pengguna untuk <b>Guru (PTK)</b> dan <b>Siswa</b> yang belum memiliki akun akan dibuat otomatis sesuai <b>NIP</b>, <b>NISN</b>, atau nama di database.';
        document.getElementById('gen_actions_confirm').style.display = 'flex';
        document.getElementById('gen_actions_done').style.display = 'none';
        const btnYa = document.getElementById('btn_ya_generate');
        btnYa.disabled = false;
        btnYa.innerHTML = '<i class="fas fa-check"></i> Ya, Buat!';
        modal.showModal();
        document.getElementById('btn_batal_generate').focus();
    }

    function tutupModalGenerate(cancelled) {
        document.getElementById('modal_generate_semua').close();
        if (cancelled && typeof showToast === 'function') {
            showToast('Dibatalkan - Batal membuat data pengguna', 'warning');
        }
    }

    function eksekusiGenerateSemua() {
        const btnYa = document.getElementById('btn_ya_generate');
        const btnBatal = document.getElementById('btn_batal_generate');
        btnYa.disabled = true;
        btnBatal.disabled = true;
        btnYa.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memproses...';

        fetch('{{ route("admin.users.generate-semua") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(async r => {
            const d = await r.json().catch(() => ({}));
            if (!r.ok || d.success === false) {
                throw new Error(d.message || ('Gagal memproses (HTTP ' + r.status + ')'));
            }
            return d;
        }).then(d => {
            document.getElementById('gen_icon_wrap').style.background = '#ECFDF5';
            document.getElementById('gen_icon_wrap').style.color = '#059669';
            document.getElementById('gen_icon').className = 'fas fa-check-circle';
            document.getElementById('gen_title').textContent = 'Generate Pengguna Selesai!';
            document.getElementById('gen_desc').textContent = d.message || 'Generate selesai.';
            document.getElementById('gen_actions_confirm').style.display = 'none';
            document.getElementById('gen_actions_done').style.display = 'flex';
            document.querySelector('#gen_actions_done button').focus();
            btnBatal.disabled = false;
            if (typeof showToast === 'function') showToast(d.message || 'Generate selesai', 'success');
        }).catch(err => {
            btnYa.disabled = false;
            btnBatal.disabled = false;
            btnYa.innerHTML = '<i class="fas fa-check"></i> Ya, Buat!';
            showToast('Gagal generate pengguna: ' + err.message, 'error');
        });
    }

    // Reset Password Instan + Salin Format WhatsApp
    let lastResetMeta = { nama: '', username: '', password: '' };

    async function resetPassPengguna(id, nama, username) {
        const ok = await window.simantapConfirm('Reset password untuk pengguna ' + nama + '?', { title: 'Reset Kata Sandi', confirmText: 'Ya, Reset' });
        if (!ok) return;
        fetch('/admin/users/' + id + '/reset-password', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        }).then(r => r.json()).then(d => {
            if (d.success) {
                lastResetMeta = { nama: nama || '', username: username || '', password: d.password_baru || '' };
                document.getElementById('reset_pass_text').textContent = d.message;
                document.getElementById('reset_pass_code').textContent = d.password_baru;
                document.getElementById('modal_reset_pass').showModal();
                showToast('Password Baru : ' + d.password_baru, 'success');
            } else {
                showToast(d.message || 'Gagal mereset password.', 'error');
            }
        }).catch(err => showToast('Terjadi kesalahan: ' + err.message, 'error'));
    }

    function salinPasswordBaru() {
        const code = document.getElementById('reset_pass_code').textContent;
        if (navigator.clipboard && code) {
            navigator.clipboard.writeText(code);
            showToast('Password disalin: ' + code, 'success');
        }
    }

    function salinInfoLoginWa() {
        const code = lastResetMeta.password || document.getElementById('reset_pass_code').textContent;
        const pesanWa = [
            '*Info Akses Login SIMANTAP*',
            'Nama: ' + (lastResetMeta.nama || '-'),
            'Username: ' + (lastResetMeta.username || '-'),
            'Password Baru: ' + code,
            'Link Login: ' + window.location.origin + '/login',
            '_Harap segera mengganti kata sandi setelah berhasil masuk._'
        ].join('\n');
        if (navigator.clipboard && code) {
            navigator.clipboard.writeText(pesanWa);
            showToast('Format info login siap tempel ke WhatsApp!', 'success');
        }
    }

    // Toggle Aktif / Non-Aktifkan (Blokir)
    async function toggleAktifPengguna(id, nama, isAktif) {
        const aksi = isAktif ? 'Non-aktifkan (Blokir)' : 'Aktifkan kembali';
        const ok = await window.simantapConfirm(aksi + ' pengguna ' + nama + '?', { title: 'Ubah Status Akun', confirmText: 'Ya, Lanjutkan', danger: isAktif });
        if (!ok) return;
        fetch('/admin/users/' + id + '/toggle-aktif', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        }).then(r => r.json()).then(d => {
            showToast(d.message || 'Status diperbarui.', d.success ? 'success' : 'error');
            if (d.success) setTimeout(() => location.reload(), 600);
        }).catch(err => showToast('Terjadi kesalahan: ' + err.message, 'error'));
    }

    // Copy, Export Excel (CSV), dan Print
    function getVisibleTableMatrix() {
        const rows = [['No', 'Username', 'Nama Pengguna', 'Email', 'Level', 'Status Aktif', 'Login Terakhir', 'Status Online']];
        document.querySelectorAll('#userBody tr').forEach(tr => {
            if (tr.style.display === 'none') return;
            const tds = tr.querySelectorAll('td');
            if (tds.length >= 8) {
                rows.push([
                    tds[0].innerText.trim(),
                    tds[1].innerText.trim(),
                    tds[2].innerText.replace(/\s+/g, ' ').trim(),
                    tds[3].innerText.trim(),
                    tds[4].innerText.trim(),
                    tds[5].innerText.trim(),
                    tds[6].innerText.trim(),
                    tds[7].innerText.trim()
                ]);
            }
        });
        return rows;
    }

    function copyTableData() {
        const text = getVisibleTableMatrix().map(r => r.join('\t')).join('\n');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(text);
            if (typeof showToast === 'function') showToast('Data pengguna disalin ke clipboard', 'success');
        }
    }

    function exportTableCsv() {
        const csv = getVisibleTableMatrix().map(r => r.map(c => '"' + String(c).replace(/"/g, '""') + '"').join(',')).join('\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'Data_Pengguna_SIMANTAP.csv';
        link.click();
    }

    function exportTablePdf() {
        const rows = getVisibleTableMatrix();
        const title = document.getElementById('tableTitle')?.textContent || 'Data Pengguna SIMANTAP';
        const win = window.open('', '_blank');
        if (!win) {
            window.print();
            return;
        }
        let html = '<!DOCTYPE html><html><head><title>' + title + '</title>';
        html += '<style>body{font-family:Arial,sans-serif;font-size:12px;padding:20px}h2{margin:0 0 12px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left}th{background:#f1f5f9}</style>';
        html += '</head><body><h2>' + title + '</h2><div class="table-wrapper"><table><thead><tr>';
        rows[0].forEach(h => { html += '<th>' + h + '</th>'; });
        html += '</tr></thead><tbody>';
        rows.slice(1).forEach(r => {
            html += '<tr>';
            r.forEach(c => { html += '<td>' + c + '</td>'; });
            html += '</tr>';
        });
        html += '</tbody></table></div><script>window.onload=function(){window.print();}<\/script></body></html>';
        win.document.open();
        win.document.write(html);
        win.document.close();
    }

    function printTableData() {
        window.print();
    }

    async function hapusUser(id, nama) {
        const ok = await window.simantapConfirm('Apakah yakin ingin menghapus data pengguna ' + nama + '?', { title: 'Hapus Pengguna', confirmText: 'Ya, Hapus' });
        if (ok) {
            fetch('/admin/users/' + id, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            }).then(r => { if (r.ok) location.reload(); else showToast('Gagal menghapus pengguna.', 'error'); })
              .catch(err => showToast('Terjadi kesalahan: ' + err.message, 'error'));
        }
    }

    async function hapusSemua(peran, jumlah) {
        var labels = { guru: 'Guru', siswa: 'Siswa', ortu: 'Orang Tua' };
        var label = labels[peran] || peran;
        const ok = await window.simantapConfirm('Hapus SEMUA akun ' + label + ' (' + jumlah + ' akun)?\n\nTindakan ini tidak dapat dibatalkan.', { title: 'Hapus Massal Akun', confirmText: 'Lanjutkan' });
        if (!ok) return;

        var frasa = 'HAPUS ' + String(peran).toUpperCase();
        var ketikan = prompt('Ketik persis: ' + frasa + '\nuntuk menghapus ' + jumlah + ' akun ' + label + '.');

        if (ketikan === null) return;

        if (String(ketikan).trim().toUpperCase() !== frasa) {
            showToast('Teks konfirmasi tidak cocok. Tidak ada akun yang dihapus.', 'warning');
            return;
        }

        fetch('{{ url("/admin/users/hapus-semua") }}/' + peran, {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ konfirmasi: frasa })
        }).then(function(r) {
            return r.json().then(function(d) {
                if (!r.ok) throw new Error(d.message || ('HTTP ' + r.status));
                return d;
            });
        }).then(function(d) {
            if (d.success) {
                showToast(d.message, 'success');
                setTimeout(() => location.reload(), 600);
            } else {
                showToast(d.message || 'Gagal menghapus', 'error');
            }
        }).catch(function(err) {
            showToast('Terjadi kesalahan: ' + err.message, 'error');
        });
    }

    function pratinjauResetMassal() {
        const form = document.getElementById('formResetMassal');
        const fd = new FormData(form);
        fd.delete('password_admin');
        const box = document.getElementById('rm_preview_box');
        fetch("{{ route('admin.users.reset-massal.pratinjau') }}", {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json'
            },
            body: fd
        }).then(function(r) { return r.json(); }).then(function(d) {
            box.style.display = 'block';
            box.textContent = 'Cocok: ' + d.total_cocok + ' akun | Akan diproses batch ini: ' + d.akan_diproses + ' (sisa: ' + d.sisa + ', estimasi ~' + d.estimasi_detik + ' detik).';
        }).catch(function() {
            box.style.display = 'block';
            box.textContent = 'Gagal memuat pratinjau.';
        });
    }
</script>

<style>
    .account-dialog {
        margin: auto;
        padding: 0;
        border: none;
        background: transparent;
        color: inherit;
        width: min(540px, calc(100% - 32px));
        max-height: calc(100dvh - 32px);
    }
    .account-dialog > div { margin-inline: auto; }
    .account-dialog::backdrop { background: rgba(15,23,42,0.55); }
    .active-tab {
        background: #1F3864 !important;
        color: #fff !important;
        border-color: #1F3864 !important;
    }
    .opsi-dropdown button:hover, .opsi-dropdown a:hover {
        background: #F8FAFC !important;
    }
</style>
@endpush
