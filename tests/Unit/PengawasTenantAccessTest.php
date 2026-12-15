<?php

namespace Tests\Unit;

use App\Services\Tenant\PengawasTenantAccess;
use PHPUnit\Framework\TestCase;

class PengawasTenantAccessTest extends TestCase
{
    private function pengawas(?int $tenantId, array $terhubungDengan = []): object
    {
        return (object) [
            'tenant_id' => $tenantId,
            'terhubung_dengan' => $terhubungDengan,
        ];
    }

    public function test_sekolah_asal_dan_binaan_digabung_tanpa_duplikat(): void
    {
        $ids = PengawasTenantAccess::allowedTenantIds($this->pengawas(1, [2, '3', 2, null, 'bukan-angka']));

        $this->assertSame([1, 2, 3], $ids);
    }

    public function test_pengawas_tanpa_sekolah_tidak_punya_akses(): void
    {
        $pengawas = $this->pengawas(null);

        $this->assertSame([], PengawasTenantAccess::allowedTenantIds($pengawas));
        $this->assertTrue(PengawasTenantAccess::hasNoTenant($pengawas));
        $this->assertFalse(PengawasTenantAccess::allowsTenant($pengawas, 1));
    }

    public function test_akses_hanya_untuk_sekolah_yang_terdaftar(): void
    {
        $pengawas = $this->pengawas(1, [2]);

        $this->assertTrue(PengawasTenantAccess::allowsTenant($pengawas, 1));
        $this->assertTrue(PengawasTenantAccess::allowsTenant($pengawas, 2));
        $this->assertFalse(PengawasTenantAccess::allowsTenant($pengawas, 99));
        $this->assertFalse(PengawasTenantAccess::allowsTenant($pengawas, null));
    }

    public function test_sekolah_binaan_pada_sesi_harus_tetap_diizinkan(): void
    {
        $pengawas = $this->pengawas(1, [2]);

        $this->assertSame(2, PengawasTenantAccess::activeTenantId($pengawas, 2));
        $this->assertSame(2, PengawasTenantAccess::activeTenantId($pengawas, '2'));
        $this->assertNull(PengawasTenantAccess::activeTenantId($pengawas, 99));
        $this->assertNull(PengawasTenantAccess::activeTenantId($pengawas, null));
        $this->assertNull(PengawasTenantAccess::activeTenantId($pengawas, 'abc'));
    }

    public function test_terhubung_dengan_bukan_array_diabaikan(): void
    {
        $pengawas = (object) ['tenant_id' => 4, 'terhubung_dengan' => '5'];

        $this->assertSame([4], PengawasTenantAccess::allowedTenantIds($pengawas));
    }
}
