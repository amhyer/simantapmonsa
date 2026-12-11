<?php

namespace App\Jobs;

use App\Models\Aktivitas;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\MesinPresensi\AttendanceDatabaseReader;
use App\Services\MesinPresensi\PresensiMesinPullService;
use App\Services\PresensiMesinService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tarik presensi mesin untuk rentang tanggal (maks 31 hari) di background.
 * Dulu sinkron dalam request web dengan set_time_limit(300) — baca database
 * Access via PowerShell bisa lambat (terutama peluncuran pertama) dan pada
 * host Windows batas waktu PHP dihitung wall-clock. Sekarang lewat queue
 * worker, mengikuti pola TarikSemuaPresensiJob.
 */
class TarikPresensiRentangJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public int $timeout = 300;

    /** Batas waktu lock: 10 menit, sama dengan TTL lock tarik-semua. */
    public const KUNCI_LOCK = 'presensi-tarik-rentang';

    public const TTL_LOCK = 600;

    public static function lockKey(?int $tenantId = null): string
    {
        $scope = tenantCacheScope($tenantId);

        return $scope === 'single' ? self::KUNCI_LOCK : self::KUNCI_LOCK.':'.$scope;
    }

    protected ?int $userId;

    // Null default aman untuk job lama yang sudah terserialisasi.
    protected ?int $tenantId;

    protected string $dari;

    protected string $sampai;

    public function __construct(?int $userId, string $dari, string $sampai, ?int $tenantId = null)
    {
        $this->userId = $userId;
        $this->dari = $dari;
        $this->sampai = $sampai;
        $this->tenantId = $tenantId ?? TenantContext::id();
    }

    public function handle(
        AttendanceDatabaseReader $reader,
        PresensiMesinService $presensi,
        PresensiMesinPullService $pull,
    ): void {
        try {
            $user = $this->penggunaValid();

            if ($user === null) {
                Log::warning('Tarik presensi rentang dibatalkan: akun pemilik tidak valid lagi.');

                return;
            }

            TenantContext::run($this->tenantId, function () use ($reader, $presensi, $pull, $user): void {
                $this->tarik($reader, $presensi, $pull, $user);
            });
        } finally {
            // Lock dilepas di sini, bukan menunggu TTL, agar admin bisa
            // mengulang penarikan segera setelah proses selesai/gagal.
            Cache::lock(self::lockKey($this->tenantId))->forceRelease();
        }
    }

    private function penggunaValid(): ?User
    {
        if ($this->userId === null) {
            return null;
        }

        if ($this->tenantId !== null && ! Tenant::whereKey($this->tenantId)->where('aktif', true)->exists()) {
            return null;
        }

        $query = User::query()->whereKey($this->userId)->where('aktif', true)->whereNull('archived_at');

        if ($this->tenantId !== null) {
            $query->where('tenant_id', $this->tenantId);
        }

        return $query->first();
    }

    private function tarik(
        AttendanceDatabaseReader $reader,
        PresensiMesinService $presensi,
        PresensiMesinPullService $pull,
        User $user,
    ): void {
        $dari = Carbon::parse($this->dari, config('app.timezone'))->startOfDay();
        $sampai = Carbon::parse($this->sampai, config('app.timezone'))->startOfDay();

        try {
            $scans = $reader->baca($dari, $sampai);
        } catch (\Throwable $e) {
            report($e);
            Log::error("Tarik presensi {$this->dari} s/d {$this->sampai} gagal membaca database mesin: ".$e->getMessage());

            return;
        }

        if ($scans === []) {
            $pull->tandaiTerakhirTarik();
            Log::info("Tarik presensi {$this->dari} s/d {$this->sampai}: tidak ada scan pada rentang tersebut.");

            return;
        }

        $hasil = $presensi->importScans($scans, $user->id);
        $hasil['baris_diabaikan'] = 0;

        $this->catatPerubahanKehadiran($user, $hasil);
        $pull->tandaiTerakhirTarik();
        $this->catatAktivitas($user, $dari->toDateString(), $sampai->toDateString(), $hasil);
    }

    /**
     * Aktivitas ditulis langsung dengan akun pemilik — AktivitasService::log
     * bergantung pada auth() yang tidak tersedia di queue worker.
     */
    private function catatPerubahanKehadiran(User $user, array $hasil): void
    {
        if (empty($hasil['perubahan'])) {
            return;
        }

        try {
            DB::transaction(fn () => Aktivitas::create([
                'uuid' => Str::uuid(),
                'tenant_id' => $user->tenant_id,
                'guru_id' => $user->id,
                'nama_guru' => $user->nama_lengkap,
                'jenis' => 'kehadiran',
                'judul' => 'Perubahan kehadiran dari mesin fingerprint',
                'deskripsi' => 'Terdeteksi perubahan kehadiran (mis. terlambat): '.count($hasil['perubahan']).' kejadian.',
                'tabel_terkait' => 'presensi_pegawai',
                'data_baru' => $hasil['perubahan'],
            ]));
        } catch (\Throwable $e) {
            // Pencatatan audit tidak boleh menggagalkan penarikan data.
            Log::warning('Gagal catat aktivitas perubahan kehadiran: '.$e->getMessage());
        }
    }

    private function catatAktivitas(User $user, string $dari, string $sampai, array $hasil): void
    {
        try {
            DB::transaction(fn () => Aktivitas::create([
                'uuid' => Str::uuid(),
                'tenant_id' => $user->tenant_id,
                'guru_id' => $user->id,
                'nama_guru' => $user->nama_lengkap,
                'jenis' => 'tambah',
                'judul' => 'Tarik presensi dari database mesin',
                'deskripsi' => "Tarik data mesin {$dari} s/d {$sampai}: {$hasil['dibuat']} data dibuat, {$hasil['diperbarui']} diperbarui, {$hasil['tetap']} tetap, {$hasil['dilindungi']} dilindungi, {$hasil['nik_tidak_dikenal']} NIK tidak dikenal.",
                'tabel_terkait' => 'presensi_pegawai',
                'data_baru' => $hasil,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Gagal catat aktivitas tarik presensi rentang: '.$e->getMessage());
        }
    }
}
