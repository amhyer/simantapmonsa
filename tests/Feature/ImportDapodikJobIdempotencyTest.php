<?php

namespace Tests\Feature;

use App\Jobs\ImportDapodikJob;
use App\Models\OrangTuaSiswa;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportDapodikJobIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_dapodik_job_menyimpan_dapodik_id_dan_idempoten_untuk_siswa_tanpa_nisn_nik_nis(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Idempotensi',
            'npsn' => '40310001',
            'aktif' => true,
        ]);

        $admin = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Uji',
            'nama_pengguna' => 'admin_uji_dap',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
        ]);

        $payload = [
            'sekolah' => ['nama' => 'SDN Uji Idempotensi', 'npsn' => '40310001'],
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
            'siswa' => [
                [
                    'dapodik_id' => 'DAP-ONLY-9901',
                    'nama' => 'Siswa Tanpa NISN',
                    'kelas' => '5A',
                    'jenis_kelamin' => 'P',
                    'nama_ibu' => 'Ibu Uji',
                ],
                [
                    'dapodik_id' => 'DAP-FULL-9902',
                    'nisn' => '0123456789',
                    'nik' => '7371000000000099',
                    'nama' => 'Siswa Lengkap',
                    'kelas' => '5A',
                    'jenis_kelamin' => 'L',
                    'nama_ayah' => 'Ayah Uji',
                ],
            ],
        ];

        // Eksekusi pertama
        (new ImportDapodikJob($payload, null, 'semua', $admin->id, $admin->nama_lengkap, $tenant->id))->handle();

        // Eksekusi kedua dengan payload identik (simulasi retry otomatis Laravel)
        (new ImportDapodikJob($payload, null, 'semua', $admin->id, $admin->nama_lengkap, $tenant->id))->handle();

        TenantContext::run($tenant->id, function (): void {
            $siswaTanpaNisn = Siswa::where('nama_peserta_didik', 'Siswa Tanpa NISN')->get();
            $this->assertCount(1, $siswaTanpaNisn, 'Siswa tanpa NISN/NIK/NIS tidak boleh dobel saat retry.');
            $this->assertSame('DAP-ONLY-9901', $siswaTanpaNisn->first()->dapodik_id);

            $siswaLengkap = Siswa::where('nama_peserta_didik', 'Siswa Lengkap')->get();
            $this->assertCount(1, $siswaLengkap);
            $this->assertSame('DAP-FULL-9902', $siswaLengkap->first()->dapodik_id);

            $this->assertSame(1, User::where('peran', 'siswa')->where('nama_lengkap', 'Siswa Tanpa NISN')->count());
            $this->assertSame(1, User::where('peran', 'siswa')->where('nama_lengkap', 'Siswa Lengkap')->count());

            $this->assertSame(1, OrangTuaSiswa::where('nama', 'Ibu Uji')->count());
            $this->assertSame(1, OrangTuaSiswa::where('nama', 'Ayah Uji')->count());
        });
    }

    public function test_import_dapodik_job_memiliki_middleware_without_overlapping_per_tenant(): void
    {
        $job = new ImportDapodikJob(['siswa' => []], null, 'semua', 1, 'Admin', 42);
        $middleware = $job->middleware();

        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('import-dapodik:42', $middleware[0]->key);
    }

    public function test_command_deteksi_duplikat_siswa_berjalan_dry_run_tanpa_menghapus_data(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Deteksi',
            'npsn' => '40310002',
            'aktif' => true,
        ]);

        TenantContext::run($tenant->id, function (): void {
            for ($i = 1; $i <= 2; $i++) {
                Siswa::create([
                    'uuid' => (string) Str::uuid(),
                    'nis' => 'DAPODIK-DUP00'.$i,
                    'dapodik_id' => null,
                    'nama_peserta_didik' => 'Siswa Kembar Lama',
                    'kelas' => '4A',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                    'rekaman' => ['dapodik_id' => 'OLD-DUP-1'],
                ]);
            }
        });

        $this->artisan('dapodik:deteksi-duplikat-siswa', ['--tenant' => $tenant->id])
            ->expectsOutputToContain('Mode DRY-RUN')
            ->expectsOutputToContain('Grup duplikat berdasarkan rekaman.dapodik_id: 1')
            ->assertExitCode(0);

        // Pastikan tidak ada baris yang dihapus
        $this->assertSame(2, Siswa::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }
}
