<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Presensi\IdentityCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class PendingBacklogRemediationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_enam_rute_ekspor_pm_guru_menggunakan_default_tingkat_dan_fase_sesuai_scope_guru(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Scope Uji',
            'subdomain' => 'sdn-scope-uji',
            'aktif' => true,
            'meta' => ['jenjang' => 'SD'],
        ]);
        TenantContext::set($tenant->id);

        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $semester = Semester::create([
            'tenant_id' => $tenant->id,
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        Rombel::create([
            'tenant_id' => $tenant->id,
            'dapodik_id' => 'RB-3A',
            'semester_id' => $semester->id,
            'nama_rombel' => 'Kelas 3A',
            'tingkat' => '3',
            'guru_id' => $guru->id,
            'wali_kelas_id' => $guru->id,
        ]);

        MataPelajaran::create([
            'tenant_id' => $tenant->id,
            'nama' => 'Matematika',
            'kode' => 'MTK',
            'aktif' => true,
        ]);

        $routes = [
            'guru.pm.atp.pdf',
            'guru.pm.kktp.excel',
            'guru.pm.kktp.pdf',
            'guru.pm.prota.pdf',
            'guru.pm.prosem.pdf',
            'guru.pm.bundel.pdf',
        ];

        foreach ($routes as $routeName) {
            $this->actingAs($guru)
                ->get(route($routeName))
                ->assertOk();
        }

        // Akses eksplisit ke tingkat/fase di luar kelas ampu tetap harus ditolak 403.
        $this->actingAs($guru)->get(route('guru.pm.prota.pdf', ['tingkat' => 1]))->assertForbidden();
        $this->actingAs($guru)->get(route('guru.pm.atp.pdf', ['fase' => 'A']))->assertForbidden();
    }

    public function test_mobile_bottom_nav_tidak_merender_tautan_href_pagar_untuk_tombol_menu(): void
    {
        $guru = User::factory()->guru()->create();
        $this->actingAs($guru);

        $html = view('components.mobile-bottom-nav')->render();

        $this->assertStringNotContainsString('href="#"', $html);
        $this->assertStringContainsString('<button type="button"', $html);
        $this->assertStringContainsString('toggleSidebar()', $html);
    }

    public function test_tenant_create_menolak_mode_satu_sekolah_tanpa_force_dan_berhasil_dengan_force(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);

        $exitWithoutForce = Artisan::call('tenant:create', [
            '--npsn' => '40399901',
            '--nama' => 'SDN Uji Guard',
            '--subdomain' => 'sdn-uji-guard',
            '--jenjang' => 'SD',
            '--admin-user' => 'admin_guard',
            '--admin-nama' => 'Admin Guard',
            '--admin-email' => 'admin-guard@example.test',
            '--admin-pass' => 'Password123!',
            '--no-interaction' => true,
        ]);

        $this->assertNotSame(0, $exitWithoutForce);
        $this->assertDatabaseMissing('tenants', ['npsn' => '40399901']);

        $exitWithForce = Artisan::call('tenant:create', [
            '--npsn' => '40399901',
            '--nama' => 'SDN Uji Guard',
            '--subdomain' => 'sdn-uji-guard',
            '--jenjang' => 'SD',
            '--admin-user' => 'admin_guard',
            '--admin-nama' => 'Admin Guard',
            '--admin-email' => 'admin-guard@example.test',
            '--admin-pass' => 'Password123!',
            '--force' => true,
            '--no-interaction' => true,
        ]);

        $this->assertSame(0, $exitWithForce);
        $this->assertDatabaseHas('tenants', ['npsn' => '40399901']);
    }

    public function test_identity_card_svg_qr_cache_menghormati_ttl_86400_detik_via_carbon(): void
    {
        $service = app(IdentityCardService::class);
        $payload = 'SIMANTAP-TTL-CHECK-001';
        $cacheKey = 'simantap_qr_svg:single:'.md5($payload.':156');

        Cache::forget($cacheKey);
        $svg = $service->svgQr($payload, 156);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertTrue(Cache::has($cacheKey));

        // 1 jam sebelum kedaluwarsa -> cache masih aktif
        $this->travel(82800)->seconds();
        $this->assertTrue(Cache::has($cacheKey));

        // Melewati TTL 86400 detik -> entri cache harus kedaluwarsa dan ter-generate ulang
        $this->travel(3605)->seconds();
        $this->assertFalse(Cache::has($cacheKey));

        $regenerated = $service->svgQr($payload, 156);
        $this->assertSame($svg, $regenerated);
        $this->assertTrue(Cache::has($cacheKey));
    }
}
