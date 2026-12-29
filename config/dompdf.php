<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Konfigurasi DomPDF (Hardened)
    |--------------------------------------------------------------------------
    |
    | Dikunci eksplisit di repositori agar pembaruan vendor tidak pernah
    | mengaktifkan eksekusi PHP, PDF JavaScript, atau akses sumber daya remote.
    |
    */
    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        'font_dir' => storage_path('fonts'),
        'font_cache' => storage_path('fonts'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => realpath(base_path()),

        // Hanya izinkan skema lokal/inline; blokir http:// & https:// di level parser PDF.
        'allowed_protocols' => [
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
        ],

        'artifactPathValidation' => null,
        'log_output_file' => null,
        'enable_font_subsetting' => false,
        'pdf_backend' => 'CPDF',
        'default_media_type' => 'screen',
        'default_paper_size' => 'a4',
        'default_paper_orientation' => 'portrait',
        'default_font' => 'serif',
        'dpi' => 96,

        // Hardening keamanan: nonaktifkan PHP, PDF JavaScript, dan pengambilan URL remote.
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false,
        'allowed_remote_hosts' => null,

        'font_height_ratio' => 1.1,
        'enable_html5_parser' => true,
    ],
];
