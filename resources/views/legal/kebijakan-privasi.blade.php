@php
    $brandName = platformBrandName();
    $supportContact = \App\Services\Platform\PlatformSettingService::supportContact();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kebijakan Privasi — {{ $brandName }}</title>
    <meta name="description" content="Kebijakan Privasi dan Pelindungan Data Pribadi pada platform pembelajaran {{ $brandName }}.">
    <link rel="canonical" href="{{ route('legal.privasi') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#1F3864">
    @vite(['resources/css/auth-screens.css'])
    <style>
        .legal-wrap { max-width: 860px; margin: 32px auto; padding: 0 20px 48px; }
        .legal-card { background: #fff; border: 1px solid #E4E7EC; border-radius: 16px; padding: 36px; box-shadow: 0 4px 20px rgba(16,24,40,.06); color: #101828; line-height: 1.75; }
        .legal-card h1 { font-size: 28px; font-weight: 800; color: #1F3864; margin-bottom: 6px; }
        .legal-meta { font-size: 13px; color: #667085; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #E4E7EC; }
        .legal-card h2 { font-size: 18px; font-weight: 700; color: #1F3864; margin: 24px 0 8px; }
        .legal-card p, .legal-card li { font-size: 14.5px; color: #344054; }
        .legal-card ul { padding-left: 20px; margin: 8px 0 12px; }
        .legal-card li { margin-bottom: 6px; }
        .legal-nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 10px; }
        .legal-nav a { color: #1F3864; font-weight: 600; font-size: 14px; text-decoration: none; }
        .legal-nav a:hover { text-decoration: underline; }
    </style>
    <script>try{if(window.localStorage.getItem('simantap-theme')==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>
    <main class="legal-wrap">
        <nav class="legal-nav" aria-label="Navigasi halaman legal">
            <a href="{{ route('landing') }}">&larr; Kembali ke Beranda</a>
            <div style="display:flex;gap:16px">
                <a href="{{ route('legal.syarat') }}">Syarat &amp; Ketentuan</a>
                <a href="{{ route('login') }}">Masuk</a>
            </div>
        </nav>

        <article class="legal-card">
            <h1>Kebijakan Privasi</h1>
            <p class="legal-meta">Platform {{ $brandName }} &bull; Selaras dengan prinsip UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP)</p>

            <h2>1. Data yang Dikelola</h2>
            <p>{{ $brandName }} memproses data yang dimasukkan atau disinkronkan oleh satuan pendidikan (sekolah) untuk keperluan operasional pembelajaran, penilaian, presensi, dan pelaporan akademik, meliputi:</p>
            <ul>
                <li>Identitas sekolah (NPSN, nama sekolah, alamat, jenjang, dan konfigurasi akademik).</li>
                <li>Data akun pengguna (nama, nama pengguna, peran, email opsional, serta log aktivitas sistem).</li>
                <li>Data peserta didik dan orang tua/wali (NIS/NISN, rombel, foto siswa privat, kehadiran, nilai e-Rapor, hasil asesmen CBT/Tryout/TKA, catatan, dan laporan 7 Kebiasaan).</li>
                <li>Data presensi pegawai (waktu hadir/pulang dan koordinat lokasi saat presensi geofence diaktifkan oleh sekolah).</li>
            </ul>

            <h2>2. Tujuan Pemrosesan &amp; Kepemilikan Data</h2>
            <p>Seluruh data akademik dan kesiswaan tetap menjadi milik penuh satuan pendidikan masing-masing. {{ $brandName }} hanya memproses data untuk menyediakan layanan pembelajaran, e-Rapor, asesmen, presensi, integrasi Dapodik/Google Sheets (bila diaktifkan sekolah), dan pencadangan data.</p>

            <h2>3. Isolasi &amp; Keamanan Data</h2>
            <ul>
                <li><strong>Isolasi Multi-Sekolah:</strong> Pada mode multi-sekolah, setiap satuan pendidikan terisolasi secara ketat pada tingkat basis data dan penyimpanan berkas.</li>
                <li><strong>Privasi Foto:</strong> Foto siswa dan pegawai disimpan di penyimpanan privat dan hanya disajikan melalui rute terautentikasi sesuai hak akses peran.</li>
                <li><strong>Keamanan Akun:</strong> Kata sandi dienkripsi dengan bcrypt, mendukung wajib ganti sandi awal, pembatasan percobaan masuk (rate limiting), autentikasi dua faktor (MFA/TOTP), serta pencatatan audit perubahan nilai e-Rapor berantai hash.</li>
            </ul>

            <h2>4. Cookie &amp; Penyimpanan Lokal</h2>
            <p>Situs ini menggunakan cookie sesi esensial untuk menjaga keamanan autentikasi dan perlindungan CSRF, serta penyimpanan lokal peramban (<em>localStorage</em>) untuk mengingat preferensi tampilan pengguna (seperti mode terang/gelap).</p>

            <h2>5. Hak Subjek Data &amp; Retensi</h2>
            <p>Permintaan perbaikan, ekspor cadangan data, atau penghapusan data peserta didik, orang tua, maupun pegawai diajukan melalui Administrator Sekolah masing-masing. Administrator Sekolah dapat mengekspor cadangan data kapan saja melalui menu <em>Backup &amp; Restore</em>.</p>

            <h2>6. Perubahan Kebijakan &amp; Kontak</h2>
            <p>Kebijakan ini dapat diperbarui sewaktu-waktu untuk menyesuaikan perkembangan fitur maupun regulasi pendidikan dan pelindungan data yang berlaku.</p>
            @if(!empty($supportContact['email']) || !empty($supportContact['whatsapp_url']))
                <p style="margin-top:8px">Pertanyaan terkait privasi dan pelindungan data dapat disampaikan melalui:
                    @if(!empty($supportContact['email']))
                        <a href="mailto:{{ $supportContact['email'] }}">{{ $supportContact['email'] }}</a>
                    @endif
                    @if(!empty($supportContact['email']) && !empty($supportContact['whatsapp_url']))
                        &bull;
                    @endif
                    @if(!empty($supportContact['whatsapp_url']))
                        <a href="{{ $supportContact['whatsapp_url'] }}" target="_blank" rel="noopener noreferrer">WhatsApp {{ $supportContact['whatsapp_raw'] }}</a>
                    @endif
                </p>
            @endif
        </article>
    </main>
</body>
</html>
