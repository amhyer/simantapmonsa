<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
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

    #[Group('tenant-leak-known')]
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
}
