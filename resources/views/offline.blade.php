@php
    $brandName = platformBrandName();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sedang Offline — {{ $brandName }}</title>
    <meta name="theme-color" content="#1F3864">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #F0F2F5;
            color: #101828;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .offline-card {
            background: #fff;
            border: 1px solid #E4E7EC;
            border-radius: 16px;
            max-width: 460px;
            width: 100%;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 8px 30px rgba(16, 24, 40, 0.08);
        }
        .offline-icon {
            width: 64px;
            height: 64px;
            margin: 0 auto 18px;
            border-radius: 16px;
            background: #EEF2F9;
            color: #1F3864;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
        }
        h1 { font-size: 22px; font-weight: 800; color: #1F3864; margin-bottom: 10px; }
        p { font-size: 14px; color: #475467; line-height: 1.65; margin-bottom: 22px; }
        .btn-reload {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 22px;
            border-radius: 10px;
            border: none;
            background: #1F3864;
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-reload:hover { background: #152A4A; }
        .offline-tip {
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid #E4E7EC;
            font-size: 12.5px;
            color: #667085;
        }
    </style>
</head>
<body>
    <main class="offline-card">
        <div class="offline-icon" aria-hidden="true">📡</div>
        <h1>Koneksi Internet Terputus</h1>
        <p>Perangkat Anda sedang tidak terhubung ke jaringan. Periksa Wi-Fi atau paket data Anda lalu muat ulang halaman untuk melanjutkan di <strong>{{ $brandName }}</strong>.</p>
        <button type="button" class="btn-reload" onclick="window.location.reload()">Muat Ulang Halaman</button>
        <p class="offline-tip">Jika sedang mengerjakan ujian CBT/Tryout, jawaban yang sudah tersimpan aman di server dan dapat dilanjutkan begitu koneksi pulih.</p>
    </main>
</body>
</html>
