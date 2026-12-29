<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Status Pendaftaran Sekolah - {{ platformBrandName() }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    @vite(['resources/css/auth-screens.css'])
    <script>try{if(window.localStorage.getItem('simantap-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>
    <div class="status-card">
        <div style="display:flex;justify-content:space-between;align-items:start;gap:12px;margin-bottom:16px;flex-wrap:wrap">
            <div>
                <h1 style="font-size:20px;color:var(--navy);margin-bottom:4px">{{ $tenant->nama_sekolah }}</h1>
                <p style="font-size:13px;color:var(--text-muted)">NPSN: <strong>{{ $tenant->npsn }}</strong> · Subdomain: <code>{{ $tenant->subdomain }}</code></p>
            </div>
            @if($tenant->approvalStatus() === 'approved' && $tenant->aktif)
                <span class="status-badge badge-approved">Aktif &amp; Disetujui</span>
            @elseif($tenant->approvalStatus() === 'rejected')
                <span class="status-badge badge-rejected">Ditolak</span>
            @else
                <span class="status-badge badge-pending">Menunggu Aktivasi</span>
            @endif
        </div>

        @if(session('success'))
            <div class="status" role="status">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="error" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="step-box">
            <div style="margin-bottom:10px">
                <strong>1. Verifikasi Email Operator:</strong>
                @if($tenant->isEmailVerified())
                    <span style="color:#067647;font-weight:700">✓ Sudah Terverifikasi</span>
                @else
                    <span style="color:#B54708;font-weight:700">Belum Diverifikasi</span>
                    <p style="font-size:12.5px;color:var(--text-muted);margin-top:4px">
                        Kami telah mengirimkan tautan verifikasi ke alamat email operator yang didaftarkan (<strong>{{ $maskedEmail }}</strong>). Periksa kotak masuk atau folder Spam Anda.
                    </p>
                @endif
            </div>
            <div>
                <strong>2. Persetujuan Super Administrator:</strong>
                @if($tenant->approvalStatus() === 'approved' && $tenant->aktif)
                    <span style="color:#067647;font-weight:700">✓ Sudah Disetujui</span>
                @elseif($tenant->approvalStatus() === 'rejected')
                    <span style="color:var(--bad);font-weight:700">Ditolak</span>
                    @if(!empty($tenant->meta['rejection_reason']))
                        <p style="font-size:12.5px;color:var(--bad);margin-top:4px">Alasan: {{ $tenant->meta['rejection_reason'] }}</p>
                    @endif
                @else
                    <span style="color:#B54708;font-weight:700">Menunggu Peninjauan</span>
                    <p style="font-size:12.5px;color:var(--text-muted);margin-top:4px">
                        Setelah email Anda terverifikasi, Super Administrator akan memvalidasi NPSN sekolah dan mengaktifkan akun Anda. Notifikasi akan dikirimkan melalui email.
                    </p>
                @endif
            </div>
        </div>

        @if(!$tenant->isEmailVerified())
            <form action="{{ route('sekolah.verify-email.resend', $tenant->uuid) }}" method="POST" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--border)">
                @csrf
                <div class="form-group" style="margin-bottom:10px">
                    <label for="fld-resend-email">Belum menerima email verifikasi? Masukkan email operator untuk kirim ulang:</label>
                    <input id="fld-resend-email" type="email" name="email" class="form-control" placeholder="Masukkan email operator yang didaftarkan" required>
                </div>
                <button type="submit" class="btn-primary">Kirim Ulang Email Verifikasi</button>
            </form>
        @endif

        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:20px;padding-top:16px;border-top:1px solid var(--border)">
            <a href="{{ route('login') }}" class="btn-outline-auth">&larr; Halaman Login</a>
            <a href="{{ route('sekolah.status', $tenant->uuid) }}" class="btn-outline-auth">Muat Ulang Status</a>
        </div>
    </div>
</body>
</html>
