<?php

namespace App\Jobs;

use App\Models\Aktivitas;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\MesinPresensi\AttendanceDatabaseReader;
use App\Services\MesinPresensi\PresensiMesinKaryawanService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Tarik daftar pegawai (NIK/No.PIN + nama) dari database mesin di background.
 * Dulu sinkron dalam request web dengan set_time_limit(300) — baca USERINFO
 * via PowerShell bisa lambat pada peluncuran pertama. Sekarang lewat queue
 * worker, mengikuti pola TarikSemuaPresensiJob.
 */
class TarikKaryawanMesinJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public int $timeout = 300;

    public const KUNCI_LOCK = 'presensi-tarik-karyawan';

    public const TTL_LOCK = 600;

    public static function lockKey(?int $tenantId = null): string
    {
        $scope = tenantCacheScope($tenantId);

        return $scope === 'single' ? self::KUNCI_LOCK : self::KUNCI_LOCK.':'.$scope;
    }

    protected ?int $userId;

    // Null default aman untuk job lama yang sudah terserialisasi.
    protected ?int $tenantId;

    protected ?bool $autoCreate;

    protected ?string $peranDefault;

    public function __construct(?int $userId, ?bool $autoCreate = null, ?string $peranDefault = null, ?int $tenantId = null)
    {
        $this->userId = $userId;
        $this->autoCreate = $autoCreate;
        $this->peranDefault = $peranDefault;
        $this->tenantId = $tenantId ?? TenantContext::id();
    }

    public function handle(AttendanceDatabaseReader $reader, PresensiMesinKaryawanService $karyawan): void
    {
        try {
            $user = $this->penggunaValid();

            if ($user === null) {
                Log::warning('Tarik NIK karyawan dibatalkan: akun pemilik tidak valid lagi.');

                return;
            }

            TenantContext::run($this->tenantId, function () use ($reader, $karyawan, $user): void {
                $this->tarik($reader, $karyawan, $user);
            });
        } finally {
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

    private function tarik(AttendanceDatabaseReader $reader, PresensiMesinKaryawanService $karyawan, User $user): void
    {
        try {
            $pegawai = $reader->pegawai();
        } catch (\Throwable $e) {
            report($e);
            Log::error('Tarik NIK karyawan gagal membaca database mesin: '.$e->getMessage());

            return;
        }

        if ($pegawai === []) {
            Log::info('Tarik NIK karyawan: database mesin berhasil dibaca, tetapi belum ada data pegawai.');

            return;
        }

        $hasil = $karyawan->simpanNikKaryawan($pegawai, $this->autoCreate, $this->peranDefault);

        $this->catatAktivitas($user, $hasil);
    }

    /**
     * Aktivitas ditulis langsung dengan akun pemilik — AktivitasService::log
     * bergantung pada auth() yang tidak tersedia di queue worker.
     */
    private function catatAktivitas(User $user, array $hasil): void
    {
        try {
            DB::transaction(fn () => Aktivitas::create([
                'uuid' => Str::uuid(),
                'tenant_id' => $user->tenant_id,
                'guru_id' => $user->id,
                'nama_guru' => $user->nama_lengkap,
                'jenis' => 'tambah',
                'judul' => 'Tarik NIK karyawan dari database mesin',
                'deskripsi' => "Tarik data karyawan: {$hasil['diperbarui']} NIK diperbarui, {$hasil['akun_dibuat']} akun baru dibuat, {$hasil['tetap']} sudah sesuai, {$hasil['tidak_cocok']} nama tidak cocok, {$hasil['ambigu']} ambigu, {$hasil['bentrok']} bentrok.",
                'tabel_terkait' => 'users',
                'data_baru' => $hasil,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Gagal catat aktivitas tarik NIK karyawan: '.$e->getMessage());
        }
    }
}
