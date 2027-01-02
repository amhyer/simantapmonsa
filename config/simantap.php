<?php

return [
    // CBT pilihan ganda: aktifkan SETELAH migrate, pengujian PostgreSQL,
    // scheduler (schedule:run setiap menit), dan uji penerimaan sekolah.
    // Petunjuk: docs/CBT.md. Flag off tidak menghapus tabel/data.
    'cbt_enabled' => env('SIMANTAP_CBT_ENABLED', false),

    // Fase 3 (strangler): alur ujian Tryout ditulis ke engine terpadu `exam_*`,
    // sementara tabel `tryout_*` tetap dicerminkan agar laporan/ekspor/admin
    // yang belum dipindahkan tetap benar. Set false untuk kembali ke alur lama.
    'exam_engine_tryout' => env('SIMANTAP_EXAM_ENGINE_TRYOUT', true),

    // Sama untuk CBT: attempt/jawaban ditulis ke `exam_*` lalu dicerminkan ke
    // `cbt_*`. Set false untuk kembali ke penulisan langsung engine lama.
    'exam_engine_cbt' => env('SIMANTAP_EXAM_ENGINE_CBT', true),

    // Fase 3 langkah 6b: pembaca dasbor/laporan memakai `exam_*` alih-alih
    // `cbt_*`/`tryout_*`. Default false sampai data produksi direkonsiliasi
    // (jalankan `exam:backfill` lalu bandingkan), karena instalasi lama bisa
    // punya data yang belum punya padanan engine.
    'exam_engine_readers' => env('SIMANTAP_EXAM_ENGINE_READERS', false),
    // Agregat kunjungan route HTML internal; tidak menyimpan identitas pengguna.
    'menu_usage_telemetry' => env('SIMANTAP_MENU_USAGE_TELEMETRY', true),

    // Strategi autosave Redis-first murni (tanpa write DB per klik jawaban).
    // Default false = dual-write (buffer Redis/Cache + baris CbtResult tanpa
    // mengunci CbtTestSession). Set true di produksi ber-Redis untuk beban tinggi
    // 300+ siswa serentak; jawaban di-flush penuh saat submit/complete/expired.
    'cbt_buffer_async' => env('SIMANTAP_CBT_BUFFER_ASYNC', false),

    // Mode SaaS Multi-Tenant (satu database banyak sekolah dengan isolasi ketat
    // kolom `tenant_id`). Default false untuk instalasi sekolah tunggal.
    'multi_tenant_enabled' => env('SIMANTAP_MULTI_TENANT', false),

    // Izinkan identifikasi tenant lewat header X-Tenant-Subdomain / X-Tenant-Domain.
    // Default null: nonaktif di produksi/lokal (mencegah spoofing header dari klien
    // publik) dan hanya aktif saat pengujian otomatis kecuali diaktifkan eksplisit
    // untuk reverse proxy tepercaya (`SIMANTAP_ALLOW_TENANT_HEADERS=true`).
    'allow_tenant_headers' => env('SIMANTAP_ALLOW_TENANT_HEADERS'),

    // Direktori berkas settings.json per-tenant (helper setting()).
    // Default storage/app; suite test mengarahkannya ke direktori sementara
    // per-proses agar aman dijalankan paralel (paratest).
    'settings_storage_path' => env('SIMANTAP_SETTINGS_STORAGE_PATH'),

    // Pendaftaran mandiri Akun Sekolah Baru (/daftar-sekolah).
    // Pendaftaran mandiri guru, siswa, dan orang tua tidak disediakan;
    // publik hanya dapat mendaftarkan Akun Sekolah (Operator/Administrator).
    'school_registration_enabled' => (bool) env('SIMANTAP_SCHOOL_REGISTRATION', true),

    // Moderasi pendaftaran sekolah baru oleh Super Admin (status pending hingga disetujui).
    // Default aman: sekolah baru tidak aktif sampai email terverifikasi dan disetujui.
    'school_registration_require_approval' => (bool) env('SIMANTAP_SCHOOL_REGISTRATION_REQUIRE_APPROVAL', true),

    // Masa uji coba (trial) bawaan dalam hari saat sekolah mendaftar mandiri (0 = tanpa batas waktu).
    'school_registration_trial_days' => max(0, (int) env('SIMANTAP_SCHOOL_TRIAL_DAYS', 30)),
    'school_registration_default_paket' => (string) env('SIMANTAP_SCHOOL_DEFAULT_PAKET', 'standar'),
    'school_registration_default_kuota_siswa' => max(10, (int) env('SIMANTAP_SCHOOL_DEFAULT_KUOTA_SISWA', 500)),
    'school_registration_default_kuota_storage_mb' => max(100, (int) env('SIMANTAP_SCHOOL_DEFAULT_KUOTA_STORAGE_MB', 2048)),

    // Versi Syarat & Ketentuan + Kebijakan Privasi yang berlaku. Dicatat pada
    // meta tenant (`legal_consent`) setiap sekolah mendaftar mandiri.
    'legal_terms_version' => env('SIMANTAP_LEGAL_TERMS_VERSION', '1.0'),

    // Domain email sintetis platform untuk akun yang dibuat TANPA email nyata
    // (mis. `username@<domain-ini>`). Sengaja kosong (null) secara bawaan:
    // sistem tidak lagi membuat email fiktif `@simantap.sch.id` untuk akun
    // baru — administrator sekolah wajib memakai email asli, dan akun massal
    // tanpa email dibiarkan `email = null`. Isi dengan domain platform baru
    // (mis. `sekolara.id`) hanya bila mailbox sintetis memang dikehendaki.
    'platform_email_domain' => env('SIMANTAP_PLATFORM_EMAIL_DOMAIN'),

    // Masa tenggang (hari) setelah tgl_kedaluwarsa sebelum akses sekolah diblokir 402.
    // Default 0 (blokir tepat setelah kedaluwarsa); di produksi multi-sekolah disarankan 7 hari
    // dan dapat diubah langsung lewat Super Admin -> Pengaturan Global Platform.
    'subscription_grace_days' => max(0, min(60, (int) env('SIMANTAP_SUBSCRIPTION_GRACE_DAYS', 0))),

    // Wajib ganti kata sandi pada login pertama untuk akun siswa baru
    // (hasil sinkronisasi Dapodik / generate massal). Guru/PTK selalu wajib.
    'force_change_siswa' => env('SIMANTAP_FORCE_CHANGE_SISWA', true),

    // Batas maksimal akun yang diproses per permintaan pada reset/generate massal
    // (menghindari timeout Nginx/PHP-FPM akibat bcrypt 12 rounds).
    'reset_massal_max' => (int) env('SIMANTAP_RESET_MASSAL_MAX', 100),

    // Jumlah baris per halaman pada halaman referensi Foto Siswa.
    'foto_siswa_per_page' => max(1, (int) env('SIMANTAP_FOTO_SISWA_PER_PAGE', 50)),

    // Fallback baca foto siswa lama dari disk `public` (hanya lewat route terautentikasi)
    // selama jendela migrasi ke disk `local` (private). Default false (private-by-default):
    // file di disk `public` bisa diakses langsung tanpa auth via /storage/.
    // Set true hanya sementara selama migrasi, lalu kembalikan ke false.
    'foto_fallback_public' => (bool) env('SIMANTAP_FOTO_FALLBACK_PUBLIC', false),

    // Batas keamanan arsip ZIP pada unggah massal foto siswa.
    'foto_zip_max_entries' => max(1, (int) env('SIMANTAP_FOTO_ZIP_MAX_ENTRIES', 200)),
    'foto_zip_max_uncompressed_bytes' => max(1048576, (int) env('SIMANTAP_FOTO_ZIP_MAX_UNCOMPRESSED_BYTES', 100 * 1024 * 1024)),

    // Autentikasi Dua Faktor (MFA / TOTP RFC 6238).
    // Tahap 1: wajib untuk super_admin, opsional untuk admin sekolah.
    // Dapat diperluas bertahap ke peran lain cukup lewat variabel env berikut.
    'mfa_enabled' => (bool) env('SIMANTAP_MFA_ENABLED', true),
    'mfa_enforced_roles' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SIMANTAP_MFA_ENFORCED_ROLES', 'super_admin'))
    ))),
    'mfa_allowed_roles' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SIMANTAP_MFA_ALLOWED_ROLES', 'super_admin,admin'))
    ))),

    // Pengaturan visibilitas bagian opsional di halaman landing publik.
    'landing' => [
        'show_demo_video' => (bool) env('SIMANTAP_LANDING_DEMO_VIDEO', false),
        'show_newsletter' => (bool) env('SIMANTAP_LANDING_NEWSLETTER', false),
    ],

    // Kunci rahasia HMAC-SHA256 untuk rantai hash jejak audit nilai e-Rapor.
    // Jika dikosongkan, otomatis memakai kunci aplikasi (`app.key`).
    'audit_hmac_key' => env('SIMANTAP_AUDIT_HMAC_KEY'),

    // Izinkan verifikasi entri audit lama (plain SHA-256 sebelum peningkatan HMAC).
    // Default false agar pemalsuan plain SHA-256 oleh akses tulis DB langsung ditolak.
    'audit_accept_legacy_sha256' => (bool) env('SIMANTAP_AUDIT_ACCEPT_LEGACY_SHA256', false),
];
