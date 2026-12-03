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

    public int $tries = 1;

    protected $requestData;

    public function __construct($requestData)
    {
        $this->requestData = $requestData;
    }

    public function handle(): void
    {
        // Job lama tidak menyimpan konteks tenant dan memakai insert mentah.
        // Jangan mengeksekusi job yang sudah antre pada instalasi ber-tenant.
        if (TenantContext::check() || config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant()) {
            throw new \RuntimeException('Proses akun massal belum aman untuk multi-sekolah.');
        }

        $siswa = Siswa::whereIn('id', $this->requestData['siswa_ids'] ?? [])->get();
        $created = 0;
        $usersToInsert = [];

        foreach ($siswa as $s) {
            if ($this->requestData['buat_ortu'] ?? false) {
                $username = 'ortu'.$s->nis;
                if (! User::withTrashed()->where('nama_pengguna', $username)->exists()) {
                    $usersToInsert[] = [
                        'uuid' => (string) Str::uuid(),
                        'nama_lengkap' => 'Orang Tua '.$s->nama_peserta_didik,
                        'nama_pengguna' => $username,
                        'kata_sandi' => Hash::make(Str::random(8)),
                        'peran' => 'ortu',
                        'terhubung_dengan' => json_encode([$s->id]),
                        'kelas_mata_pelajaran' => $s->kelas,
                        'aktif' => true,
                        'force_password_change' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $created++;
                }
            }

            if ($this->requestData['buat_siswa'] ?? true) {
                $username = 'siswa'.$s->nis;
                if (! User::withTrashed()->where('nama_pengguna', $username)->exists()) {
                    $usersToInsert[] = [
                        'uuid' => (string) Str::uuid(),
                        'nama_lengkap' => $s->nama_peserta_didik,
                        'nama_pengguna' => $username,
                        'kata_sandi' => Hash::make(Str::random(8)),
                        'peran' => 'siswa',
                        'terhubung_dengan' => json_encode([$s->id]),
                        'kelas_mata_pelajaran' => $s->kelas,
                        'aktif' => true,
                        'force_password_change' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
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

        Log::info("Proses akun massal selesai: {$created} akun berhasil dibuat");
    }

    public function failed(\Throwable $exception): void
    {
        Log::warning('ProsesAkunMassalJob gagal.', [
            'jumlah_siswa' => count((array) ($this->requestData['siswa_ids'] ?? [])),
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]);
    }
}
