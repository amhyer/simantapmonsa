{{-- Sidebar admin — SATU SUMBER.
     Semua grup menu disimpan di sini, dikelompokkan per tab:
       erapor → dasbor, penilaian, pengaturan rapor, transkrip, cetak
       cbt   → pengelolaan sesi CBT dan Tryout
       tka   → kesiapan, penilaian, dan peringatan TKA
       setup → sekolah, data akademik, integrasi, presensi, akun, dan sistem
     Renderer (loop, active, planned) berasal dari komponen <x-admin-menu />.
     Menu ditentukan lewat @include dari layout admin dengan data ['tab' => ...]. --}}
@php
    // Status sinkron dipisah menggunakan tenant_id yang ditetapkan server.
    $lastSyncAt = \App\Services\Dapodik\SidebarSyncStatus::latest()['created_at'] ?? null;
    $multiSchoolMode = \App\Modules\Tenant\Support\TenantMode::isMultiSchool();
    // Badge pemberitahuan platform disediakan oleh View::composer di AppServiceProvider (cache skalar 60 detik).
    $unreadPlatformCount = (int) ($unreadPlatformCount ?? 0);
    $hasCriticalUnread = (bool) ($hasCriticalUnread ?? false);
    // Aturan: grup yang punya 'children' dirender sebagai header lipat
    // (<details>), TANPA label grup terpisah — persis pola e-Rapor.
    // Item 'planned' => true berarti backend belum ada (Fase 2): tampil
    // nonaktif, BUKAN link mati. Jangan beri 'route' pada item planned.

    $isActive = function ($route) {
        try {
            return sidebarRouteActive($route);
        } catch (\Exception $e) {
            return false;
        }
    };
    $isPlanned = function ($item) {
        return ($item['planned'] ?? false) === true || !isset($item['route']);
    };

    $menuAdmin = [
        'erapor' => [
            ['label' => 'UTAMA', 'items' => [
                ['route' => 'admin.erapor.dashboard', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dasbor e-Rapor'],
            ]],
            ['label' => 'Status Penilaian', 'icon' => 'lucide-graduation-cap', 'children' => [
                ['route' => 'admin.penilaian.status', 'icon' => 'lucide-check-circle', 'label' => 'Status per Guru'],
                ['route' => 'admin.penilaian.status-nilai', 'icon' => 'lucide-send', 'label' => 'Status Kirim Nilai'],
                ['route' => 'admin.penilaian.statistik', 'icon' => 'lucide-bar-chart-2', 'label' => 'Statistik Nilai Rapor'],
                ['route' => 'admin.penilaian.sikap', 'icon' => 'lucide-heart-handshake', 'label' => 'Statistik P3'],
            ]],
            ['label' => 'Perkembangan Nilai', 'icon' => 'lucide-trending-up', 'children' => [
                ['route' => 'admin.perkembangan.index', 'icon' => 'lucide-trending-up', 'label' => 'Perkembangan Nilai'],
                ['route' => 'admin.perkembangan.grafik', 'icon' => 'lucide-area-chart', 'label' => 'Grafik Nilai Rapor'],
            ]],
            ['label' => 'Pengaturan Cetak & Rapor', 'icon' => 'lucide-file-cog', 'children' => [
                ['route' => 'admin.referensi.mapping-rapor', 'icon' => 'lucide-shuffle', 'label' => 'Mapping Rapor'],
                ['route' => 'admin.referensi.tanggal-rapor', 'icon' => 'lucide-calendar', 'label' => 'Tanggal Rapor'],
                ['route' => 'admin.referensi.logo-ttd', 'icon' => 'lucide-image', 'label' => 'Logo dan TTD'],
                ['route' => 'admin.rapor.catatan-sikap', 'icon' => 'lucide-message-square', 'label' => 'Catatan Wali & Sikap'],
                ['route' => 'admin.rapor.riwayat-deskripsi', 'icon' => 'lucide-history', 'label' => 'Riwayat Deskripsi Siswa'],
                ['route' => 'admin.referensi.alignment', 'icon' => 'lucide-link', 'label' => 'Cek Alignment'],
                ['route' => 'admin.bobot.index', 'icon' => 'lucide-scale', 'label' => 'Bobot & Ketuntasan'],
                ['route' => 'admin.rapor.naik-kelas', 'icon' => 'lucide-arrow-up-circle', 'label' => 'Pengaturan Naik Kelas'],
                ['route' => 'admin.rapor.p5.index', 'icon' => 'lucide-sparkles', 'label' => 'Penilaian P5BK'],
                ['route' => 'admin.rapor.p5.target', 'icon' => 'lucide-target', 'label' => 'Target Capaian P5'],
                ['route' => 'admin.rapor.p5.projek', 'icon' => 'lucide-folder-kanban', 'label' => 'Data Projek P5'],
                ['route' => 'admin.rapor.p5.kelompok', 'icon' => 'lucide-users', 'label' => 'Kelompok Projek P5'],
                ['route' => 'admin.rapor.kelulusan', 'icon' => 'lucide-graduation-cap', 'label' => 'Kelulusan & SKL'],
                ['route' => 'admin.cetak.pengaturan-rapor', 'icon' => 'lucide-sliders', 'label' => 'Pengaturan Cetak Rapor'],
                ['route' => 'admin.cetak.modifikasi-tampilan', 'icon' => 'lucide-palette', 'label' => 'Modifikasi Tampilan Rapor'],
            ]],
            ['label' => 'Kokurikuler', 'icon' => 'lucide-notebook-pen', 'children' => [
                ['route' => 'admin.kokurikuler.tema', 'icon' => 'lucide-target', 'label' => 'Daftar Tema'],
                ['route' => 'admin.kokurikuler.kegiatan', 'icon' => 'lucide-list-checks', 'label' => 'Kegiatan Kokurikuler'],
                ['route' => 'admin.kokurikuler.nilai', 'icon' => 'lucide-star', 'label' => 'Nilai Kokurikuler'],
                ['route' => 'admin.kokurikuler.kelompok', 'icon' => 'lucide-users', 'label' => 'Kelompok Kokurikuler'],
            ]],
            ['label' => 'Transkrip Ijazah', 'icon' => 'lucide-file-text', 'children' => [
                ['route' => 'admin.transkrip.setting', 'icon' => 'lucide-settings', 'label' => 'Setting Transkrip'],
                ['route' => 'admin.transkrip.nomor', 'icon' => 'lucide-file-input', 'label' => 'Nomor Ijazah'],
                ['route' => 'admin.transkrip.mapping-mapel', 'icon' => 'lucide-shuffle', 'label' => 'Mapping Mapel Ijazah'],
                ['route' => 'admin.transkrip.input', 'icon' => 'lucide-pen-square', 'label' => 'Input Nilai Transkrip'],
                ['route' => 'admin.transkrip.import', 'icon' => 'lucide-upload', 'label' => 'Import Nilai Transkrip'],
                ['route' => 'admin.transkrip.cetak', 'icon' => 'lucide-printer', 'label' => 'Cetak Transkrip Nilai'],
            ]],
            ['label' => 'Cetak Nilai', 'icon' => 'lucide-printer', 'children' => [
                ['route' => 'admin.cetak.kelengkapan', 'icon' => 'lucide-check-square', 'label' => 'Kelengkapan Nilai'],
                ['route' => 'admin.cetak.leger', 'icon' => 'lucide-table', 'label' => 'Leger Rapor'],
                ['route' => 'admin.cetak.pelengkap', 'icon' => 'lucide-scroll-text', 'label' => 'Pelengkap Rapor'],
                ['route' => 'admin.cetak.nilai', 'icon' => 'lucide-file-signature', 'label' => 'Nilai Rapor'],
                ['route' => 'admin.cetak.buku-induk', 'icon' => 'lucide-book-open', 'label' => 'Buku Induk Massal'],
            ]],
        ],
        'cbt' => [
            ['label' => 'UTAMA', 'items' => [
                ['route' => 'admin.dashboard', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dasbor Sekolah'],
                ['route' => 'admin.tryout.statistics', 'icon' => 'lucide-bar-chart-3', 'label' => 'Statistik Ujian'],
            ]],
            ['label' => 'Manajemen Ujian CBT', 'icon' => 'lucide-monitor', 'children' => array_values(array_filter([
                modulAsesmenAktif() ? ['route' => 'admin.cbt.sessions.index', 'icon' => 'lucide-clipboard-list', 'label' => 'Sesi Ujian CBT'] : null,
                ['route' => 'admin.cbt.banks.index', 'icon' => 'lucide-database', 'label' => 'Bank Soal CBT'],
            ]))],
            ['label' => 'Tryout Sekolah', 'icon' => 'lucide-package', 'children' => [
                ['route' => 'admin.tryout.packages.index', 'icon' => 'lucide-package', 'label' => 'Paket Tryout'],
                ['route' => 'admin.tryout.sessions.index', 'icon' => 'lucide-calendar-clock', 'label' => 'Sesi Tryout'],
                ['route' => 'admin.tryout.results.index', 'icon' => 'lucide-chart-line', 'label' => 'Hasil Tryout'],
            ]],
        ],
        'tka' => [
            ['label' => 'UTAMA', 'items' => [
                ['route' => 'admin.dashboard', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dasbor Sekolah'],
            ]],
            [
                'label' => 'Kesiapan & Pemetaan TKA', 'icon' => 'lucide-compass', 'children' => [
                    ['route' => 'admin.tka-kesiapan.index', 'kesiapan_tka' => true, 'icon' => 'lucide-compass', 'label' => 'Pemantauan Kesiapan TKA'],
                    ['route' => 'admin.tka.dashboard', 'icon' => 'lucide-gauge', 'label' => 'Dashboard Kesiapan TKA'],
                    ['route' => 'admin.tka-kesiapan.pengaturan', 'kesiapan_tka' => true, 'icon' => 'lucide-sliders-horizontal', 'label' => 'Pengaturan & Pemetaan TKA'],
                    ['route' => 'admin.tka.dimensions.index', 'icon' => 'lucide-layers', 'label' => 'Dimensi & Kisi-kisi TKA'],
                ],
            ],
            [
                'label' => 'PENILAIAN & ANALISIS KOGNITIF', 'icon' => 'lucide-brain', 'children' => [
                    ['route' => 'admin.tka.assessments.index', 'icon' => 'lucide-clipboard-check', 'label' => 'Data Penilaian Peserta'],
                    ['route' => 'admin.tka.kognitif.index', 'icon' => 'lucide-brain', 'label' => 'Analisis Kognitif Siswa'],
                    ['route' => 'admin.tka.daya-serap.index', 'icon' => 'lucide-chart-column', 'label' => 'Daya Serap & Benchmark TKA'],
                ],
            ],
            [
                'label' => 'LAPORAN & PERINGATAN', 'icon' => 'lucide-bar-chart-2', 'children' => [
                    ['route' => 'admin.tka.laporan-kelas.index', 'icon' => 'lucide-bar-chart-2', 'label' => 'Laporan Kelas & Heatmap'],
                    ['route' => 'admin.tka.warnings.index', 'icon' => 'lucide-alert-triangle', 'label' => 'Early Warning Kesiapan'],
                ],
            ],
        ],
        'setup' => [
            ['label' => 'UTAMA', 'items' => [
                ['route' => 'admin.dashboard', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dasbor'],
                [
                    'route' => 'admin.pemberitahuan.index',
                    'icon' => 'lucide-bell',
                    'label' => 'Pemberitahuan Pusat',
                    'badge' => $unreadPlatformCount > 0 ? (string) $unreadPlatformCount : null,
                    'badge_type' => $hasCriticalUnread ? 'bad' : 'warn',
                ],
                ['route' => 'admin.tagihan.index', 'icon' => 'lucide-receipt', 'label' => 'Tagihan & Langganan'],
                ['route' => 'admin.profile', 'icon' => 'lucide-id-card', 'label' => 'Profil Akun'],
            ]],
            ['label' => 'Integrasi & Impor Data', 'icon' => 'lucide-database-zap', 'children' => [
                ['route' => 'admin.dapodik.index', 'icon' => 'lucide-refresh-cw', 'label' => 'Dapodik & Impor Data', 'badge' => $lastSyncAt ? \Carbon\Carbon::parse($lastSyncAt)->diffForHumans() : 'Belum sync', 'badge_type' => $lastSyncAt ? 'ok' : 'warn'],
                ['route' => 'admin.dapodik.push.index', 'icon' => 'lucide-upload', 'label' => 'Kirim Nilai Ke Dapodik'],
            ]],
            ['label' => 'Data Sekolah & Periode', 'icon' => 'lucide-building-2', 'children' => [
                ['route' => 'admin.sekolah.index', 'icon' => 'lucide-building-2', 'label' => 'Profil Sekolah'],
                ['route' => 'admin.semester.index', 'icon' => 'lucide-calendar', 'label' => 'Data Semester & Tahun Ajaran'],
                ['route' => 'admin.validasi-data.index', 'icon' => 'lucide-clipboard-check', 'label' => 'Validasi Kelengkapan Data'],
            ]],
            ['label' => 'Pendidik & Peserta Didik', 'icon' => 'lucide-users', 'children' => [
                ['route' => 'admin.referensi.guru', 'icon' => 'lucide-presentation', 'label' => 'Data Guru & PTK'],
                ['route' => 'admin.users.siswa', 'icon' => 'lucide-graduation-cap', 'label' => 'Data Siswa'],
                ['route' => 'admin.referensi.foto-siswa', 'icon' => 'lucide-camera', 'label' => 'Foto Siswa'],
            ]],
            ['label' => 'Kelas & Pembelajaran', 'icon' => 'lucide-school', 'children' => [
                ['route' => 'admin.peta-kelas.daftar', 'icon' => 'lucide-school', 'label' => 'Rombel & Peta Kelas'],
                ['route' => 'admin.mapel.index', 'icon' => 'lucide-book', 'label' => 'Mata Pelajaran'],
                ['route' => 'admin.pm.alokasi.index', 'icon' => 'lucide-clock', 'label' => 'Alokasi Waktu Kurikulum'],
                ['route' => 'admin.pm.kalender.index', 'icon' => 'lucide-calendar-range', 'label' => 'Kalender & Hari Libur'],
                ['route' => 'admin.referensi.pembelajaran', 'icon' => 'lucide-calendar-days', 'label' => 'Data Pembelajaran'],
                ['route' => 'admin.pm.cp-lengkap', 'icon' => 'lucide-file-badge', 'label' => 'Data CP Lengkap'],
                ['route' => 'admin.pm.tp-lengkap', 'icon' => 'lucide-list-checks', 'label' => 'Data TP Lengkap'],
                ['route' => 'admin.referensi.ekstrakurikuler', 'icon' => 'lucide-activity', 'label' => 'Data Ekstrakurikuler'],
                ['route' => 'admin.referensi.kelompok-mapel', 'icon' => 'lucide-layers', 'label' => 'Data Kelompok Mapel'],
                ['route' => 'admin.rapor.teknik-penilaian', 'icon' => 'lucide-check-circle', 'label' => 'Teknik Penilaian'],
                ['route' => 'admin.rapor.siswa-belajar', 'icon' => 'lucide-user-check', 'label' => 'Siswa Belajar'],
            ]],
            ['label' => 'Akun & Kode Akses', 'icon' => 'lucide-key', 'children' => [
                ['route' => 'admin.users.index', 'icon' => 'lucide-users', 'label' => 'Data Pengguna (Manajemen Akun)'],
                ['route' => 'admin.kode-akses.index', 'icon' => 'lucide-key', 'label' => 'Cetak Kode Akses Login'],
            ]],
            ['label' => 'Presensi', 'icon' => 'lucide-calendar-check', 'children' => [
                ['route' => 'admin.presensi.dashboard.mesin', 'icon' => 'lucide-layout-dashboard', 'label' => 'Dashboard Presensi Mesin'],
                ['route' => 'admin.presensi.mesin.sinkron', 'icon' => 'lucide-history', 'label' => 'Riwayat Sinkron Mesin'],
                ['route' => 'admin.presensi.index', 'icon' => 'lucide-map-pin-check', 'label' => 'Presensi Pegawai & Lokasi'],
                ['route' => 'admin.presensi.laporan', 'icon' => 'lucide-file-text', 'label' => 'Laporan Presensi'],
                ['route' => 'admin.presensi.mesin.index', 'icon' => 'lucide-upload', 'label' => 'Import Presensi Mesin'],
                ['route' => 'admin.presensi.kartu.index', 'icon' => 'lucide-scan-line', 'label' => 'Kartu QR Siswa & Pegawai'],
            ]],
            ['label' => 'Sistem & Keamanan', 'icon' => 'lucide-server-cog', 'children' => [
                ['route' => 'admin.modul.index', 'icon' => 'lucide-box', 'label' => 'Modul & Tampilan'],
                ['route' => 'admin.sheet.index', 'icon' => 'lucide-table', 'label' => 'Penyimpanan Data'],
                ['route' => 'admin.backup.index', 'icon' => 'lucide-database', 'label' => 'Backup & Restore'],
                ['route' => 'admin.api-keys.index', 'icon' => 'lucide-key-round', 'label' => 'Kunci API Bridge'],
                ['route' => 'admin.log.index', 'icon' => 'lucide-clipboard-list', 'label' => 'Log Aktivitas'],
            ]],
        ],
    ];

    // Sembunyikan fitur data global yang belum aman untuk tenant, modul yang
    // dimatikan lewat feature flag, serta menu yang tabel pendukungnya tidak ada.
    // Data yang masih kosong TIDAK dijadikan alasan menyembunyikan menu.
    $dataAvail = \App\Services\Navigation\SchoolDataAvailabilityService::status();
    if (!tenantFeatureEnabled('erapor')) {
        $menuAdmin['erapor'] = [];
    }
    if (!tenantFeatureEnabled('cbt')) {
        $menuAdmin['cbt'] = [];
        $menuAdmin['tka'] = [];
    }
    if (!tenantFeatureEnabled('presensi')) {
        $menuAdmin['setup'] = array_values(array_filter(
            $menuAdmin['setup'],
            fn (array $g) => ($g['label'] ?? '') !== 'Presensi'
        ));
    }
    foreach ($menuAdmin as &$groups) {
        $filteredGroups = [];
        foreach ($groups as $group) {
            if (isset($group['children'])) {
                $group['children'] = array_values(array_filter($group['children'], function ($item) use ($multiSchoolMode, $dataAvail, $isActive) {
                    $route = $item['route'] ?? '';
                    if (!kesiapanTkaAktif() && !empty($item['kesiapan_tka'])) {
                        return false;
                    }
                    if ($route !== '' && !$isActive($route) && !\App\Services\Navigation\SchoolDataAvailabilityService::canShowAdminRoute($route, $dataAvail)) {
                        return false;
                    }

                    return true;
                }));

                if ($group['children'] !== []) {
                    $filteredGroups[] = $group;
                }
            } elseif (isset($group['items'])) {
                $group['items'] = array_values(array_filter($group['items'], function ($item) use ($multiSchoolMode, $dataAvail, $isActive) {
                    $route = $item['route'] ?? '';
                    if (!kesiapanTkaAktif() && !empty($item['kesiapan_tka'])) {
                        return false;
                    }
                    if ($route !== '' && !$isActive($route) && !\App\Services\Navigation\SchoolDataAvailabilityService::canShowAdminRoute($route, $dataAvail)) {
                        return false;
                    }

                    return true;
                }));

                if ($group['items'] !== []) {
                    $filteredGroups[] = $group;
                }
            }
        }
        $groups = $filteredGroups;
    }
    unset($groups);

    // Sebagian view (mis. Dashboard TKA) meng-include partial ini tanpa variabel $tab;
    // jatuhkan ke tab aktif dari rute agar menunya tetap sesuai, bukan tertukar ke setup.
    $tabSekarang = $tab ?? activeAdminTab();
    $grupMenu = $menuAdmin[$tabSekarang] ?? $menuAdmin['setup'];
@endphp

<x-admin-menu :groups="$grupMenu" />

@if($tabSekarang === 'setup' && !($dataAvail['has_any_data'] ?? false))
    <div style="margin:14px 12px 6px;padding:10px 12px;border-radius:8px;background:rgba(255,255,255,0.07);border:1px dashed rgba(255,255,255,0.2);font-size:11.5px;color:rgba(255,255,255,0.75);line-height:1.45">
        <i class="fas fa-sparkles" style="color:var(--gold);margin-right:4px"></i>
        Menu akademik akan tampil otomatis begitu sinkronisasi selesai.
    </div>
@endif
