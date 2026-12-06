<?php

namespace App\Jobs;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProsesAkunMassalJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    protected $requestData;

    // Null default juga aman untuk job lama yang sudah terserialisasi
    // sebelum konteks tenant disimpan.
    protected ?int $tenantId = null;

    public function __construct($requestData, ?int $tenantId = null)
    {
        $this->requestData = $requestData;
        $this->tenantId = $tenantId ?? TenantContext::id();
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
        $created = 0;
        $usersToInsert = [];

        foreach ($siswa as $s) {
            if ($this->requestData['buat_ortu'] ?? false) {
                $username = 'ortu'.$s->nis;
                if ($this->usernameAvailable($username)) {
                    $usersToInsert[] = $this->newUserRow($username, 'ortu', $s, 'Orang Tua '.$s->nama_peserta_didik);
                    $created++;
                }
            }

            if ($this->requestData['buat_siswa'] ?? true) {
                $username = 'siswa'.$s->nis;
                if ($this->usernameAvailable($username)) {
                    $usersToInsert[] = $this->newUserRow($username, 'siswa', $s, $s->nama_peserta_didik);
                    $created++;
                }
            }
        }

        // Insert dalam batch 50
        if ($usersToInsert) {
            $chunks = array_chunk($usersToInsert, 50);
            foreach ($chunks as $chunk) {
                User::insert($chunk);
            }
        }

        Log::info("Proses akun massal selesai: {$created} akun berhasil dibuat", [
            'tenant_id' => $this->tenantId,
        ]);
    }

    /**
     * Username unik PER SEKOLAH: sekolah lain boleh memakai nama yang sama.
     */
    private function usernameAvailable(string $username): bool
    {
        return ! User::withTrashed()
            ->where('nama_pengguna', $username)
            ->when($this->tenantId !== null, fn ($q) => $q->where('tenant_id', $this->tenantId))
            ->exists();
    }

    private function newUserRow(string $username, string $peran, Siswa $s, string $namaLengkap): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'nama_lengkap' => $namaLengkap,
            'nama_pengguna' => $username,
            'kata_sandi' => Hash::make(Str::random(8)),
            'peran' => $peran,
            'terhubung_dengan' => json_encode([$s->id]),
            'kelas_mata_pelajaran' => $s->kelas,
            'aktif' => true,
            'force_password_change' => true,
            'tenant_id' => $this->tenantId,
            'tenant_owned' => $this->tenantId !== null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
