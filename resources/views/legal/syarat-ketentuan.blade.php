@php
    $brandName = platformBrandName();
    $supportContact = \App\Services\Platform\PlatformSettingService::supportContact();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Syarat &amp; Ketentuan — {{ $brandName }}</title>
    <meta name="description" content="Syarat dan Ketentuan penggunaan platform pembelajaran dan manajemen sekolah {{ $brandName }}.">
    <link rel="canonical" href="{{ route('legal.syarat') }}">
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
                <a href="{{ route('legal.privasi') }}">Kebijakan Privasi</a>
                <a href="{{ route('login') }}">Masuk</a>
            </div>
        </nav>

        <article class="legal-card">
            <h1>Syarat &amp; Ketentuan Penggunaan</h1>
            <p class="legal-meta">Platform {{ $brandName }} &bull; Berlaku bagi seluruh satuan pendidikan dan pengguna terdaftar</p>

            <h2>1. Ruang Lingkup Layanan</h2>
            <p>{{ $brandName }} menyediakan sistem manajemen pembelajaran sekolah terpadu meliputi e-Rapor, Pembelajaran Mendalam, asesmen TKA/Tryout/CBT, Kelas Digital, Presensi, dan integrasi referensi Dapodik sesuai konfigurasi paket masing-masing satuan pendidikan.</p>

            <h2>2. Pendaftaran &amp; Akun</h2>
            <ul>
                <li>Pendaftaran mandiri hanya diperuntukkan bagi perwakilan resmi satuan pendidikan (Operator Sekolah / Kepala Sekolah) dengan NPSN yang sah.</li>
                <li>Akun Guru, Tenaga Kependidikan, Siswa, Orang Tua, dan Pengawas dikelola dan diberikan oleh Administrator Sekolah atau Pengelola Platform.</li>
                <li>Setiap pengguna wajib menjaga kerahasiaan kata sandi, mengganti sandi awal pada login pertama, dan bertanggung jawab atas aktivitas pada akunnya.</li>
            </ul>

            <h2>3. Kewajiban Penggunaan yang Sah</h2>
            <ul>
                <li>Menggunakan platform hanya untuk tujuan pendidikan, administrasi sekolah, dan pemantauan akademik yang sah.</li>
                <li>Dilarang mencoba mengakses data sekolah lain, melewati pembatasan hak akses, melakukan pemindaian kerentanan tanpa izin, atau mengunggah berkas berbahaya.</li>
                <li>Administrator Sekolah bertanggung jawab memastikan kebenaran data peserta didik, persetujuan orang tua/wali bila diperlukan, serta pencadangan berkala.</li>
            </ul>

            <h2>4. Kuota, Masa Uji Coba &amp; Langganan</h2>
            <p>Pada mode multi-sekolah (SaaS), setiap sekolah memperoleh masa uji coba, kuota peserta didik, kuota penyimpanan berkas, serta modul aktif sesuai paket layanan yang berlaku. Akses dapat dibatasi sementara apabila masa berlaku langganan melewati masa tenggang hingga perpanjangan diverifikasi.</p>

            <h2>5. Ketersediaan &amp; Batasan Tanggung Jawab</h2>
            <p>Pengelola berupaya menjaga ketersediaan dan keamanan layanan secara optimal, namun tidak bertanggung jawab atas gangguan yang berasal dari koneksi internet lokal sekolah, perangkat pengguna, kesalahan input data oleh operator/guru, maupun gangguan layanan pihak ketiga (seperti Dapodik lokal atau layanan Google).</p>

            <h2>6. Privasi Data &amp; Dukungan</h2>
            <p>Pengelolaan data pribadi tunduk pada <a href="{{ route('legal.privasi') }}">Kebijakan Privasi {{ $brandName }}</a> yang menjadi bagian tidak terpisahkan dari Syarat &amp; Ketentuan ini.</p>
            @if(!empty($supportContact['email']) || !empty($supportContact['whatsapp_url']))
                <p style="margin-top:8px">Layanan bantuan pengelola platform:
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
