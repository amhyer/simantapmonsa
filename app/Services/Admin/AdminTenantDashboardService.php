<?php

namespace App\Services\Admin;

use App\Models\Aktivitas;
use App\Models\DapodikSyncLog;
use App\Models\JadwalPelajaran;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\TanggalRapor;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\Backup\BackupDirectory;
use App\Services\SemesterAktifService;
use App\Services\Tenant\TenantQuotaService;
use App\Support\SchemaTableCache;
use App\Support\ThrottledFailureLogger;
use Illuminate\Support\Facades\Cache;

/**
 * Menyusun data Command Center Dasbor Admin Sekolah (Multi-Tenant).
 *
 * Aturan wajib AGENTS.md:
 * - HANYA menyimpan skalar/array murni di dalam Cache (TIDAK PERNAH model Eloquent).
 * - Seluruh kueri terisolasi ketat pada `tenant_id` aktif dan kompatibel SQLite/PostgreSQL.
 */
class AdminTenantDashboardService
{
    public function __construct(
        private readonly TenantQuotaService $quotaService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(int $tenantId): array
    {
        $tenant = Tenant::findOrFail($tenantId);

        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId($tenantId);

        // v5: menambahkan 'inputProgress' (kartu Progres Input Data).
        // Versi cache wajib dinaikkan bila bentuk array berubah, dan seluruh
        // situs invalidasi (SchoolDataAvailabilityService, PetaKelasController)
        // menghapus v3+v4+v5 agar tidak ada cache basi.
        $scalars = Cache::remember('admin-dashboard:tenant:v5:'.$tenantId, 60, function () use ($tenantId, $semesterService, $activeSemesterId): array {
            $usersHasSoftDelete = SchemaTableCache::hasColumn('users', 'deleted_at');
            $siswaHasSoftDelete = SchemaTableCache::hasColumn('siswa', 'deleted_at');
            $ptkHasSoftDelete = SchemaTableCache::hasColumn('ptk', 'deleted_at');
            $rombelHasSoftDelete = SchemaTableCache::hasColumn('rombel', 'deleted_at');

            $baseUsers = fn () => User::withTrashed()
                ->when($usersHasSoftDelete, fn ($q) => $q->whereNull('deleted_at'))
                ->where('tenant_id', $tenantId);

            $baseSiswa = fn () => $semesterService->scope(
                Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()
                    ->when($siswaHasSoftDelete, fn ($q) => $q->whereNull('deleted_at'))
                    ->where('tenant_id', $tenantId),
                null,
                $activeSemesterId
            );

            $totalUsers = $baseUsers()->count();
            // ID guru aktif dipakai dua kali: jumlah akun & kartu Progres Input Data.
            $guruAktifIds = $baseUsers()->where('peran', 'guru')->where('aktif', true)->pluck('id')->all();
            $guru = count($guruAktifIds);
            $onlineCount = $baseUsers()->where('terakhir_masuk', '>=', now()->subMinutes(15))->count();

            $siswa = $baseSiswa()->count();
            $siswaAktif = $baseSiswa()->where('aktif', true)->count();
            $siswaTanpaRombel = $baseSiswa()->where('aktif', true)->whereNull('rombel_id')->count();

            $siswaUserCount = $baseUsers()->where('peran', 'siswa')->count();
            $siswaTanpaAkun = max(0, $siswaAktif - $siswaUserCount);

            $ptk = $semesterService->scope(
                Ptk::withoutGlobalScope('schoolOwnership')
                    ->when($ptkHasSoftDelete, fn ($q) => $q->whereNull('deleted_at'))
                    ->where('tenant_id', $tenantId),
                null,
                $activeSemesterId
            )->count();

            $rombelQuery = $semesterService->scope(
                Rombel::withoutGlobalScope(TenantScope::class)
                    ->when($rombelHasSoftDelete, fn ($q) => $q->whereNull('deleted_at'))
                    ->where('tenant_id', $tenantId),
                null,
                $activeSemesterId
            );
            $rombel = (clone $rombelQuery)->count();
            $rombelTanpaWali = (clone $rombelQuery)->whereNull('guru_id')->count();

            $totalJadwal = $semesterService->scope(
                JadwalPelajaran::withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tenantId),
                null,
                $activeSemesterId
            )->count();

            $nilaiEraporCount = $semesterService->scope(
                NilaiErapot::withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tenantId),
                null,
                $activeSemesterId
            )->count();

            $sekolahRow = SekolahSettings::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)
                ->first(['nama_sekolah', 'npsn', 'kepala_sekolah', 'pengaturan']);

            $cfg = is_array($sekolahRow?->pengaturan) ? $sekolahRow->pengaturan : [];
            $hasIdentitasLengkap = ! empty($sekolahRow?->nama_sekolah)
                && ! empty($sekolahRow?->npsn)
                && ! empty($sekolahRow?->kepala_sekolah);
            $hasLogoAtauTtd = ! empty($cfg['logo_sekolah']) || ! empty($cfg['logo_pemda']) || ! empty($cfg['ttd_kepsek']);
            $hasOwnGeminiKey = ! empty($cfg['gemini_api_key_encrypted']) || ! empty($cfg['gemini_api_key']);
            $requestedAiQuota = isset($cfg['gemini_daily_quota']) ? (int) $cfg['gemini_daily_quota'] : 60;

            $hasTanggalRapor = TanggalRapor::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)
                ->exists();

