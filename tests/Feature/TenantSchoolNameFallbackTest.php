<?php

namespace Tests\Feature;

use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi audit P1-3 (withoutGlobalScopes): fallback nama sekolah pada
 * tandaTanganStore Pengawas & Kepsek tidak boleh mengambil nama sekolah
 * milik tenant lain saat nama tenant aktif kosong.
 */
class TenantSchoolNameFallbackTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    /** @return array{0: Tenant, 1: Tenant} */
    private function buatTenantKosongDanTetangga(): array
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => '', // kosong -> memicu rantai fallback
            'npsn' => '11111111',
            'subdomain' => 'sdn-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tetangga',
            'npsn' => '22222222',
            'subdomain' => 'sdn-b',
            'aktif' => true,
        ]);
        SekolahSettings::create([
            'tenant_id' => $tenantB->id,
            'nama_sekolah' => 'SEKOLAH MILIK TENANT B',
        ]);

        return [$tenantA, $tenantB];
    }

    public function test_ttd_pengawas_tidak_mengambil_nama_sekolah_tenant_lain(): void
    {
        [$tenantA] = $this->buatTenantKosongDanTetangga();
        $pengawas = User::factory()->pengawas()->create(['tenant_id' => $tenantA->id]);

        TenantContext::set($tenantA->id);
        $this->actingAs($pengawas)->post(route('pengawas.ttd.store'), [
            'nama_pengawas' => 'Pengawas Uji',
        ])->assertRedirect();

        $nama = SekolahSettings::withoutGlobalScopes()->where('tenant_id', $tenantA->id)->value('nama_sekolah');
        $this->assertNotNull($nama, 'Baris sekolah tenant A seharusnya dibuat.');
        $this->assertNotSame('SEKOLAH MILIK TENANT B', $nama, 'Nama sekolah tenant lain bocor ke tenant A.');
    }

    public function test_ttd_kepsek_tidak_mengambil_nama_sekolah_tenant_lain(): void
    {
        [$tenantA] = $this->buatTenantKosongDanTetangga();
        $kepsek = User::factory()->kepsek()->create(['tenant_id' => $tenantA->id]);

        TenantContext::set($tenantA->id);
        $this->actingAs($kepsek)->post(route('kepsek.ttd.store'), [])->assertRedirect();

        $nama = SekolahSettings::withoutGlobalScopes()->where('tenant_id', $tenantA->id)->value('nama_sekolah');
        $this->assertNotNull($nama, 'Baris sekolah tenant A seharusnya dibuat.');
        $this->assertNotSame('SEKOLAH MILIK TENANT B', $nama, 'Nama sekolah tenant lain bocor ke tenant A.');
    }
}
