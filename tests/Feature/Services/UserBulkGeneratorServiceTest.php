<?php

namespace Tests\Feature\Services;

use App\Models\PengaturanGuru;
use App\Models\Ptk;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\UserBulkGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserBulkGeneratorServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '6100'.$code,
            'nama_sekolah' => 'Sekolah Bulk '.$code,
            'subdomain' => 'bulk-gen-'.$code,
            'aktif' => true,
        ]);
    }

    public function test_batch_insert_user_dan_pengaturan_guru_dengan_hash_terhubung_dengan_dan_idempoten(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = $this->createTenant('0001');

        TenantContext::run((int) $tenant->id, function () use ($tenant): void {
            $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

            Ptk::create([
                'tenant_id' => $tenant->id,
                'nama' => 'Siti Guru',
                'nip' => '198501012010012001',
                'jenis_ptk' => 'Guru Kelas',
                'jabatan' => 'Guru Kelas 6',
            ]);
            Ptk::create([
                'tenant_id' => $tenant->id,
                'nama' => 'Budi Tendik',
                'nip' => '198602022011011002',
                'jenis_ptk' => 'Tenaga Administrasi Sekolah',
                'jabatan' => 'Staff TU',
            ]);

            $siswa = Siswa::create([
                'tenant_id' => $tenant->id,
                'nis' => 'BULK001',
                'nisn' => '0088112233',
                'nama_peserta_didik' => 'Siswa Batch Satu',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            $service = app(UserBulkGeneratorService::class);
            $result1 = $service->generate((int) $tenant->id, $admin->id);

            $this->assertSame(2, $result1['guru_dibuat']);
            $this->assertSame(1, $result1['siswa_dibuat']);
            $this->assertSame(0, $result1['dipulihkan']);
            $this->assertSame(0, $result1['ditautkan']);
            $this->assertNotNull($result1['ekspor_url']);

            $guruUser = User::where('tenant_id', $tenant->id)->where('nama_pengguna', '198501012010012001')->firstOrFail();
            $tendikUser = User::where('tenant_id', $tenant->id)->where('nama_pengguna', '198602022011011002')->firstOrFail();
            $siswaUser = User::where('tenant_id', $tenant->id)->where('nama_pengguna', '0088112233')->firstOrFail();

            // Pastikan tenant_owned, uuid, peran, terhubung_dengan (JSON array), dan hash kata_sandi valid.
            $this->assertTrue((bool) $guruUser->tenant_owned);
            $this->assertTrue(Str::isUuid((string) $guruUser->uuid));
            $this->assertSame('guru', $guruUser->peran);
            $this->assertSame('tendik', $tendikUser->peran);
            $this->assertTrue((bool) $siswaUser->tenant_owned);
            $this->assertSame([$siswa->id], $siswaUser->terhubung_dengan);
            $this->assertSame('6A', $siswaUser->kelas_mata_pelajaran);

            $rawHash = (string) $siswaUser->getRawOriginal('kata_sandi');
            $this->assertNotSame('', $rawHash);
            $this->assertSame('bcrypt', Hash::info($rawHash)['algoName']);

            // PengaturanGuru hanya dibuat untuk peran guru, bukan tendik.
            $this->assertTrue(PengaturanGuru::where('guru_id', $guruUser->id)->exists());
            $this->assertFalse(PengaturanGuru::where('guru_id', $tendikUser->id)->exists());

            // Pemanggilan kedua harus 100% idempoten (0 akun baru, 0 duplikasi).
            $userCountBefore = User::where('tenant_id', $tenant->id)->count();
            $pengaturanCountBefore = PengaturanGuru::count();

            $result2 = $service->generate((int) $tenant->id, $admin->id);

            $this->assertSame(0, $result2['guru_dibuat']);
            $this->assertSame(0, $result2['siswa_dibuat']);
            $this->assertSame(0, $result2['dipulihkan']);
            $this->assertSame(0, $result2['ditautkan']);
            $this->assertSame($userCountBefore, User::where('tenant_id', $tenant->id)->count());
            $this->assertSame($pengaturanCountBefore, PengaturanGuru::count());
        });
    }

    public function test_single_school_menyetel_tenant_owned_false_dan_hash_valid(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $admin = User::factory()->admin()->create(['tenant_id' => null]);
        $siswa = Siswa::create([
            'tenant_id' => null,
            'nis' => 'SGL001',
            'nisn' => '0077112233',
            'nama_peserta_didik' => 'Siswa Single',
            'kelas' => '5A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        $result = app(UserBulkGeneratorService::class)->generate(null, $admin->id);

        $this->assertSame(1, $result['siswa_dibuat']);
        $siswaUser = User::whereNull('tenant_id')->where('nama_pengguna', '0077112233')->firstOrFail();
        $this->assertFalse((bool) $siswaUser->tenant_owned);
        $this->assertSame([$siswa->id], $siswaUser->terhubung_dengan);
        $this->assertSame('bcrypt', Hash::info((string) $siswaUser->getRawOriginal('kata_sandi'))['algoName']);
    }

    public function test_memulihkan_akun_ptk_dan_siswa_soft_deleted_serta_menautkan_ulang_siswa(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $admin = User::factory()->admin()->create(['tenant_id' => null]);

        Ptk::create([
            'nama' => 'Guru Lama',
            'nip' => '197901012005011009',
            'jenis_ptk' => 'Guru Kelas',
        ]);
        $deletedGuru = User::factory()->guru()->create([
            'tenant_id' => null,
            'nama_lengkap' => 'Guru Lama',
            'nama_pengguna' => '197901012005011009',
            'aktif' => false,
            'archived_at' => now(),
        ]);
        $deletedGuru->delete();

        $siswaRestore = Siswa::create([
            'nis' => 'RST001',
            'nisn' => '0066000001',
            'nama_peserta_didik' => 'Siswa Pulih',
            'kelas' => '4A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $deletedSiswaUser = User::factory()->siswa()->create([
            'tenant_id' => null,
            'nama_pengguna' => '0066000001',
            'terhubung_dengan' => [$siswaRestore->id],
            'aktif' => false,
            'archived_at' => now(),
        ]);
        $deletedSiswaUser->delete();

        $siswaRelink = Siswa::create([
            'nis' => 'RLK002',
            'nisn' => '0066000002',
            'nama_peserta_didik' => 'Siswa Taut Ulang',
            'kelas' => '4B',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);
        $existingSiswaUser = User::factory()->siswa()->create([
            'tenant_id' => null,
            'nama_pengguna' => '0066000002',
            'terhubung_dengan' => [],
            'kelas_mata_pelajaran' => null,
            'aktif' => true,
        ]);

        $result = app(UserBulkGeneratorService::class)->generate(null, $admin->id);

        $this->assertSame(2, $result['dipulihkan']);
        $this->assertSame(1, $result['ditautkan']);

        $restoredGuru = User::withTrashed()->findOrFail($deletedGuru->id);
        $this->assertFalse($restoredGuru->trashed());
        $this->assertTrue((bool) $restoredGuru->aktif);
        $this->assertNull($restoredGuru->archived_at);
        $this->assertTrue(PengaturanGuru::where('guru_id', $restoredGuru->id)->exists());

        $restoredSiswa = User::withTrashed()->findOrFail($deletedSiswaUser->id);
        $this->assertFalse($restoredSiswa->trashed());
        $this->assertTrue((bool) $restoredSiswa->aktif);
        $this->assertNull($restoredSiswa->archived_at);

        $relinked = $existingSiswaUser->fresh();
        $this->assertSame([$siswaRelink->id], $relinked->terhubung_dengan);
        $this->assertSame('4B', $relinked->kelas_mata_pelajaran);
    }

    public function test_batas_kuota_reset_massal_max_membatasi_jumlah_akun_per_eksekusi(): void
    {
        config([
            'simantap.multi_tenant_enabled' => false,
            'simantap.reset_massal_max' => 2,
        ]);
        TenantContext::clear();

        $admin = User::factory()->admin()->create(['tenant_id' => null]);

        Ptk::create([
            'nama' => 'Guru Kuota 1',
            'nip' => '199001012020011001',
            'jenis_ptk' => 'Guru Kelas',
        ]);
        for ($i = 1; $i <= 3; $i++) {
            Siswa::create([
                'nis' => 'QTA00'.$i,
                'nisn' => '005500000'.$i,
                'nama_peserta_didik' => "Siswa Kuota {$i}",
                'kelas' => '3A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
        }

        $result = app(UserBulkGeneratorService::class)->generate(null, $admin->id);

        $this->assertSame(2, $result['guru_dibuat'] + $result['siswa_dibuat']);
        $this->assertStringContainsString('2', $result['message']);
        $this->assertStringContainsString('Generate Semua Pengguna', $result['message']);
    }

    public function test_invalidasi_cache_kkm_terpanggil_setelah_batch_insert_pengaturan_guru(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = $this->createTenant('0009');

        TenantContext::run((int) $tenant->id, function () use ($tenant): void {
            $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
            Ptk::create([
                'tenant_id' => $tenant->id,
                'nama' => 'Guru Cache KKM',
                'nip' => '198808082015011008',
                'jenis_ptk' => 'Guru Mapel',
            ]);

            $verKey = 'kkm-ver-t'.$tenant->id;
            Cache::forever($verKey, 1);
            Cache::put('kkm-global', 99, 300);

            app(UserBulkGeneratorService::class)->generate((int) $tenant->id, $admin->id);

            $this->assertGreaterThan(1, (int) Cache::get($verKey, 1));
            $this->assertFalse(Cache::has('kkm-global'));
        });
    }
}
