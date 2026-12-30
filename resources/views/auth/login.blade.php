<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk - {{ platformBrandName() }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    @vite(['resources/css/auth-screens.css'])
    <script>try{if(window.localStorage.getItem('simantap-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>
    <main class="login-container">
        {{-- Tombol Kembali ke Halaman Utama / Landing Page --}}
        <div class="back-nav">
            <a href="{{ route('landing') }}" class="back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Kembali ke Beranda</span>
            </a>
        </div>

        <div class="login-card">
            <div class="brand">
                <img src="{{ asset('images/logo-128.png') }}" alt="Logo {{ platformBrandName() }}">
                <h1><span class="dot"></span>{{ platformBrandName() }}</h1>
                <p>
                    Situs Mandiri Terintegrasi Aplikasi Pembelajaran
                    <span class="sub-sch">{{ $layoutNamaSekolah ?? platformBrandName() }}</span>
                </p>
            </div>

            @if($errors->any())
                <div class="error" role="alert">
                    {{ $errors->first() }}
                </div>
            @endif

            @if(session('success'))
                <div class="status" role="status">
                    {{ session('success') }}
                </div>
            @endif

            @if(session('status'))
                <div class="status" role="status">
                    {{ session('status') }}
                </div>
            @endif

            @if(session('pending_tenant_uuid'))
                <div style="background:#FEF3E2;border-left:3px solid #B54708;color:#714B00;padding:12px 14px;border-radius:8px;font-size:13px;margin-bottom:18px">
                    <div style="font-weight:700;margin-bottom:6px">Status Pendaftaran: {{ session('pending_school_name') }}</div>
                    <div style="margin-bottom:10px">
                        <a href="{{ route('sekolah.status', session('pending_tenant_uuid')) }}" style="color:#1F3864;font-weight:700;text-decoration:underline">
                            Lihat Status Pendaftaran Sekolah &rarr;
                        </a>
                    </div>
                    <form method="POST" action="{{ route('sekolah.verify-email.resend', session('pending_tenant_uuid')) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                        @csrf
                        <label for="verification-email" style="flex-basis:100%">Email operator terdaftar</label>
                        <input type="email" name="email" id="verification-email" autocomplete="email" required class="form-control" style="flex:1;min-width:170px;padding:8px 10px;font-size:12.5px">
                        <button type="submit" style="padding:8px 12px;background:#1F3864;color:#fff;border:none;border-radius:8px;font-size:12.5px;font-weight:600;cursor:pointer">
                            Kirim Ulang Verifikasi
                        </button>
                    </form>
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="form-group">
                    <label for="nama_pengguna">Nama Pengguna (Username)</label>
                    <input type="text" id="nama_pengguna" name="nama_pengguna" class="form-control" value="{{ old('nama_pengguna') }}" required autofocus placeholder="Masukkan nama pengguna" autocomplete="username">
                </div>

                <div class="form-group">
                    <label for="kata_sandi">Kata Sandi</label>
                    <div class="password-wrapper">
                        <input type="password" id="kata_sandi" name="kata_sandi" class="form-control" required placeholder="Masukkan kata sandi" autocomplete="current-password">
                        <button type="button" class="btn-toggle-password" id="btnTogglePassword" aria-label="Lihat atau sembunyikan sandi" aria-pressed="false">
                            {{-- Ikon Mata Terbuka (Default saat password tersembunyi) --}}
                            <svg id="eyeIcon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            {{-- Ikon Mata Tertutup/Dicoret (Saat password terlihat) --}}
                            <svg id="eyeSlashIcon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-primary">Masuk ke Sistem</button>
            </form>

            <div class="auth-footer-links">
                <a href="{{ route('password.request') }}">Lupa kata sandi?</a>
                @if(config('simantap.school_registration_enabled', true))
                    <a href="{{ route('sekolah.register') }}">Daftarkan Akun Sekolah &rarr;</a>
                @endif
            </div>

            <div style="margin-top:14px;padding-top:12px;border-top:1px solid #EAECF0;font-size:12px;color:#667085;text-align:center;line-height:1.5">
                Pendaftaran mandiri hanya tersedia untuk <b>Akun Sekolah</b>.<br>
                Akun Guru, Siswa, dan Orang Tua dibuat oleh Administrator Sekolah.
            </div>

            @if(app()->environment('local'))
                <div class="demo-box">
                    <b>Demo Akun:</b> admin / admin123
                </div>
            @endif
        </div>
    </main>

    <script>
        (function () {
            const passwordInput = document.getElementById('kata_sandi');
            const toggleBtn = document.getElementById('btnTogglePassword');
            const eyeIcon = document.getElementById('eyeIcon');
            const eyeSlashIcon = document.getElementById('eyeSlashIcon');

            if (toggleBtn && passwordInput) {
                toggleBtn.addEventListener('click', function (event) {
                    const isPassword = passwordInput.type === 'password';
                    passwordInput.type = isPassword ? 'text' : 'password';
                    toggleBtn.setAttribute('aria-label', isPassword ? 'Sembunyikan sandi' : 'Lihat atau sembunyikan sandi');
                    toggleBtn.setAttribute('aria-pressed', isPassword ? 'true' : 'false');

                    if (eyeIcon && eyeSlashIcon) {
                        eyeIcon.style.display = isPassword ? 'none' : 'block';
                        eyeSlashIcon.style.display = isPassword ? 'block' : 'none';
                    }
                    // Aktivasi keyboard tetap di tombol agar Tab maju ke kontrol berikutnya.
                    if (event.detail > 0) passwordInput.focus();
                });
            }
        })();
    </script>
</body>
</html>
