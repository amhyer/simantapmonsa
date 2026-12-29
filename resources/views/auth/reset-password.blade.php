<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Reset Kata Sandi - {{ platformBrandName() }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    @vite(['resources/css/auth-screens.css'])
    <script>try{if(window.localStorage.getItem('simantap-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>
    <div class="login-container">
        <div class="back-nav">
            <a href="{{ route('login') }}" class="back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                <span>Kembali ke Halaman Masuk</span>
            </a>
        </div>

        <div class="login-card">
            <div class="brand">
                <img src="{{ asset('images/logo-128.png') }}" alt="Logo {{ platformBrandName() }}">
                <h1><span class="dot"></span>{{ platformBrandName() }}</h1>
                <p>Buat kata sandi baru</p>
            </div>

            @if($errors->any())
                <div class="error" role="alert">{{ $errors->first() }}</div>
            @endif

            <p class="auth-hint">Sandi minimal 8 karakter. Setelah berhasil, semua sesi lama tidak lagi memakai sandi lama.</p>

            <form method="POST" action="{{ route('password.update') }}">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <div class="form-group">
                    <label for="email">Email Akun</label>
                    <input type="email" id="email" name="email" class="form-control" value="{{ old('email', $email) }}" required autocomplete="email">
                </div>
                <div class="form-group">
                    <label for="kata_sandi">Kata Sandi Baru</label>
                    <input type="password" id="kata_sandi" name="kata_sandi" class="form-control" required autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="kata_sandi_confirmation">Ulangi Kata Sandi Baru</label>
                    <input type="password" id="kata_sandi_confirmation" name="kata_sandi_confirmation" class="form-control" required autocomplete="new-password">
                </div>
                <button type="submit" class="btn-primary">Simpan Kata Sandi Baru</button>
            </form>
        </div>
    </div>
</body>
</html>
