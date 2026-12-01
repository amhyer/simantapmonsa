<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class DapodikReconcileRombelTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_reconcile_rombel_tanpa_opsi_tenant_tidak_menautkan_siswa_ke_rombel_atau_guru_tenant_lain(): void
    {
        // Buat dua rombel dengan nama_rombel dan semester_id YANG SAMA di Tenant A dan Tenant B
        // (simulasi skenario semester_id sama/null saat migrasi atau data lama).
        $sharedSemesterId = $this->tenantA['semester']->id;

        TenantContext::set($this->tenantA['tenant']->id);
        $rombelA = Rombel::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'dapodik_id' => 'RB-SAME-A',
            'semester_id' => $sharedSemesterId,
            'nama_rombel' => 'Kelas Kembar 5A',
            'tingkat' => '5',
            'guru_id' => $this->tenantA['guru']->id,
            'wali_kelas_id' => $this->tenantA['guru']->id,
        ]);

        $siswaA = Siswa::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'guru_id' => null,
            'rombel_id' => null,
            'semester_id' => $sharedSemesterId,
            'nis' => 'REC-A-001',
            'nama_peserta_didik' => 'Siswa Rekon A',
            'kelas' => 'Kelas Kembar 5A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        TenantContext::set($this->tenantB['tenant']->id);
        $rombelB = Rombel::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'dapodik_id' => 'RB-SAME-B',
            'semester_id' => $sharedSemesterId,
            'nama_rombel' => 'Kelas Kembar 5A',
            'tingkat' => '5',
            'guru_id' => $this->tenantB['guru']->id,
            'wali_kelas_id' => $this->tenantB['guru']->id,
        ]);

        $siswaB = Siswa::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => null,
            'rombel_id' => null,
            'semester_id' => $sharedSemesterId,
            'nis' => 'REC-B-001',
            'nama_peserta_didik' => 'Siswa Rekon B',
            'kelas' => 'Kelas Kembar 5A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        TenantContext::clear();

        $exitCode = Artisan::call('dapodik:reconcile-rombel');
        $this->assertSame(0, $exitCode);

        $siswaAFresh = Siswa::withoutGlobalScopes()->find($siswaA->id);
        $siswaBFresh = Siswa::withoutGlobalScopes()->find($siswaB->id);

        // Tegaskan siswa A tertaut ke rombel/guru A (tidak pernah ke B)
        $this->assertSame($rombelA->id, $siswaAFresh->rombel_id);
        $this->assertSame($this->tenantA['guru']->id, $siswaAFresh->guru_id);
        $this->assertNotSame($rombelB->id, $siswaAFresh->rombel_id);

        // Tegaskan siswa B tertaut ke rombel/guru B (tidak pernah ke A)
        $this->assertSame($rombelB->id, $siswaBFresh->rombel_id);
        $this->assertSame($this->tenantB['guru']->id, $siswaBFresh->guru_id);
        $this->assertNotSame($rombelA->id, $siswaBFresh->rombel_id);
    }

    public function test_reconcile_rombel_dengan_opsi_tenant_hanya_memproses_tenant_terpilih(): void
    {
        $sharedSemesterId = $this->tenantA['semester']->id;

        TenantContext::set($this->tenantA['tenant']->id);
        $rombelA = Rombel::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'dapodik_id' => 'RB-OPT-A',
            'semester_id' => $sharedSemesterId,
            'nama_rombel' => 'Kelas Opsi 4A',
            'tingkat' => '4',
            'guru_id' => $this->tenantA['guru']->id,
            'wali_kelas_id' => $this->tenantA['guru']->id,
        ]);
        $siswaA = Siswa::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'guru_id' => null,
            'rombel_id' => null,
            'semester_id' => $sharedSemesterId,
            'nis' => 'OPT-A-001',
            'nama_peserta_didik' => 'Siswa Opsi A',
            'kelas' => 'Kelas Opsi 4A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        TenantContext::set($this->tenantB['tenant']->id);
        Rombel::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'dapodik_id' => 'RB-OPT-B',
            'semester_id' => $sharedSemesterId,
            'nama_rombel' => 'Kelas Opsi 4A',
            'tingkat' => '4',
            'guru_id' => $this->tenantB['guru']->id,
            'wali_kelas_id' => $this->tenantB['guru']->id,
        ]);
        $siswaB = Siswa::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => null,
            'rombel_id' => null,
            'semester_id' => $sharedSemesterId,
            'nis' => 'OPT-B-001',
            'nama_peserta_didik' => 'Siswa Opsi B',
            'kelas' => 'Kelas Opsi 4A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        TenantContext::clear();

        $exitCode = Artisan::call('dapodik:reconcile-rombel', [
            '--tenant' => (string) $this->tenantA['tenant']->id,
        ]);
        $this->assertSame(0, $exitCode);

        $this->assertSame($rombelA->id, Siswa::withoutGlobalScopes()->find($siswaA->id)->rombel_id);
        $this->assertNull(Siswa::withoutGlobalScopes()->find($siswaB->id)->rombel_id);
    }
}
