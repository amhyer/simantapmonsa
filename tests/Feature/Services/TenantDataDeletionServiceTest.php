<?php

namespace Tests\Feature\Services;

use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\PembelajaranMendalam\SupervisiPm;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SuperAdmin\TenantDataDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantDataDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private TenantDataDeletionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TenantDataDeletionService::class);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_delete_tenant_data_menghapus_seluruh_data_tenant_target_tanpa_menyentuh_tenant_lain(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Target Hapus',
            'subdomain' => 'sdn-target-hapus',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tetap Aman',
            'subdomain' => 'sdn-tetap-aman',
            'aktif' => true,
        ]);

        TenantContext::set($tenantA->id);
        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $siswaA = Siswa::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'nis' => '10001',
            'nama_peserta_didik' => 'Siswa A',
            'jenis_kelamin' => 'L',
            'kelas' => '5A',
            'aktif' => true,
        ]);
        MataPelajaran::create(['tenant_id' => $tenantA->id, 'nama' => 'Matematika A', 'kode' => 'MTKA', 'aktif' => true]);
        SekolahSettings::create(['tenant_id' => $tenantA->id, 'guru_id' => $guruA->id, 'nama_sekolah' => 'SDN Target Hapus']);
        NilaiErapot::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'siswa_id' => $siswaA->id,
            'mata_pelajaran' => 'Matematika A',
            'kelas' => '5A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 88,
        ]);

        TenantContext::set($tenantB->id);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);
        $siswaB = Siswa::create([
            'tenant_id' => $tenantB->id,
            'guru_id' => $guruB->id,
            'nis' => '20001',
            'nama_peserta_didik' => 'Siswa B',
            'jenis_kelamin' => 'P',
            'kelas' => '5B',
            'aktif' => true,
        ]);
        MataPelajaran::create(['tenant_id' => $tenantB->id, 'nama' => 'Matematika B', 'kode' => 'MTKB', 'aktif' => true]);
        SekolahSettings::create(['tenant_id' => $tenantB->id, 'guru_id' => $guruB->id, 'nama_sekolah' => 'SDN Tetap Aman']);
        NilaiErapot::create([
            'tenant_id' => $tenantB->id,
            'guru_id' => $guruB->id,
            'siswa_id' => $siswaB->id,
            'mata_pelajaran' => 'Matematika B',
            'kelas' => '5B',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 92,
        ]);

        TenantContext::clear();

        $this->service->deleteTenantData($tenantA);

        // Tenant A dan seluruh turunannya terhapus tuntas
        $this->assertDatabaseMissing('tenants', ['id' => $tenantA->id]);
        $this->assertSame(0, DB::table('users')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(0, DB::table('siswa')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(0, DB::table('mata_pelajaran')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(0, DB::table('sekolah_settings')->where('tenant_id', $tenantA->id)->count());
        $this->assertSame(0, DB::table('nilai_erapor')->where('tenant_id', $tenantA->id)->count());

        // Tenant B 100% utuh
        $this->assertDatabaseHas('tenants', ['id' => $tenantB->id]);
        $this->assertSame(1, DB::table('users')->where('tenant_id', $tenantB->id)->count());
        $this->assertSame(1, DB::table('siswa')->where('tenant_id', $tenantB->id)->count());
        $this->assertSame(1, DB::table('mata_pelajaran')->where('tenant_id', $tenantB->id)->count());
        $this->assertSame(1, DB::table('sekolah_settings')->where('tenant_id', $tenantB->id)->count());
        $this->assertSame(1, DB::table('nilai_erapor')->where('tenant_id', $tenantB->id)->count());
    }

    public function test_detach_and_delete_user_dependents_mengosongkan_referensi_nullable_dengan_aman(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Detach',
            'subdomain' => 'sdn-uji-detach',
            'aktif' => true,
        ]);
        TenantContext::set($tenant->id);

        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $kepsek = User::factory()->kepsek()->create(['tenant_id' => $tenant->id]);

        $siswa = Siswa::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'nis' => '30001',
            'nama_peserta_didik' => 'Siswa Detach',
            'jenis_kelamin' => 'L',
            'kelas' => '4A',
            'aktif' => true,
        ]);
        $settings = SekolahSettings::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'nama_sekolah' => 'SDN Uji Detach',
        ]);
        $supervisi = SupervisiPm::forceCreate([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'kepsek_id' => $kepsek->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 1,
            'status' => 'diajukan',
        ]);

        // Array kosong tidak melakukan perubahan apa pun
        $this->service->detachAndDeleteUserDependents([]);
        $this->assertSame($guru->id, $siswa->fresh()->guru_id);

        // Detach kepsek & guru
        $this->service->detachAndDeleteUserDependents([$kepsek->id]);
        $this->assertNull($supervisi->fresh()->kepsek_id);
        $this->assertSame($guru->id, $siswa->fresh()->guru_id);

        $this->service->detachAndDeleteUserDependents([$guru->id]);
        $this->assertNull($siswa->fresh()->guru_id);
        $this->assertNull($settings->fresh()->guru_id);
    }
}