            // Info backup terisolasi di folder milik sekolah aktif (`backups/tenant-{id}`).
            $backupDisk = BackupDirectory::disk();
            $backupDir = BackupDirectory::forTenant($tenantId);
            $backupFiles = [];
            try {
                // Abaikan berkas checksum pendamping (`*.json.sha256`).
                $backupFiles = array_values(array_filter(
                    $backupDisk->files($backupDir),
                    fn (string $f) => str_ends_with($f, '.json')
                ));
            } catch (\Throwable) {
                $backupFiles = [];
            }

            $backupTerakhirTs = null;
            $backupUkuranBytes = 0;
            foreach ($backupFiles as $file) {
                try {
                    $backupUkuranBytes += (int) $backupDisk->size($file);
                    $ts = (int) $backupDisk->lastModified($file);
                    if ($backupTerakhirTs === null || $ts > $backupTerakhirTs) {
                        $backupTerakhirTs = $ts;
                    }
                } catch (\Throwable $e) {
                    ThrottledFailureLogger::report(
                        'Gagal membaca metadata berkas backup pada dasbor sekolah.',
                        'admin-tenant-dashboard:log:',
                        'backup_file_stat',
                        $e,
                        $tenantId,
                    );
                }
            }

            $backupCount = count($backupFiles);
            $backupDaysAgo = $backupTerakhirTs !== null
                ? (int) floor((time() - $backupTerakhirTs) / 86400)
                : null;

            // Rincian akun per peran
            $peranRows = $baseUsers()
                ->selectRaw('peran, count(*) as total, sum(case when aktif then 1 else 0 end) as aktif')
                ->groupBy('peran')
                ->get()
                ->keyBy('peran');

            $peranBreakdown = [];
            foreach (['admin', 'guru', 'siswa', 'ortu', 'kepsek', 'tendik'] as $peran) {
                $r = $peranRows->get($peran);
                $peranBreakdown[] = [
                    'peran' => $peran,
                    'total' => (int) ($r->total ?? 0),
                    'aktif' => (int) ($r->aktif ?? 0),
                ];
            }

