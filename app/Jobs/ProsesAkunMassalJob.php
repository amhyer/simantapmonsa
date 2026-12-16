<?php

namespace App\Jobs;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\InitialPasswordExportService;
use App\Support\InitialPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProsesAkunMassalJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    protected $requestData;

    // Null default juga aman untuk job lama yang sudah terserialisasi
    // sebelum konteks tenant disimpan.
    protected ?int $tenantId = null;

    protected ?int $adminId = null;

    public function __construct($requestData, ?int $tenantId = null, ?int $adminId = null)
    {
        $this->requestData = $requestData;
        $this->tenantId = $tenantId ?? TenantContext::id();
        $this->adminId = $adminId ?? (auth()->id() !== null ? (int) auth()->id() : null);
    }

    public static function exportCacheKey(int $adminId, ?int $tenantId = null): string
    {
        return 'proses_akun_massal_export:'.$adminId.':'.($tenantId ?? 'single');
    }

    public static function lastExportUrlFor(int $adminId, ?int $tenantId = null): ?string
    {
        $url = Cache::get(self::exportCacheKey($adminId, $tenantId));

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function handle(): void
    {
        // Job lama tanpa konteks tenant tidak boleh menulis pada instalasi
        // multi-sekolah (sepadan dengan ImportDapodikJob).
        if ($this->tenantId === null
            && (config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant())) {
            throw new \RuntimeException('Proses akun massal tidak memiliki konteks sekolah. Jalankan ulang dari akun sekolah.');
        }

        TenantContext::run($this->tenantId, fn () => $this->process());
    }

    private function process(): void
    {
        $siswa = Siswa::whereIn('id', $this->requestData['siswa_ids'] ?? [])->get();

        // Muat seluruh username eksisting di tenant ini dalam 1 query (bebas N+1 & aman untuk single-school).
        $usedUsernames = User::withTrashed()
            ->when(
                $this->tenantId !== null,
                fn ($q) => $q->where('tenant_id', $this->tenantId),
                fn ($q) => $q->whereNull('tenant_id')
            )
            ->pluck('nama_pengguna')
            ->map(fn ($u): string => strtolower(trim((string) $u)))
            ->flip()
            ->all();

        $created = 0;
        $skippedEmptyNis = 0;
        $usersToInsert = [];
        $exportedRows = [];

        foreach ($siswa as $s) {
            $nis = trim((string) ($s->nis ?? ''));
            if ($nis === '') {
                $skippedEmptyNis++;

                continue;
            }

            if ($this->requestData['buat_ortu'] ?? false) {
                $username = 'ortu'.$nis;
                $key = strtolower($username);
                if (! isset($usedUsernames[$key])) {
                    $usedUsernames[$key] = true;
                    $plainPassword = InitialPassword::generate();
                    $namaOrtu = 'Orang Tua '.$s->nama_peserta_didik;
                    $usersToInsert[] = $this->newUserRow($username, 'ortu', $s, $namaOrtu, $plainPassword);
                    $exportedRows[] = [
                        'nama' => $namaOrtu,
                        'kelas' => (string) ($s->kelas ?? '-'),
                        'username' => $username,
                        'password' => $plainPassword,
                    ];
                    $created++;
                }
            }

            if ($this->requestData['buat_siswa'] ?? true) {
                $username = 'siswa'.$nis;
                $key = strtolower($username);
                if (! isset($usedUsernames[$key])) {
                    $usedUsernames[$key] = true;
                    $plainPassword = InitialPassword::generate();
                    $usersToInsert[] = $this->newUserRow($username, 'siswa', $s, $s->nama_peserta_didik, $plainPassword);
                    $exportedRows[] = [
                        'nama' => (string) $s->nama_peserta_didik,
                        'kelas' => (string) ($s->kelas ?? '-'),
                        'username' => $username,
                        'password' => $plainPassword,
                    ];
                    $created++;
                }
            }
        }

        // Insert dalam batch 50
        if ($usersToInsert !== []) {
            $chunks = array_chunk($usersToInsert, 50);
            foreach ($chunks as $chunk) {
                User::insert($chunk);
                $this->tautkanPivot($chunk);
            }
        }

        if ($exportedRows !== [] && $this->adminId !== null) {
            $exportUrl = app(InitialPasswordExportService::class)->store($this->adminId, $this->tenantId, $exportedRows);
            Cache::put(self::exportCacheKey($this->adminId, $this->tenantId), $exportUrl, now()->addMinutes(10));
        }

        Log::info("Proses akun massal selesai: {$created} akun berhasil dibuat", [
            'tenant_id' => $this->tenantId,
            'skipped_empty_nis' => $skippedEmptyNis,
            'export_ready' => $exportedRows !== [] && $this->adminId !== null,
        ]);
    }

    /**
     * Tulis pivot user_siswa untuk baris yang baru di-insert massal.
     *
     * `User::insert()` tidak mengembalikan ID, jadi akun dicocokkan lewat
     * pasangan (tenant_id, nama_pengguna) yang memang unik per sekolah.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function tautkanPivot(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $usernames = array_values(array_unique(array_map(
            fn (array $row): string => (string) $row['nama_pengguna'],
            $rows
        )));

        $query = User::query()->whereIn('nama_pengguna', $usernames);
        $query = $this->tenantId !== null
            ? $query->where('tenant_id', $this->tenantId)
            : $query->whereNull('tenant_id');

        $users = $query->get(['id', 'nama_pengguna'])->keyBy('nama_pengguna');
        $pivotRows = [];

        foreach ($rows as $row) {
            $user = $users->get((string) $row['nama_pengguna']);
            if (! $user) {
                continue;
            }

            $siswaIds = json_decode((string) ($row['terhubung_dengan'] ?? '[]'), true);
            foreach ((array) $siswaIds as $siswaId) {
                if (! is_numeric($siswaId)) {
                    continue;
                }

                $pivotRows[] = [
                    'user_id' => $user->id,
                    'siswa_id' => (int) $siswaId,
                    'peran_hubungan' => (string) ($row['peran'] ?? 'ortu'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if ($pivotRows !== []) {
            DB::table('user_siswa')->insertOrIgnore($pivotRows);
        }
    }

    private function newUserRow(string $username, string $peran, Siswa $s, string $namaLengkap, string $plainPassword): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'nama_lengkap' => $namaLengkap,
            'nama_pengguna' => $username,
            'kata_sandi' => Hash::make($plainPassword),
            'peran' => $peran,
            'terhubung_dengan' => json_encode([$s->id]),
            'kelas_mata_pelajaran' => $s->kelas,
            'aktif' => true,
            'force_password_change' => $peran === 'siswa' ? InitialPassword::shouldForceChangeSiswa() : true,
            'tenant_id' => $this->tenantId,
            'tenant_owned' => $this->tenantId !== null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
