<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantIndividualDestroyGuardTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $npsn, string $subdomain, array $atribut = []): Tenant
    {
        return Tenant::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => 'SDN Guard '.$npsn,
            'subdomain' => $subdomain,
            'aktif' => true,
        ], $atribut));
    }

    public function test_tenant_pending_dan_rejected_tidak_dapat_dihapus_permanen(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $pending = $this->buatTenant('81000001', 'guard-pending', [
            'aktif' => false,
            'meta' => ['approval_status' => 'pending'],
        ]);
        $rejected = $this->buatTenant('81000002', 'guard-rejected', [
            'aktif' => false,
            'meta' => ['approval_status' => 'rejected'],
        ]);

        foreach ([$pending, $rejected] as $tenant) {
            $this->actingAs($superAdmin)
                ->delete(route('superadmin.tenants.destroy', $tenant->uuid), ['force' => true, 'confirm' => '1'])
                ->assertRedirect(route('superadmin.tenants.index'))
                ->assertSessionHas('error');

            $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
        }
    }

    public function test_tenant_nonaktif_manual_wajib_force_dan_tidak_dihapus_tanpa_itu(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $nonaktif = $this->buatTenant('81000003', 'guard-nonaktif', [
            'aktif' => false,
            'meta' => ['approval_status' => 'approved'],
            'tgl_kedaluwarsa' => now()->addMonth()->toDateString(),
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('superadmin.tenants.destroy', $nonaktif->uuid))
            ->assertRedirect(route('superadmin.tenants.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('tenants', ['id' => $nonaktif->id]);

        $this->actingAs($superAdmin)
            ->delete(route('superadmin.tenants.destroy', $nonaktif->uuid), ['force' => true])
            ->assertRedirect(route('superadmin.tenants.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('tenants', ['id' => $nonaktif->id]);
    }

    public function test_tenant_aktif_kedaluwarsa_wajib_force_dan_tidak_dihapus_tanpa_itu(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $expired = $this->buatTenant('81000004', 'guard-expired', [
            'aktif' => true,
            'meta' => ['approval_status' => 'approved'],
            'tgl_kedaluwarsa' => now()->subDays(3)->toDateString(),
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('superadmin.tenants.destroy', $expired->uuid))
            ->assertRedirect(route('superadmin.tenants.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('tenants', ['id' => $expired->id]);

        $this->actingAs($superAdmin)
            ->delete(route('superadmin.tenants.destroy', $expired->uuid), ['confirm' => '1'])
            ->assertRedirect(route('superadmin.tenants.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('tenants', ['id' => $expired->id]);
    }
}