            // Wizard 5 Langkah Persiapan Sekolah
            $onboardingSteps = [
                [
                    'no' => 1,
                    'judul' => 'Identitas & Kepala Sekolah',
                    'desc' => $hasIdentitasLengkap
                        ? ($hasLogoAtauTtd ? 'Profil, Kepsek & Logo siap' : 'Profil siap (opsional: unggah Logo/TTD)')
                        : 'Lengkapi NPSN & nama Kepala Sekolah',
                    'done' => $hasIdentitasLengkap,
                    'route' => 'admin.sekolah.index',
                    'cta' => $hasIdentitasLengkap ? 'Tinjau' : 'Lengkapi',
                    'icon' => 'fas fa-school',
                ],
                [
                    'no' => 2,
                    'judul' => 'Tarik Dapodik / Restore .xsp',
                    'desc' => ($siswa > 0 || $ptk > 0)
                        ? formatAngka($siswa).' siswa & '.formatAngka($ptk).' PTK masuk'
                        : 'Impor data sekolah dari Dapodik atau file .xsp',
                    'done' => ($siswa > 0 || $ptk > 0),
                    'route' => 'admin.dapodik.index',
                    'cta' => ($siswa > 0 || $ptk > 0) ? 'Sinkron Ulang' : 'Tarik Data',
                    'icon' => 'fas fa-sync-alt',
                ],
                [
                    'no' => 3,
                    'judul' => 'Rombel & Wali Kelas',
                    'desc' => $rombel === 0
                        ? 'Belum ada rombel terdaftar'
                        : ($rombelTanpaWali > 0 ? "{$rombelTanpaWali} rombel belum ada Wali Kelas" : "{$rombel} rombel sudah memiliki Wali Kelas"),
                    'done' => $rombel > 0 && $rombelTanpaWali === 0,
                    'route' => $rombel > 0 ? 'admin.peta-kelas.daftar' : 'admin.dapodik.index',
                    'cta' => 'Atur Rombel',
                    'icon' => 'fas fa-chalkboard-user',
                ],
                [
                    'no' => 4,
                    'judul' => 'Akun Login Guru & Siswa',
                    'desc' => ($siswaAktif > 0 && $siswaTanpaAkun === 0 && $guru > 0)
                        ? 'Seluruh akun guru & siswa aktif'
                        : ($siswaTanpaAkun > 0 ? "{$siswaTanpaAkun} siswa belum punya akun login" : 'Generate akun massal guru & siswa'),
                    'done' => $siswaAktif > 0 && $siswaTanpaAkun === 0 && $guru > 0,
                    'route' => 'admin.users.index',
                    'cta' => 'Kelola Akun',
                    'icon' => 'fas fa-users-cog',
                ],
                [
                    'no' => 5,
                    'judul' => 'Tanggal Rapor & Backup',
                    'desc' => ($hasTanggalRapor && $backupCount > 0)
                        ? "Tanggal rapor & {$backupCount} arsip backup siap"
                        : (! $hasTanggalRapor ? 'Atur titimangsa rapor semester' : 'Buat cadangan data (.json / .xsp)'),
                    'done' => $hasTanggalRapor && $backupCount > 0,
                    'route' => (! $hasTanggalRapor && $siswa > 0) ? 'admin.referensi.tanggal-rapor' : 'admin.backup.index',
                    'cta' => (! $hasTanggalRapor && $siswa > 0) ? 'Atur Tanggal' : 'Backup Data',
                    'icon' => 'fas fa-shield-alt',
                ],
            ];

            $doneCount = collect($onboardingSteps)->where('done', true)->count();
            $onboardingPercent = (int) round(($doneCount / count($onboardingSteps)) * 100);

