<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Lupa Kata Sandi - {{ platformBrandName() }}</title>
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
                <p>Atur ulang kata sandi akun</p>
            </div>

            @if(session('status'))
                <div class="status" role="status">{{ session('status') }}</div>
            @endif

            @if($errors->any())
                <div class="error" role="alert">{{ $errors->first() }}</div>
            @endif

            <p class="auth-hint">Masukkan nama pengguna atau email yang terdaftar. Tautan reset hanya dapat dikirim jika akun sudah memiliki email.</p>

            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="form-group">
                    <label for="login">Nama Pengguna / Email</label>
                    <input type="text" id="login" name="login" class="form-control" value="{{ old('login') }}" required autofocus placeholder="contoh: guru01 atau guru@sekolah.sch.id">
                </div>
                <button type="submit" class="btn-primary">Kirim Tautan Reset</button>
            </form>
        </div>
    </div>
</body>
</html>
