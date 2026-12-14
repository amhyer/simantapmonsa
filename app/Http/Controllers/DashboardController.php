<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Ortu\HasAnakLookup;
use App\Models\Aktivitas;
use App\Models\DapodikConfig;
use App\Models\DapodikSyncLog;
use App\Models\Ekstrakurikuler;
use App\Models\JadwalPelajaran;
use App\Models\KegiatanKokurikuler;
use App\Models\Kehadiran;
use App\Models\KelompokKokurikuler;
use App\Models\Kuis;
use App\Models\MataPelajaran;
use App\Models\Materi;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\TanggalRapor;
use App\Models\TemaKokurikuler;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\TenantMode;
use App\Services\Admin\AdminTenantDashboardService;
use App\Services\Admin\InputProgressService;
use App\Services\Backup\BackupDirectory;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    use HasAnakLookup;

    public function admin()
    {
        $tenantId = TenantContext::id();
        if ($tenantId !== null) {
            $data = app(AdminTenantDashboardService::class)->build((int) $tenantId);

            return view('admin.dashboard-tenant', $data);
        }

        abort_if(config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant(), 403, 'Akun admin belum terhubung ke sekolah.');

        // Seluruh angka dashboard di-cache 120 detik: ~30 query + scan
        // filesystem diringkas menjadi 0 query saat cache hit.
        // Model Eloquent TIDAK ikut di-cache (pernah menjadi objek korup
        // saat unserialize); diambil segar di bawah setiap request.
        // v5: melengkapi 22 item Status Kerja Administrator beserta tautan aksi.
        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId();
        $data = Cache::remember('admin-dashboard:single:v5', 120, function () use ($semesterService, $activeSemesterId) {
            $totalUsers = User::count();
            $siswa = $semesterService->scope(Siswa::query(), null, $activeSemesterId)->count();
            $siswaAktif = $semesterService->scope(Siswa::where('aktif', true), null, $activeSemesterId)->count();
            $ptk = $semesterService->scope(Ptk::query(), null, $activeSemesterId)->count();
            $guru = User::where('peran', 'guru')->where('aktif', true)->count();
            $rombel = $semesterService->scope(Rombel::query(), null, $activeSemesterId)->count();

            $sekolahSettings = SekolahSettings::first();
            $semesterAktif = $semesterService->current();
            $syncLogs = DapodikSyncLog::orderByDesc('created_at')->take(5)->get();
            $lastSync = $syncLogs->first();
            $syncedSiswa = $semesterService->scope(Siswa::whereNotNull('dapodik_id'), null, $activeSemesterId)->count();
            $syncedGuru = User::where('peran', 'guru')->whereNotNull('dapodik_id')->count();

            $totalMateri = Materi::count();
            $totalJadwal = $semesterService->scope(JadwalPelajaran::query(), null, $activeSemesterId)->count();
            $totalKuis = Kuis::count();
            $totalKehadiran = Kehadiran::count();
            $totalHadir = Kehadiran::where('status', 'H')->count();

            $onlineCount = User::where('terakhir_masuk', '>=', now()->subMinutes(15))->count();

            $canSeeGlobalQueue = ! TenantMode::isMultiSchool()
                || auth()->user()?->peran === 'super_admin';

            // Info backup: pada mode multi-sekolah hanya memindai folder milik sekolah aktif
            // (`backups/tenant-{id}`), tidak pernah membaca folder backup global (`backups/`).
            $backupTenantId = $canSeeGlobalQueue ? null : (auth()->user()?->tenant_id ?? TenantContext::id());
            $backupDisk = BackupDirectory::disk();
            $backupDir = BackupDirectory::forTenant($backupTenantId !== null ? (int) $backupTenantId : null);
            // Saring berkas checksum pendamping (`*.json.sha256`) agar
            // tidak terhitung sebagai cadangan pada jumlah/ukuran.
            $backupFiles = ($canSeeGlobalQueue || $backupTenantId !== null)
                ? array_values(array_filter(
                    $backupDisk->files($backupDir),
                    fn (string $f) => str_ends_with($f, '.json')
                ))
                : [];
            $backupUkuran = 0;
            $backupTerakhir = null;
            foreach ($backupFiles as $file) {
                $backupUkuran += $backupDisk->size($file);
                $waktu = $backupDisk->lastModified($file);
                if ($backupTerakhir === null || $waktu > $backupTerakhir) {
                    $backupTerakhir = $waktu;
                }
            }

            // Baca config tanpa menulis (getInstance() = firstOrCreate menulis di tiap GET).
            $dapodikConfig = DapodikConfig::first();
            $pengaturanSekolah = $sekolahSettings?->pengaturan ?? [];
            $statusKerja = [
                ['label' => 'Menyimpan data koneksi webservice', 'done' => ! empty($dapodikConfig?->npsn) && ! empty($dapodikConfig?->token), 'route' => 'admin.dapodik.index'],
                ['label' => 'Ambil Data Dapodik', 'done' => $lastSync !== null, 'route' => 'admin.dapodik.index'],
                ['label' => 'Menambah Data Administrator', 'done' => User::where('peran', 'admin')->exists(), 'route' => 'admin.users.index'],
                ['label' => 'Generate User Guru dan Siswa', 'done' => User::where('peran', 'guru')->exists() && User::where('peran', 'siswa')->exists(), 'route' => 'admin.users.index'],
                ['label' => 'Edit Data Kepala Sekolah', 'done' => ! empty($sekolahSettings?->kepala_sekolah), 'route' => 'admin.sekolah.index'],
                ['label' => 'Update Tanda Tangan Kepala Sekolah', 'done' => ! empty($pengaturanSekolah['ttd_kepala_sekolah']) || ! empty($pengaturanSekolah['ttd_kepsek']), 'route' => 'admin.referensi.logo-ttd'],
                ['label' => 'Update Gelar Guru', 'done' => Ptk::whereNotNull('gelar_belakang')->orWhereNotNull('gelar_depan')->exists(), 'route' => 'admin.referensi.guru'],
                ['label' => 'Update Data Siswa', 'done' => $syncedSiswa > 0, 'route' => 'admin.users.siswa'],
                ['label' => 'Update Foto Siswa', 'done' => Siswa::whereNotNull('foto')->where('foto', '!=', '')->exists(), 'route' => 'admin.referensi.foto-siswa'],
                ['label' => 'Update Data Kelas / Rombel', 'done' => $rombel > 0, 'route' => 'admin.peta-kelas.daftar'],
                ['label' => 'Update Data Pembelajaran', 'done' => $totalJadwal > 0, 'route' => 'admin.referensi.pembelajaran'],
                ['label' => 'Update Data Ekstrakurikuler', 'done' => Ekstrakurikuler::exists(), 'route' => 'admin.referensi.ekstrakurikuler'],
                ['label' => 'Mapping Mapel Rapor', 'done' => MataPelajaran::where('urutan', '>', 0)->orWhereNotNull('kelompok')->exists(), 'route' => 'admin.referensi.mapping-rapor'],
                ['label' => 'Update data logo pemda', 'done' => ! empty($pengaturanSekolah['logo_pemda']), 'route' => 'admin.referensi.logo-ttd'],
                ['label' => 'Update data logo sekolah', 'done' => ! empty($pengaturanSekolah['logo_sekolah']), 'route' => 'admin.referensi.logo-ttd'],
                ['label' => 'Update data Kop Sekolah', 'done' => ! empty($pengaturanSekolah['kop_sekolah']), 'route' => 'admin.referensi.logo-ttd'],
                ['label' => 'Update tanggal rapor', 'done' => TanggalRapor::exists(), 'route' => 'admin.referensi.tanggal-rapor'],
                ['label' => 'Update tema kokurikuler', 'done' => TemaKokurikuler::exists(), 'route' => 'admin.kokurikuler.tema'],
                ['label' => 'Update kegiatan kokurikuler', 'done' => KegiatanKokurikuler::exists(), 'route' => 'admin.kokurikuler.kegiatan'],
                ['label' => 'Update anggota kelompok kokurikuler', 'done' => KelompokKokurikuler::exists(), 'route' => 'admin.kokurikuler.kelompok'],
                ['label' => 'Validasi Kelengkapan Nilai Rapor', 'done' => NilaiErapot::exists(), 'route' => 'admin.cetak.kelengkapan'],
                ['label' => 'Backup Data', 'done' => count($backupFiles) > 0, 'route' => 'admin.backup.index'],
            ];
            $terkirimErapor = NilaiErapot::where('terkirim_erapor', true)->exists();
            $progresKerja = round(collect($statusKerja)->where('done', true)->count() / count($statusKerja) * 100, 2);

            $aktivitasTerbaru = Aktivitas::orderByDesc('created_at')->take(6)->get();

            // Rincian akun per peran (1 query agregat, portable lintas driver).
            $peranRows = User::selectRaw('peran, count(*) as total, sum(case when aktif then 1 else 0 end) as aktif')
                ->groupBy('peran')
                ->get()
                ->keyBy('peran');
            $peranBreakdown = [];
            foreach (['admin', 'guru', 'siswa', 'ortu', 'kepsek', 'tendik'] as $peran) {
                $row = $peranRows->get($peran);
                $peranBreakdown[] = [
                    'peran' => $peran,
                    'total' => (int) ($row->total ?? 0),
                    'aktif' => (int) ($row->aktif ?? 0),
                ];
            }

            $backupAntre = ($canSeeGlobalQueue && Schema::hasTable('jobs'))
                ? DB::table('jobs')->where('payload', 'like', '%ExportBackupJob%')->count()
                : 0;
            $jobGagal = ($canSeeGlobalQueue && Schema::hasTable('failed_jobs'))
                ? DB::table('failed_jobs')->count()
                : 0;
            $backupInfo = [
                'jumlah' => count($backupFiles),
                'ukuran' => count($backupFiles) > 0 ? $this->formatBytes($backupUkuran) : ($canSeeGlobalQueue ? $this->formatBytes(0) : '-'),
                'terakhir' => $backupTerakhir ? now()->setTimestamp($backupTerakhir)->diffForHumans() : null,
                'antre' => $backupAntre,
                'gagal' => $jobGagal,
            ];

            // Tren pendaftaran 6 minggu terakhir (1 query, bucket di PHP agar portable).
            $sejak = now()->subWeeks(5)->startOfWeek();
            $minggu = [];
            for ($i = 5; $i >= 0; $i--) {
                $awal = now()->subWeeks($i)->startOfWeek();
                $minggu[$awal->format('Y-m-d')] = ['label' => $awal->format('d/m'), 'jumlah' => 0];
            }
            User::where('created_at', '>=', $sejak)->pluck('created_at')->each(function ($tgl) use (&$minggu) {
                $kunci = $tgl->copy()->startOfWeek()->format('Y-m-d');
                if (isset($minggu[$kunci])) {
                    $minggu[$kunci]['jumlah']++;
                }
            });
            $trenPendaftaran = array_values($minggu);
            $trenMaks = max(array_column($trenPendaftaran, 'jumlah')) ?: 1;

            // Kesehatan sistem.
            $health = [
                ['label' => 'Environment', 'nilai' => config('app.env'), 'ok' => config('app.env') === 'production' ? true : null],
                ['label' => 'Debug mode', 'nilai' => config('app.debug') ? 'ON' : 'OFF', 'ok' => ! config('app.debug')],
                ['label' => 'Antrean', 'nilai' => config('queue.default')." ({$backupAntre} menunggu)", 'ok' => $backupAntre === 0 ? true : null],
                ['label' => 'Job gagal', 'nilai' => (string) $jobGagal, 'ok' => $jobGagal === 0],
                ['label' => 'Cache', 'nilai' => config('cache.default'), 'ok' => true],
                ['label' => 'Database', 'nilai' => DB::getDriverName().' ('.$this->formatBytes($this->ukuranDatabase()).')', 'ok' => true],
                ['label' => 'Folder backup', 'nilai' => $canSeeGlobalQueue ? $this->formatBytes($backupUkuran) : 'Dikelola pusat', 'ok' => true],
                ['label' => 'Kartu QR Siswa', 'nilai' => Siswa::whereNotNull('qr_token_hash')->count().' / '.$siswaAktif.' aktif', 'ok' => Siswa::whereNotNull('qr_token_hash')->count() > 0],
            ];

            // Rekap kelengkapan guru aktif → kartu "Progres Input Data".
            // Satu sumber kebenaran: InputProgressService (dipakai juga mode multi-sekolah).
            $guruIds = User::where('peran', 'guru')->where('aktif', true)->pluck('id');
            $rekapGuru = app(InputProgressService::class)->build($guruIds->all());

            return compact(
                'totalUsers', 'guru', 'siswa', 'siswaAktif', 'ptk', 'rombel',
                'syncedSiswa', 'syncedGuru',
                'totalMateri', 'totalKuis', 'totalKehadiran', 'totalHadir',
                'onlineCount', 'totalJadwal', 'statusKerja', 'terkirimErapor', 'progresKerja',
                'peranBreakdown', 'backupInfo',
                'trenPendaftaran', 'trenMaks', 'health', 'rekapGuru'
            );
        });

        if ((bool) config('dapodik.push_enabled', false)) {
            $data['statusKerja'][] = [
                'label' => 'Kirim Nilai Ke Dapodik',
                'done' => (bool) $data['terkirimErapor'],
                'route' => 'admin.dapodik.push.index',
            ];
        }
        unset($data['terkirimErapor']);
        $data['progresKerja'] = round(collect($data['statusKerja'])->where('done', true)->count() / count($data['statusKerja']) * 100, 2);

        // Model segar setiap request (di luar cache).
        $data['sekolahSettings'] = SekolahSettings::first();
        $data['semesterAktif'] = app(SemesterAktifService::class)->current();
        $data['syncLogs'] = DapodikSyncLog::orderByDesc('created_at')->take(5)->get();
        $data['lastSync'] = $data['syncLogs']->first();
        $data['aktivitasTerbaru'] = Aktivitas::orderByDesc('created_at')->take(6)->get();

        // Alias lama agar view tak berubah makna: $kelas = jumlah rombel.
        $data['kelas'] = $data['rombel'];
        $data['kunciRaporGlobal'] = Rombel::apakahTerkunciGlobal();

        return view('admin.dashboard', $data);
    }

    /**
     * Ukuran database dalam byte (null bila tak bisa diukur). Driver-aware.
     */
    protected function ukuranDatabase(): ?int
    {
        try {
            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                $path = config('database.connections.sqlite.database');
                if ($path && $path !== ':memory:' && is_file($path)) {
                    return (int) filesize($path);
                }

                return null;
            }
            if ($driver === 'pgsql') {
                return (int) DB::selectOne('select pg_database_size(current_database()) as size')->size;
            }
            if ($driver === 'mysql') {
                $row = DB::selectOne(
                    'select sum(data_length + index_length) as size from information_schema.tables where table_schema = ?',
                    [config('database.connections.mysql.database')]
                );

                return $row && $row->size !== null ? (int) $row->size : null;
            }
        } catch (\Throwable) {
            // Abaikan: ukuran DB bersifat informatif.
        }

        return null;
    }

    protected function formatBytes(?int $bytes): string
    {
        if ($bytes === null) {
            return '-';
        }
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        $satuan = ['KB', 'MB', 'GB'];
        $nilai = (float) $bytes / 1024;
        foreach ($satuan as $s) {
            if ($nilai < 1024 || $s === 'GB') {
                return formatAngka($nilai, 1).' '.$s;
            }
            $nilai /= 1024;
        }

        return formatAngka($bytes).' B';
    }

    /**
     * @deprecated Route `ortu.dashboard` kini ditangani Ortu\DashboardController::index().
     *             Method ini dipertahankan sebagai delegasi agar tidak ada dua
     *             implementasi otorisasi anak yang bisa menyimpang.
     */
    public function ortu()
    {
        return app(Ortu\DashboardController::class)->index();
    }

    public function ortuNilai()
    {
        $anakList = $this->anakList();
        $siswa = $this->getAnak($anakList);

        return view('ortu.nilai.index', compact('siswa', 'anakList'));
    }
}