            // Radar Kelengkapan Data & Peringatan Operasional
            $radarAlerts = [];
            if ($rombel > 0 && $rombelTanpaWali > 0) {
                $radarAlerts[] = [
                    'level' => 'warn',
                    'icon' => 'fas fa-user-tie',
                    'judul' => "{$rombelTanpaWali} Rombel Belum Memiliki Wali Kelas",
                    'detail' => 'Tetapkan Wali Kelas agar guru dapat mengakses menu rapor & kehadiran kelas.',
                    'route' => 'admin.peta-kelas.daftar',
                    'cta' => 'Tetapkan Wali',
                ];
            }
            if ($siswaTanpaRombel > 0) {
                $radarAlerts[] = [
                    'level' => 'warn',
                    'icon' => 'fas fa-user-graduate',
                    'judul' => "{$siswaTanpaRombel} Siswa Aktif Belum Masuk Rombel",
                    'detail' => 'Petakan siswa ke rombel agar namanya muncul di daftar nilai dan ujian.',
                    'route' => 'admin.validasi-data.index',
                    'cta' => 'Cek Validasi',
                ];
            }
            if ($siswa > 0 && $siswaTanpaAkun > 0) {
                $radarAlerts[] = [
                    'level' => 'info',
                    'icon' => 'fas fa-key',
                    'judul' => "{$siswaTanpaAkun} Siswa Belum Memiliki Akun Login",
                    'detail' => 'Gunakan fitur Generate Semua Pengguna agar siswa dapat login ke portal & CBT.',
                    'route' => 'admin.users.index',
                    'cta' => 'Generate Akun',
                ];
            }
            if (($siswa > 0 || $nilaiEraporCount > 0) && ($backupDaysAgo === null || $backupDaysAgo > 7)) {
                $radarAlerts[] = [
                    'level' => 'gold',
                    'icon' => 'fas fa-database',
                    'judul' => $backupDaysAgo === null
                        ? 'Belum Ada Cadangan Data (Backup) Sekolah'
                        : "Backup Terakhir {$backupDaysAgo} Hari Lalu",
                    'detail' => 'Amankan nilai rapor dan data sekolah secara berkala ke format JSON atau .xsp.',
                    'route' => 'admin.backup.index',
                    'cta' => 'Backup Sekarang',
                ];
            }

            // Progres Input Data (kartu di Dasbor Sekolah): berapa guru aktif
            // yang sudah mengisi tiap jenis data. Skalar murni → aman di cache.
            $inputProgress = app(InputProgressService::class)->build($guruAktifIds);

            return [
                'totalUsers' => $totalUsers,
                'guru' => $guru,
                'inputProgress' => $inputProgress,
                'onlineCount' => $onlineCount,
                'siswa' => $siswa,
                'siswaAktif' => $siswaAktif,
                'siswaTanpaAkun' => $siswaTanpaAkun,
                'ptk' => $ptk,
                'rombel' => $rombel,
                'totalJadwal' => $totalJadwal,
                'nilaiEraporCount' => $nilaiEraporCount,
                'peranBreakdown' => $peranBreakdown,
                'onboardingSteps' => $onboardingSteps,
                'onboardingPercent' => $onboardingPercent,
                'radarAlerts' => $radarAlerts,
                'hasOwnGeminiKey' => $hasOwnGeminiKey,
                'requestedAiQuota' => $requestedAiQuota,
                'backupSummary' => [
                    'count' => $backupCount,
                    'size_mb' => round($backupUkuranBytes / 1048576, 2),
                    'last_human' => $backupTerakhirTs ? now()->setTimestamp($backupTerakhirTs)->diffForHumans() : 'Belum pernah',
                ],
            ];
        });

        $quotaSummary = [
            'student' => $this->quotaService->studentQuotaStatus($tenantId, $tenant),
            'storage' => $this->quotaService->storageQuotaStatus($tenantId, $tenant),
            'ai' => $this->quotaService->aiQuotaSummary(
                $tenantId,
                (int) ($scalars['requestedAiQuota'] ?? 60),
                (bool) ($scalars['hasOwnGeminiKey'] ?? false)
            ),
            'sisa_hari' => $tenant->sisaHariLangganan(),
        ];

        $scalars['tenant'] = $tenant;
        $scalars['quotaSummary'] = $quotaSummary;
        $scalars['sekolahSettings'] = SekolahSettings::first();
        $scalars['semesterAktif'] = app(SemesterAktifService::class)->current();
        $scalars['syncLogs'] = DapodikSyncLog::orderByDesc('created_at')->orderByDesc('id')->take(5)->get();
        $scalars['aktivitasTerbaru'] = Aktivitas::orderByDesc('created_at')->take(5)->get();
        $scalars['kunciRaporGlobal'] = Rombel::apakahTerkunciGlobal();

        return $scalars;
    }
}
