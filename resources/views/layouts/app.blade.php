<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', platformBrandName())</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        document.documentElement.classList.add('js');
        try {
            if (window.localStorage.getItem('simantap-theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        } catch (e) {}
    </script>
    @if(auth()->check() && auth()->user()->peran === 'siswa')
    <style>
        :root {
            --navy: var(--violet);
            --navy-light: var(--violet-light);
            --navy-dark: var(--violet-dark);
        }
    </style>
    @elseif(auth()->check() && auth()->user()->peran === 'super_admin')
    <style>
        :root {
            --navy: #4338CA;
            --navy-light: #6366F1;
            --navy-dark: #312E81;
        }
    </style>
    @elseif(auth()->check() && auth()->user()->peran === 'admin')
    <style>
        :root {
            --navy: #065F46;
            --navy-light: #059669;
            --navy-dark: #064E3B;
        }
    </style>
    @endif
    <style>
        @media (max-width: 768px) {
            .topbar-left { min-width: 0; flex: 1; overflow: hidden; }
            .topbar-title { min-width: 0; flex: 1; }
            .topbar-title h1 { font-size: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .topbar-academic-pill { display: none !important; }
            .topbar-right { gap: 6px; flex-shrink: 0; }
            .header-actions .btn { padding: 6px 10px; font-size: 12.5px; }
            .page-content { padding-bottom: 88px !important; }
            #toTop { bottom: 80px !important; right: 16px !important; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
    
    <aside class="sidebar" id="sidebar">
        @php
            $currentUser = $layoutUser ?? auth()->user();
            $userFoto = $layoutUserFoto ?? null;
            $brandHref = ($currentUser && $currentUser->peran === 'super_admin') ? route('superadmin.dashboard') : route('home');
        @endphp
        <button type="button" id="sidebarClose" onclick="toggleSidebar()" aria-label="Tutup menu navigasi" hidden
                style="align-self:flex-end;padding:10px 16px;background:transparent;color:inherit;border:0;font-size:20px;cursor:pointer">&times;</button>
        <div class="sidebar-brand">
            <a href="{{ $brandHref }}" style="display:flex;align-items:center;gap:10px;text-decoration:none">
                <img src="{{ asset('images/logo-128.png') }}" alt="Logo {{ platformBrandName() }}" style="width:38px;height:38px;border-radius:10px;object-fit:cover;border:1.5px solid #B8860B;flex-shrink:0;box-shadow:0 2px 8px rgba(0,0,0,0.15)">
                <div>
                    <div class="brand-text">{{ platformBrandName() }}</div>
                    <div class="brand-sub" title="{{ $layoutNamaSekolah ?: 'Satuan Pendidikan' }}">{{ $layoutNamaSekolah ?: 'Satuan Pendidikan' }}</div>
                </div>
            </a>
        </div>
        <div class="sidebar-user">
            @if($userFoto)
                <img src="{{ $userFoto }}" alt="Foto" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0">
            @else
                <div class="avatar">{{ $currentUser ? substr($currentUser->nama_lengkap, 0, 2) : '?' }}</div>
            @endif
            <div class="user-info">
                <div class="user-name">{{ $currentUser ? $currentUser->nama_lengkap : 'Guest' }}</div>
                <div class="user-role">{{ $currentUser ? labelPeran($currentUser->peran) : '' }}</div>
            </div>
        </div>
        
        <nav class="sidebar-nav">
            @yield('sidebar')
        </nav>
        
        <div class="sidebar-footer">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    Keluar
                </button>
            </form>
        </div>
    </aside>
    
    @php
        $isImpersonating = session()->has('impersonator_id') || session()->has('admin_impersonator_id');
    @endphp
    <div class="main-content{{ $isImpersonating ? ' has-impersonate-banner' : '' }}">
        @if(session()->has('impersonator_id'))
            <div class="impersonate-banner" style="background:linear-gradient(135deg, #1E1B4B 0%, #4338CA 100%);color:#fff;padding:10px 24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px 16px;box-shadow:0 3px 12px rgba(67,56,202,0.3);position:sticky;top:0;z-index:999">
                <div style="display:flex;align-items:center;gap:10px;font-size:13px;flex:1 1 260px;min-width:0;flex-wrap:wrap">
                    <span style="background:var(--bad);color:#fff;font-weight:800;padding:3px 10px;border-radius:999px;font-size:11px;letter-spacing:0.5px;white-space:nowrap;flex-shrink:0">SUPER ADMIN CONNECT</span>
                    <span style="min-width:0;line-height:1.45">Anda terhubung masuk sebagai <b>{{ auth()->user()->nama_lengkap }}</b> ({{ auth()->user()->nama_pengguna }}). Sedang mengelola data sekolah ini.</span>
                </div>
                <form method="POST" action="{{ route('superadmin.impersonate.leave') }}" class="impersonate-banner-form" style="margin:0;flex-shrink:0">
                    @csrf
                    <button type="submit" class="btn btn-sm" style="background:#fff;color:#4338CA;font-weight:700;border:none;box-shadow:0 1px 3px rgba(0,0,0,0.2);cursor:pointer;white-space:nowrap">
                        <i class="fas fa-arrow-left"></i> Kembali ke Super Admin
                    </button>
                </form>
            </div>
        @elseif(session()->has('admin_impersonator_id'))
            <div class="impersonate-banner" style="background:linear-gradient(135deg, #065F46 0%, #059669 100%);color:#fff;padding:10px 24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px 16px;box-shadow:0 3px 12px rgba(5,150,105,0.3);position:sticky;top:0;z-index:999">
                <div style="display:flex;align-items:center;gap:10px;font-size:13px;flex:1 1 260px;min-width:0;flex-wrap:wrap">
                    <span style="background:#F59E0B;color:#111827;font-weight:800;padding:3px 10px;border-radius:999px;font-size:11px;letter-spacing:0.5px;white-space:nowrap;flex-shrink:0">ADMIN &rarr; GURU</span>
                    <span style="min-width:0;line-height:1.45">Anda sedang masuk sebagai Guru <b>{{ auth()->user()->nama_lengkap }}</b> ({{ auth()->user()->nama_pengguna }}).</span>
                </div>
                <form method="POST" action="{{ route('admin.impersonate.leave') }}" class="impersonate-banner-form" style="margin:0;flex-shrink:0">
                    @csrf
                    <button type="submit" class="btn btn-sm" style="background:#fff;color:#065F46;font-weight:700;border:none;box-shadow:0 1px 3px rgba(0,0,0,0.2);cursor:pointer;white-space:nowrap">
                        <i class="fas fa-arrow-left"></i> Kembali ke Admin
                    </button>
                </form>
            </div>
        @endif
        @php
            $globalMaintBanner = \App\Services\Platform\PlatformSettingService::maintenanceBanner();
            $sisaHariTenantAktif = null;
            $tglKedaluwarsaTenantAktif = null;
            if (auth()->check() && auth()->user()->peran === 'admin' && auth()->user()->tenant_id !== null) {
                $tenantBannerModel = \App\Modules\Tenant\Models\Tenant::find((int) auth()->user()->tenant_id);
                if ($tenantBannerModel && $tenantBannerModel->tgl_kedaluwarsa) {
                    $sisaHariTenantAktif = $tenantBannerModel->sisaHariLangganan();
                    $tglKedaluwarsaTenantAktif = $tenantBannerModel->tgl_kedaluwarsa;
                }
            }
        @endphp
        @if($globalMaintBanner['active'])
            @php
                $mbBg = $globalMaintBanner['level'] === 'critical' ? '#FEF2F2' : ($globalMaintBanner['level'] === 'info' ? '#EEF2FF' : '#FFFBEB');
                $mbBorder = $globalMaintBanner['level'] === 'critical' ? '#FCA5A5' : ($globalMaintBanner['level'] === 'info' ? '#C7D2FE' : '#FCD34D');
                $mbText = $globalMaintBanner['level'] === 'critical' ? 'var(--bad)' : ($globalMaintBanner['level'] === 'info' ? '#3730A3' : '#92400E');
            @endphp
            <div style="background:{{ $mbBg }};border-bottom:1px solid {{ $mbBorder }};color:{{ $mbText }};padding:9px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13px">
                <div>
                    <i class="fas fa-screwdriver-wrench"></i>
                    <b>Informasi Platform SIMANTAP:</b> {{ $globalMaintBanner['message'] }}
                </div>
                @if(auth()->check() && auth()->user()->peran === 'super_admin')
                    <a href="{{ route('superadmin.settings.index') }}" style="font-size:12px;font-weight:700;color:{{ $mbText }};text-decoration:underline;white-space:nowrap">Kelola Banner</a>
                @endif
            </div>
        @endif
        @if($sisaHariTenantAktif !== null && $sisaHariTenantAktif >= 0 && $sisaHariTenantAktif <= 14)
            <div style="background:#FFFBEB;border-bottom:1px solid #FCD34D;color:#92400E;padding:10px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;font-size:13px;flex-wrap:wrap">
                <div>
                    <i class="fas fa-clock"></i>
                    <b>Pengingat Masa Aktif Layanan:</b> Paket sekolah Anda akan jatuh tempo dalam <b>{{ $sisaHariTenantAktif }} hari</b> ({{ $tglKedaluwarsaTenantAktif->format('d-m-Y') }}).
                </div>
                <a href="{{ route('admin.tagihan.index') }}" class="btn btn-xs" style="background:#92400E;color:#fff;font-weight:700;border:none;text-decoration:none">
                    <i class="fas fa-file-invoice-dollar"></i> Lihat Tagihan &amp; Perpanjang
                </a>
            </div>
        @endif
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="topbar-toggle" id="sidebarToggleBtn" onclick="toggleSidebar()" aria-label="Buka Menu Navigasi" aria-controls="sidebar" aria-expanded="false">
                    <i class="fas fa-bars" aria-hidden="true"></i>
                </button>
                <div class="topbar-title">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        <h1 style="margin:0">@yield('page_title', 'Dashboard')</h1>
                        @if($currentUser && $currentUser->peran === 'super_admin')
                            <span class="topbar-academic-pill" style="background:#EEF2FF;color:#4338CA;border-color:#C7D2FE;font-weight:700">
                                <i class="fas fa-shield-halved"></i> SUPER ADMIN
                            </span>
                        @elseif($acad = semesterAktifLabel())
                            <span class="topbar-academic-pill" title="Tahun Ajaran & Semester Aktif">
                                <i class="fas fa-calendar-alt"></i> {{ $acad }}
                            </span>
                        @endif
                    </div>
                    <div class="subtitle">@yield('page_subtitle', '')</div>
                </div>
            </div>
            
            <div class="topbar-right">
                {{-- Aksi Halaman (Diposisikan di kiri Profil Pengguna) --}}
                @if(View::hasSection('header_actions'))
                    <div class="header-actions" style="display:flex;align-items:center;gap:8px">
                        @yield('header_actions')
                    </div>
                @endif

                <button type="button" class="topbar-search-btn" onclick="openCommandPalette()" title="Cari Menu Cepat (Ctrl+K)">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <span class="search-hint">Cari menu...</span>
                    <kbd>Ctrl K</kbd>
                </button>
                <button type="button" class="topbar-btn" id="appThemeToggle" onclick="toggleAppTheme()" title="Ubah Mode Gelap / Terang" aria-label="Ubah Mode Gelap / Terang">
                    <i class="fas fa-moon" aria-hidden="true"></i>
                </button>
                <div class="notif-wrap">
                    @php $notifs = $layoutNotifs ?? []; @endphp
                    <button type="button" class="topbar-btn" id="notifBtn" title="Notifikasi & Tugas" aria-label="Notifikasi & Tugas" aria-haspopup="true" aria-expanded="false" aria-controls="notifPanel" onclick="toggleTopbarPanel('notif')" style="position:relative">
                        <i class="fas fa-bell" aria-hidden="true"></i>
                        @if(count($notifs) > 0)
                            <span style="position:absolute;top:2px;right:2px;min-width:16px;height:16px;border-radius:999px;background:var(--bad);color:#fff;font-size:10px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;padding:0 4px">{{ count($notifs) }}</span>
                        @endif
                    </button>
                    <div class="notif-panel" id="notifPanel" role="region" aria-labelledby="notifPanelTitle">
                        <div class="notif-head" id="notifPanelTitle">Notifikasi &amp; Tugas</div>
                        @forelse($notifs as $notif)
                            @if(!empty($notif['url']))
                                <a href="{{ $notif['url'] }}" class="notif-item" style="text-decoration:none;color:inherit">
                                    <i class="{{ $notif['icon'] }}" aria-hidden="true"></i>
                                    <div>
                                        <div>{{ $notif['teks'] }}</div>
                                        <small>{{ $notif['waktu'] }}</small>
                                    </div>
                                </a>
                            @else
                                <div class="notif-item">
                                    <i class="{{ $notif['icon'] }}" aria-hidden="true"></i>
                                    <div>
                                        <div>{{ $notif['teks'] }}</div>
                                        <small>{{ $notif['waktu'] }}</small>
                                    </div>
                                </div>
                            @endif
                        @empty
                            <div class="notif-empty">
                                <span class="icon" aria-hidden="true"><i class="fas fa-bell-slash"></i></span>
                                Belum ada notifikasi baru.
                            </div>
                        @endforelse
                    </div>
                </div>
                
                {{-- Profil Pengguna Selalu di Posisi Paling Kanan --}}
                <div class="user-dropdown">
                    <button type="button" class="user-dropdown-trigger" id="userMenuBtn" aria-haspopup="menu" aria-expanded="false" aria-controls="userMenuPanel" onclick="toggleTopbarPanel('user')">
                        @if($userFoto)
                            <img src="{{ $userFoto }}" alt="Foto" class="avatar-sm" style="object-fit:cover">
                        @else
                            <div class="avatar-sm" aria-hidden="true">{{ $currentUser ? substr($currentUser->nama_lengkap, 0, 2) : '?' }}</div>
                        @endif
                        <span class="user-name">{{ $currentUser ? $currentUser->nama_lengkap : 'Guest' }}</span>
                        <i class="fas fa-chevron-down chevron" aria-hidden="true"></i>
                    </button>
                    <div class="dropdown-menu" id="userMenuPanel" role="menu" aria-labelledby="userMenuBtn">
                        @if($currentUser && $currentUser->peran === 'super_admin')
                            <div class="dropdown-label">Super Administrator</div>
                            <a href="{{ route('superadmin.dashboard') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-tachometer-alt" aria-hidden="true"></i> Dasbor Multi-Sekolah</a>
                            <a href="{{ route('superadmin.notifications.index') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-bullhorn" aria-hidden="true"></i> Pemberitahuan &amp; Tiket</a>
                            <a href="{{ route('superadmin.tenants.index') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-school" aria-hidden="true"></i> Katalog Sekolah</a>
                            <a href="{{ route('superadmin.users.index') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-users" aria-hidden="true"></i> Semua Pengguna</a>
                            <div class="dropdown-divider" role="separator"></div>
                            <a href="{{ route('account.profile.show') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-user-cog" aria-hidden="true"></i> Profil &amp; Ubah Sandi</a>
                            <a href="{{ route('account.mfa.show') }}" role="menuitem" class="dropdown-item dropdown-item-sa"><i class="fas fa-shield-halved" aria-hidden="true"></i> Keamanan MFA</a>
                        @elseif($currentUser && $currentUser->peran === 'admin')
                            <a href="{{ route('home') }}" role="menuitem" class="dropdown-item"><i class="fas fa-home" aria-hidden="true"></i> Beranda</a>
                            <a href="{{ route('admin.profile') }}" role="menuitem" class="dropdown-item"><i class="fas fa-user-shield" aria-hidden="true"></i> Profil Admin</a>
                        @elseif($currentUser && $currentUser->peran === 'siswa')
                            <a href="{{ route('home') }}" role="menuitem" class="dropdown-item"><i class="fas fa-home" aria-hidden="true"></i> Beranda</a>
                            <a href="{{ route('siswa.profil.show') }}" role="menuitem" class="dropdown-item"><i class="fas fa-user" aria-hidden="true"></i> Profil Saya</a>
                        @else
                            <a href="{{ route('home') }}" role="menuitem" class="dropdown-item"><i class="fas fa-home" aria-hidden="true"></i> Beranda</a>
                            @if($currentUser)
                                <a href="{{ route('account.profile.show') }}" role="menuitem" class="dropdown-item"><i class="fas fa-user-cog" aria-hidden="true"></i> Profil &amp; Ubah Sandi</a>
                            @endif
                        @endif
                        <div class="dropdown-divider" role="separator"></div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" role="menuitem" class="dropdown-item dropdown-item-danger"><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Keluar</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>
        @yield('after_topbar')
        
        <main class="page-content" id="main-content" tabindex="-1">
            @if(session('info'))
                <div class="note note-dismissible" role="status" style="margin-bottom:16px">
                    <i class="fas fa-info-circle" aria-hidden="true"></i>
                    <div>{{ session('info') }}</div>
                    <button type="button" class="note-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
            @endif
            @if(session('warning'))
                <div class="note note-warn note-dismissible" role="alert" style="margin-bottom:16px">
                    <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                    <div>{{ session('warning') }}</div>
                    <button type="button" class="note-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
            @endif
            @if(session('success'))
                <div class="note note-ok note-dismissible" role="status" style="margin-bottom:16px">
                    <i class="fas fa-check-circle" aria-hidden="true"></i>
                    <div>{{ session('success') }}</div>
                    <button type="button" class="note-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
            @endif
            @if(session('error'))
                <div class="note note-bad note-dismissible" role="alert" style="margin-bottom:16px">
                    <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                    <div>{{ session('error') }}</div>
                    <button type="button" class="note-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
            @endif
            @if(isset($errors) && $errors->any())
                <div class="note note-bad note-dismissible" role="alert" style="margin-bottom:16px">
                    <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                    <div>
                        Periksa kembali isian berikut:
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <button type="button" class="note-close" onclick="this.parentElement.remove()" aria-label="Tutup notifikasi"><i class="fas fa-times" aria-hidden="true"></i></button>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
    
    <div class="simantap-modal-backdrop" id="simantapConfirmModal" role="dialog" aria-modal="true" aria-labelledby="simantapConfirmTitle" hidden>
        <div class="simantap-modal">
            <div class="simantap-modal-head">
                <i class="fas fa-exclamation-triangle" style="color:var(--warn)" aria-hidden="true"></i>
                <span id="simantapConfirmTitle">Konfirmasi Tindakan</span>
            </div>
            <div class="simantap-modal-body" id="simantapConfirmMessage"></div>
            <div class="simantap-modal-foot">
                <button type="button" class="btn btn-secondary" id="simantapConfirmCancel">Batal</button>
                <button type="button" class="btn btn-danger" id="simantapConfirmOk">Ya, Lanjutkan</button>
            </div>
        </div>
    </div>

    <div class="toast-container" id="toastContainer"></div>
    
    <script>
        const sidebarMedia = window.matchMedia('(max-width: 768px)');
        const sidebarPanel = document.getElementById('sidebar');
        const sidebarCloseButton = document.getElementById('sidebarClose');
        const sidebarTrigger = document.getElementById('sidebarToggleBtn');
        let sidebarOpener = null;

        function setSidebarOpen(open) {
            const mobile = sidebarMedia.matches;
            const expanded = mobile && open;
            sidebarPanel.inert = mobile && !expanded;
            sidebarPanel.classList.toggle('open', expanded);
            sidebarCloseButton.hidden = !expanded;
            document.getElementById('sidebarOverlay').classList.toggle('active', expanded);
            document.querySelectorAll('#sidebarToggleBtn, .mobile-bottom-nav [onclick*="toggleSidebar"]').forEach(button => {
                button.setAttribute('aria-expanded', String(expanded));
                button.setAttribute('aria-controls', 'sidebar');
            });
            if (expanded) {
                sidebarOpener = document.activeElement.closest('button') || sidebarTrigger;
                sidebarCloseButton.focus();
            } else if (sidebarOpener) {
                if (mobile) sidebarOpener.focus();
                sidebarOpener = null;
            }
        }
        function toggleSidebar() {
            setSidebarOpen(!sidebarPanel.classList.contains('open'));
        }
        sidebarMedia.addEventListener('change', () => setSidebarOpen(false));
        document.addEventListener('DOMContentLoaded', () => setSidebarOpen(false));
        document.addEventListener('keydown', function(event) {
            if (!sidebarPanel.classList.contains('open') || event.defaultPrevented ||
                document.querySelector('dialog[open], #simantapConfirmModal:not([hidden])')) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopImmediatePropagation();
                setSidebarOpen(false);
            } else if (event.key === 'Tab') {
                const last = sidebarPanel.querySelector('.logout-btn');
                if (event.shiftKey && document.activeElement === sidebarCloseButton) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    sidebarCloseButton.focus();
                }
            }
        });
        function closeTopbarPanels(restoreFocusFor) {
            const notifPanel = document.getElementById('notifPanel');
            const notifBtn = document.getElementById('notifBtn');
            const userPanel = document.getElementById('userMenuPanel');
            const userBtn = document.getElementById('userMenuBtn');
            if (notifPanel) notifPanel.classList.remove('show');
            if (notifBtn) notifBtn.setAttribute('aria-expanded', 'false');
            if (userPanel) userPanel.classList.remove('show');
            if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocusFor === 'notif' && notifBtn) notifBtn.focus();
            if (restoreFocusFor === 'user' && userBtn) userBtn.focus();
        }
        function toggleTopbarPanel(which) {
            const isNotif = which === 'notif';
            const panel = document.getElementById(isNotif ? 'notifPanel' : 'userMenuPanel');
            const btn = document.getElementById(isNotif ? 'notifBtn' : 'userMenuBtn');
            if (!panel || !btn) return;
            const willOpen = !panel.classList.contains('show');
            closeTopbarPanels();
            if (willOpen) {
                panel.classList.add('show');
                btn.setAttribute('aria-expanded', 'true');
            }
        }
        document.addEventListener('click', function(e) {
            const dropdown = document.querySelector('.user-dropdown');
            const userPanel = document.getElementById('userMenuPanel');
            const userBtn = document.getElementById('userMenuBtn');
            if (dropdown && userPanel && !dropdown.contains(e.target)) {
                userPanel.classList.remove('show');
                if (userBtn) userBtn.setAttribute('aria-expanded', 'false');
            }
            const notifWrap = document.querySelector('.notif-wrap');
            const notifPanel = document.getElementById('notifPanel');
            const notifBtn = document.getElementById('notifBtn');
            if (notifWrap && notifPanel && !notifWrap.contains(e.target)) {
                notifPanel.classList.remove('show');
                if (notifBtn) notifBtn.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Escape') return;
            const notifPanel = document.getElementById('notifPanel');
            if (notifPanel && notifPanel.classList.contains('show')) {
                closeTopbarPanels('notif');
                return;
            }
            const userPanel = document.getElementById('userMenuPanel');
            if (userPanel && userPanel.classList.contains('show')) {
                closeTopbarPanels('user');
            }
        });
        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast toast-${type}`;
            const icons = { success: '✅', error: '❌', warning: '⚠️' };
            toast.textContent = `${icons[type] || '📢'} ${message}`;
            container.appendChild(toast);
            setTimeout(() => { toast.style.opacity = '0'; toast.style.transform = 'translateX(100px)'; setTimeout(() => toast.remove(), 300); }, 3000);
        }
        window.simantapConfirm = function(message, options = {}) {
            const backdrop = document.getElementById('simantapConfirmModal');
            if (!backdrop) return Promise.resolve(window.confirm(message));
            const titleEl = document.getElementById('simantapConfirmTitle');
            const msgEl = document.getElementById('simantapConfirmMessage');
            const okBtn = document.getElementById('simantapConfirmOk');
            const cancelBtn = document.getElementById('simantapConfirmCancel');
            const previousFocus = document.activeElement;
            titleEl.textContent = options.title || 'Konfirmasi Tindakan';
            msgEl.textContent = String(message || 'Lanjutkan tindakan ini?');
            okBtn.textContent = options.confirmText || 'Ya, Lanjutkan';
            okBtn.className = options.danger === false ? 'btn btn-primary' : 'btn btn-danger';
            backdrop.hidden = false;
            okBtn.focus();
            return new Promise((resolve) => {
                const cleanup = (result) => {
                    backdrop.hidden = true;
                    okBtn.removeEventListener('click', onOk);
                    cancelBtn.removeEventListener('click', onCancel);
                    backdrop.removeEventListener('click', onBackdrop);
                    document.removeEventListener('keydown', onKey);
                    if (previousFocus && typeof previousFocus.focus === 'function') {
                        previousFocus.focus();
                    }
                    resolve(result);
                };
                const onOk = () => cleanup(true);
                const onCancel = () => cleanup(false);
                const onBackdrop = (ev) => { if (ev.target === backdrop) cleanup(false); };
                const onKey = (ev) => {
                    if (ev.key === 'Escape') {
                        ev.preventDefault();
                        cleanup(false);
                        return;
                    }
                    if (ev.key === 'Tab') {
                        if (ev.shiftKey && document.activeElement === cancelBtn) {
                            ev.preventDefault();
                            okBtn.focus();
                        } else if (!ev.shiftKey && document.activeElement === okBtn) {
                            ev.preventDefault();
                            cancelBtn.focus();
                        }
                    }
                };
                okBtn.addEventListener('click', onOk);
                cancelBtn.addEventListener('click', onCancel);
                backdrop.addEventListener('click', onBackdrop);
                document.addEventListener('keydown', onKey);
            });
        };
    </script>
    <x-command-palette />
    <x-mobile-bottom-nav />
    @stack('scripts')
</body>
</html>
