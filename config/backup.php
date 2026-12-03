<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disk utama cadangan
    |--------------------------------------------------------------------------
    |
    | Nama disk (config/filesystems.php) tempat berkas cadangan JSON ditulis.
    | Default 'local' = storage/app/private. Ganti ke 's3' (atau disk lain)
    | bila cadangan ingin langsung mendarat di penyimpanan awan.
    |
    */

    'disk' => env('BACKUP_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Disk salinan (offsite)
    |--------------------------------------------------------------------------
    |
    | Bila diisi dengan nama disk yang BERBEDA dari 'disk', setiap cadangan
    | juga disalin ke sana. Kegagalan penyalinan TIDAK membatalkan cadangan
    | utama — hanya dicatat ke log dan dilaporkan di keluaran perintah.
    |
    | Kosongkan bila salinan offsite ditangani di luar aplikasi
    | (rclone / rsync / snapshot volume).
    |
    */

    'salinan_disk' => env('BACKUP_COPY_DISK'),

    /*
    |--------------------------------------------------------------------------
    | Direktori cadangan
    |--------------------------------------------------------------------------
    |
    | Folder di dalam disk. Dipakai bersama oleh `simantap:backup`,
    | ExportBackupJob (tombol Export di Admin › Cadangan), dan daftar
    | cadangan pada BackupController::index().
    |
    */

    'direktori' => env('BACKUP_DIRECTORY', 'backups'),

    /*
    |--------------------------------------------------------------------------
    | Retensi
    |--------------------------------------------------------------------------
    |
    | Umur maksimum (hari) berkas `backup-simantap-*.json` sebelum dihapus
    | otomatis oleh `simantap:backup` (terjadwal tiap hari 02:00).
    | Tanpa rotasi, cadangan harian menumpuk tanpa batas dan menghabiskan disk.
    |
    | Set 0 untuk menonaktifkan rotasi.
    |
    */

    'retensi_hari' => (int) env('BACKUP_RETENTION_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Kunci tanda tangan HMAC berkas backup JSON
    |--------------------------------------------------------------------------
    |
    | Terpisah dari APP_KEY agar rotasi APP_KEY tidak membatalkan berkas backup
    | lama. Wajib diisi pada mode multi-tenant untuk ekspor maupun restore.
    | BACKUP_SIGNING_PREVIOUS_KEYS (dipisah koma) dipakai untuk verifikasi
    | berkas lama selama masa rotasi kunci; ekspor selalu memakai kunci utama.
    |
    */

    'signing_key' => env('BACKUP_SIGNING_KEY'),

    'signing_previous_keys' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('BACKUP_SIGNING_PREVIOUS_KEYS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | Batas keamanan ekstraksi arsip e-Rapor (.xsp)
    |--------------------------------------------------------------------------
    |
    | Melindungi memori dan waktu proses dari arsip ZIP yang berlebihan atau
    | zip bomb saat memproses berkas .xsp di EraporXspArchive.
    | Memori puncak impor kira-kira 6 hingga 13 kali ukuran JSON, tergantung
    | ukuran entri terbesar; sesuaikan memory_limit jika batas dinaikkan.
    |
    */

    'xsp_max_entries' => max(1, (int) env('BACKUP_XSP_MAX_ENTRIES', 100)),
    'xsp_max_entry_bytes' => max(1024, (int) env('BACKUP_XSP_MAX_ENTRY_BYTES', 20 * 1024 * 1024)),
    'xsp_max_total_bytes' => max(1024, (int) env('BACKUP_XSP_MAX_TOTAL_BYTES', 40 * 1024 * 1024)),
    'xsp_max_json_bytes' => max(512, (int) env('BACKUP_XSP_MAX_JSON_BYTES', 20 * 1024 * 1024)),

];
