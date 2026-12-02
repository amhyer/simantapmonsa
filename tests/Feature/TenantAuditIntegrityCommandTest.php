<?php

namespace Tests\Feature;

use App\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class TenantAuditIntegrityCommandTest extends TestCase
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

    public function test_audit_integrity_lulus_saat_semua_relasi_bersih(): void
    {
        $exit = Artisan::call('tenant:audit-integrity', ['--json' => true]);
        $this->assertSame(0, $exit);

        $payload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($payload['read_only']);
        $this->assertSame(2, $payload['total_tenants_checked']);
        $this->assertSame(0, $payload['total_mismatches']);
    }

    public function test_audit_integrity_mendeteksi_tautan_lintas_tenant_tanpa_mengubah_data(): void
    {
        // Simulasikan korupsi historis: siswa Tenant B tertaut ke rombel dan guru Tenant A.
        DB::table('siswa')
            ->where('id', $this->tenantB['siswa']->id)
            ->update([
                'rombel_id' => $this->tenantA['rombel']->id,
                'guru_id' => $this->tenantA['guru']->id,
            ]);

        $exit = Artisan::call('tenant:audit-integrity', [
            '--tenant' => (string) $this->tenantB['tenant']->id,
            '--json' => true,
        ]);
        $this->assertSame(1, $exit);

        $payload = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $payload['total_tenants_checked']);
        $this->assertSame(2, $payload['total_mismatches']);

        $relations = array_column($payload['by_tenant'][0]['relations'], 'relation');
        $this->assertContains('siswa.rombel_id -> rombel.id', $relations);
        $this->assertContains('siswa.guru_id -> users.id', $relations);

        // Pastikan command benar-benar READ-ONLY (tidak memodifikasi baris di DB).
        $siswaBFresh = Siswa::withoutGlobalScopes()->find($this->tenantB['siswa']->id);
        $this->assertSame($this->tenantA['rombel']->id, $siswaBFresh->rombel_id);
        $this->assertSame($this->tenantA['guru']->id, $siswaBFresh->guru_id);
    }
}
