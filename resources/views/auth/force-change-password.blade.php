<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Ganti Password - {{ platformBrandName() }}</title>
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
        <div class="login-card">
            <div class="brand">
                <img src="{{ asset('images/logo-128.png') }}" alt="Logo {{ platformBrandName() }}">
                <h1><span class="dot"></span>{{ platformBrandName() }}</h1>
                <p>Ubah Password Pertama Kali</p>
            </div>

            @if(session('warning'))
                <div class="auth-warning" role="alert">{{ session('warning') }}</div>
            @endif

            @if($errors->any())
                <div class="error" role="alert">{{ $errors->first() }}</div>
            @endif

            <div class="auth-info">
                Anda harus mengubah password sebelum melanjutkan.
                <ul>
                    <li>Masukkan password saat ini untuk verifikasi</li>
                    <li>Minimal 8 karakter</li>
                    <li>Tidak boleh sama dengan password lama</li>
                </ul>
            </div>

            <form method="POST" action="{{ route('force-password-change.update') }}">
                @csrf
                @method('PUT')
                <div class="form-group">
                    <label for="kata_sandi_saat_ini">Password Saat Ini</label>
                    <input type="password" id="kata_sandi_saat_ini" name="kata_sandi_saat_ini" class="form-control" required autofocus autocomplete="current-password" placeholder="Masukkan password saat ini">
                </div>
                <div class="form-group">
                    <label for="password">Password Baru</label>
                    <input type="password" id="password" name="password" class="form-control" required autocomplete="new-password" placeholder="Masukkan password baru (min. 8 karakter)">
                </div>
                <div class="form-group">
                    <label for="password_confirmation">Konfirmasi Password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" required autocomplete="new-password" placeholder="Ulangi password baru">
                </div>
                <button type="submit" class="btn-primary">Simpan &amp; Lanjutkan</button>
            </form>
        </div>
    </div>
</body>
</html>
