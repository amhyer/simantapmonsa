<?php

namespace Tests\Feature;

use App\Mail\SchoolRegistrationStatusMail;
use App\Mail\SchoolRegistrationVerificationMail;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Platform\PlatformSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiSchoolStage4BrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        Cache::flush();
        parent::tearDown();
    }

    public function test_platform_brand_name_menormalkan_simantap_monsa_di_mode_multi_sekolah_dan_hormati_platform_setting(): void
    {
        config([
            'app.name' => 'SIMANTAP_MONSA',
            'simantap.multi_tenant_enabled' => true,
        ]);

        $this->assertSame('SIMANTAP', platformBrandName());

        PlatformSettingService::savePlainMany(['platform_name' => 'SIMANTAP Nusantara']);
        $this->assertSame('SIMANTAP Nusantara', platformBrandName());

        PlatformSetting::query()->where('kunci', 'platform_name')->delete();
        Cache::forget(PlatformSettingService::CACHE_KEY);

        config(['simantap.multi_tenant_enabled' => false]);
        $this->assertSame('SIMANTAP_MONSA', platformBrandName());
    }

    public function test_email_pendaftaran_dan_status_sekolah_memakai_merek_platform_dinamis(): void
    {
        config([
            'app.name' => 'SIMANTAP_MONSA',
            'simantap.multi_tenant_enabled' => true,
        ]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '73000001',
            'nama_sekolah' => 'SMA Negeri 1 Nusantara',
            'subdomain' => 'sman1nusantara',
            'aktif' => true,
        ]);

        $verifyHtml = (new SchoolRegistrationVerificationMail(
            $tenant,
            'Operator SMA',
            'https://simantap.sch.id/verify/demo',
            true
        ))->render();

        $approvedHtml = (new SchoolRegistrationStatusMail($tenant, 'approved'))->render();

        $this->assertStringContainsString('SIMANTAP', $verifyHtml);
        $this->assertStringNotContainsString('SIMANTAP_MONSA', $verifyHtml);
        $this->assertStringContainsString('SIMANTAP', $approvedHtml);
        $this->assertStringNotContainsString('SIMANTAP_MONSA', $approvedHtml);
    }

    public function test_landing_dan_halaman_dapodik_tidak_menampilkan_branding_sekolah_tunggal_saat_multi_sekolah(): void
    {
        config([
            'app.name' => 'SIMANTAP_MONSA',
            'simantap.multi_tenant_enabled' => true,
        ]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '73000002',
            'nama_sekolah' => 'SMP Negeri 5 Harapan',
            'subdomain' => 'smpn5harapan',
            'aktif' => true,
        ]);
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

        $landing = $this->get(route('landing'));
        $landing->assertOk();
        $landing->assertSee('SIMANTAP');
        $landing->assertDontSee('SIMANTAP_MONSA');

        $login = $this->get(route('login'));
        $login->assertOk();
        $login->assertDontSee('SIMANTAP_MONSA');

        $register = $this->get(route('sekolah.register'));
        $register->assertOk();
        $register->assertDontSee('SIMANTAP_MONSA');

        $dapodik = $this->actingAs($admin)->get(route('admin.dapodik.index'));
        $dapodik->assertOk();
        $dapodik->assertDontSee('SIMANTAP MONSA');
        $dapodik->assertDontSee('SIMANTAP_MONSA');
    }
}
