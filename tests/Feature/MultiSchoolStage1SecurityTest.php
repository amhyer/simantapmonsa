<?php

namespace Tests\Feature;

use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\StatusKerjaAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiSchoolStage1SecurityTest extends TestCase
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
        ]);
    }

    public function test_erapor_dashboard_hanya_menghitung_pengguna_sekolah_aktif(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('70000001', 'SDN Alpha', 'sdn-alpha-s1');
        $tenantB = $this->createTenant('70000002', 'SDN Beta', 'sdn-beta-s1');

        $adminA = User::factory()->admin()->create([
            'tenant_id' => $tenantA->id,
            'terakhir_masuk' => now(),
        ]);
        User::factory()->guru()->create([
            'tenant_id' => $tenantA->id,
            'terakhir_masuk' => now(),
        ]);

        // 5 pengguna aktif & online di Sekolah B tidak boleh bocor ke angka Sekolah A
        User::factory()->count(5)->guru()->create([
            'tenant_id' => $tenantB->id,
            'terakhir_masuk' => now(),
        ]);

        SekolahSettings::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $adminA->id,
            'nama_sekolah' => 'SDN Alpha',
            'npsn' => '70000001',
        ]);

        $response = $this->actingAs($adminA)->get(route('admin.erapor.dashboard'));

        $response->assertOk();
        $response->assertViewHas('totalPengguna', 2);
        $response->assertViewHas('onlineCount', 2);
    }

    public function test_status_kerja_admin_tidak_tercentang_oleh_guru_dan_siswa_sekolah_lain(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('70000003', 'SDN Baru', 'sdn-baru-s1');
        $tenantB = $this->createTenant('70000004', 'SDN Lama', 'sdn-lama-s1');

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        User::factory()->guru()->create(['tenant_id' => $tenantB->id]);
        User::factory()->siswa()->create(['tenant_id' => $tenantB->id]);

        $this->actingAs($adminA);

        $statusA = TenantContext::run($tenantA->id, fn (): array => app(StatusKerjaAdminService::class)->build());
        $byLabel = collect($statusA['items'])->keyBy('label');

        $this->assertTrue($byLabel->get('Menambah Data Administrator')['done']);
        $this->assertFalse($byLabel->get('Generate User Guru dan Siswa')['done']);
    }

    public function test_update_foto_siswa_tidak_menghapus_cache_foto_user_sekolah_lain_dengan_nis_sama(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('70000005', 'SDN Cache A', 'sdn-cache-a');
        $tenantB = $this->createTenant('70000006', 'SDN Cache B', 'sdn-cache-b');

        $userA = User::factory()->siswa()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => '20260001',
        ]);
        $userB = User::factory()->siswa()->create([
            'tenant_id' => $tenantB->id,
            'nama_pengguna' => '20260001',
        ]);

        $siswaA = TenantContext::run($tenantA->id, fn () => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nis' => '20260001',
            'nama_peserta_didik' => 'Siswa A',
            'kelas' => '4A',
            'jenis_kelamin' => 'L',
        ]));

        Cache::put('layout-foto-v2-'.$userA->id, 'foto-a-lama', 300);
        Cache::put('layout-foto-v2-'.$userB->id, 'foto-b-tetap', 300);

        TenantContext::run($tenantA->id, function () use ($siswaA): void {
            $siswaA->update(['foto' => 'foto-siswa/baru-a.jpg']);
        });

        $this->assertNull(Cache::get('layout-foto-v2-'.$userA->id));
        $this->assertSame('foto-b-tetap', Cache::get('layout-foto-v2-'.$userB->id));
    }

    public function test_identify_tenant_mengabaikan_header_eksplisit_saat_allow_tenant_headers_false(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'simantap.allow_tenant_headers' => false,
            'app.url' => 'https://simantap.sch.id',
        ]);

        $this->createTenant('70000007', 'SMP Negeri Rahasia', 'smp-rahasia', 'cbt.smprahasia.sch.id');

        // Header X-Tenant-Subdomain maupun X-Tenant-Domain dari klien publik harus diabaikan
        $this->withHeaders(['X-Tenant-Subdomain' => 'smp-rahasia'])
            ->get('https://simantap.sch.id/login')
            ->assertOk()
            ->assertDontSee('SMP Negeri Rahasia');

        $this->withHeaders(['X-Tenant-Domain' => 'cbt.smprahasia.sch.id'])
            ->get('https://simantap.sch.id/login')
            ->assertOk()
            ->assertDontSee('SMP Negeri Rahasia');

        // Subdomain tidak ada lewat header tidak boleh membocorkan status 404 (anti-enumerasi)
        $this->withHeaders(['X-Tenant-Subdomain' => 'tidak-terdaftar'])
            ->get('https://simantap.sch.id/login')
            ->assertOk();

        // Host subdomain asli tetap teridentifikasi dengan benar
        $this->get('https://smp-rahasia.simantap.sch.id/login')
            ->assertOk()
            ->assertSee('SMP Negeri Rahasia');
    }
}
