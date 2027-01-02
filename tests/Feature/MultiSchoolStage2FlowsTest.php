<?php

namespace Tests\Feature;

use App\Mail\SchoolRegistrationStatusMail;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\MesinPresensi\AttendanceDatabaseReader;
use App\Services\MesinPresensi\PresensiMesinKaryawanService;
use App\Services\MesinPresensi\PresensiMesinPullService;
use App\Services\Navigation\CommandPaletteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class MultiSchoolStage2FlowsTest extends TestCase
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

    private function createTenant(string $npsn, string $name, string $subdomain, ?string $customDomain = null): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => $name,
            'subdomain' => $subdomain,
            'domain_kustom' => $customDomain,
            'aktif' => true,
            'meta' => $customDomain ? [
                'domain_kustom_verified_at' => now()->toIso8601String(),
                'domain_kustom_dns_domain' => $customDomain,
            ] : null,
        ]);
    }

    public function test_tenant_portal_url_memakai_custom_domain_atau_subdomain_saat_multi_tenant(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'app.url' => 'https://app.simantap.sch.id',
        ]);

        $tenantSub = $this->createTenant('71000001', 'SDN Subdomain', 'sdnsub01');
        $tenantCustom = $this->createTenant('71000002', 'SMP Kustom', 'smpkustom', 'portal.smpkustom.sch.id');

        $this->assertSame('https://sdnsub01.simantap.sch.id/login', $tenantSub->portalUrl('/login'));
        $this->assertSame('https://portal.smpkustom.sch.id/login', $tenantCustom->portalUrl('/login'));

        $mail = new SchoolRegistrationStatusMail($tenantSub, 'approved');
        $rendered = $mail->render();
        $this->assertStringContainsString('https://sdnsub01.simantap.sch.id/login', $rendered);
    }

    public function test_pendaftaran_sekolah_tidak_auto_login_meski_session_domain_wildcard_aktif(): void
    {
        Mail::fake();

        config([
            'simantap.multi_tenant_enabled' => true,
            'app.url' => 'https://simantap.sch.id',
            'session.domain' => '.simantap.sch.id',
        ]);

        $response = $this->post('https://simantap.sch.id/daftar-sekolah', [
            'nama_sekolah' => 'SDN Nusantara 01',
            'npsn' => '71000003',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepsek Nusantara',
            'subdomain' => 'sdn-nusantara-01',
            'nama_lengkap' => 'Operator Nusantara',
            'nama_pengguna' => 'op_nusantara01',
            'email' => 'op@nusantara01.sch.id',
            'kata_sandi' => 'SandiKuat123!@#',
            'kata_sandi_confirmation' => 'SandiKuat123!@#',
            'setuju_syarat' => true,
        ]);

        $tenant = Tenant::where('npsn', '71000003')->firstOrFail();
        $response->assertRedirect('https://simantap.sch.id/daftar-sekolah/status/'.$tenant->uuid);
        $this->assertGuest();
        $this->assertFalse($tenant->aktif);
        $this->assertTrue($tenant->isPendingApproval());
    }

    public function test_kepsek_multi_sekolah_melihat_menu_peta_kelas_dan_hasil_belajar(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenant = $this->createTenant('71000004', 'SDN Kepsek Aktif', 'sdn-kepsek-aktif');
        $kepsek = User::factory()->kepsek()->create(['tenant_id' => $tenant->id]);

        $response = $this->actingAs($kepsek)->get(route('kepsek.dashboard'));
        $response->assertOk();
        $response->assertSee(route('kepsek.peta-kelas.index'));
        $response->assertSee(route('kepsek.hasil-belajar.index'));
        $response->assertDontSee('Peta Kelas dan Hasil Belajar sementara dinonaktifkan');

        $paletteRoutes = TenantContext::run($tenant->id, function () use ($kepsek): array {
            $items = app(CommandPaletteService::class)->itemsFor($kepsek);

            return array_column($items, 'url');
        });

        $this->assertContains(route('kepsek.peta-kelas.index'), $paletteRoutes);
        $this->assertContains(route('kepsek.hasil-belajar.index'), $paletteRoutes);
    }

    public function test_resolve_unique_username_mesin_presensi_terisolasi_per_tenant(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('71000005', 'SDN Mesin A', 'sdn-mesin-a');
        $tenantB = $this->createTenant('71000006', 'SDN Mesin B', 'sdn-mesin-b');

        User::factory()->guru()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => '198001012005011001',
        ]);

        $service = app(PresensiMesinKaryawanService::class);
        $method = new ReflectionMethod($service, 'resolveUniqueUsername');
        $method->setAccessible(true);

        // Di Sekolah A sudah dipakai -> harus dapat akhiran .1
        $usernameA = TenantContext::run($tenantA->id, fn (): string => $method->invoke($service, '198001012005011001'));
        $this->assertSame('198001012005011001.1', $usernameA);

        // Di Sekolah B belum dipakai -> harus tetap memakai username asli tanpa akhiran
        $usernameB = TenantContext::run($tenantB->id, fn (): string => $method->invoke($service, '198001012005011001'));
        $this->assertSame('198001012005011001', $usernameB);
    }

    public function test_presensi_mesin_sync_command_menyimpan_cache_terakhir_per_tenant(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('71000007', 'SDN Sync A', 'sdn-sync-a');
        $tenantB = $this->createTenant('71000008', 'SDN Sync B', 'sdn-sync-b');

        $readerMock = Mockery::mock(AttendanceDatabaseReader::class);
        $readerMock->shouldReceive('baca')->once()->andReturn([]);
        $this->app->instance(AttendanceDatabaseReader::class, $readerMock);

        $exitCode = Artisan::call('presensi:mesin-sync', [
            '--tenant' => (string) $tenantA->id,
            '--dari' => now()->toDateString(),
            '--sampai' => now()->toDateString(),
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertNotNull(Cache::get(PresensiMesinPullService::kunciSinkronTerakhir($tenantA->id)));
        $this->assertNull(Cache::get(PresensiMesinPullService::kunciSinkronTerakhir($tenantB->id)));
        $this->assertNull(Cache::get(PresensiMesinPullService::KUNCI_SINKRON_TERAKHIR));
    }
}
