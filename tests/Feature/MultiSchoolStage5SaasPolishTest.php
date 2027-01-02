<?php

namespace Tests\Feature;

use App\Jobs\SyncGoogleSheetBatchJob;
use App\Jobs\SyncGoogleSheetJob;
use App\Models\Semester;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\Platform\PlatformSettingService;
use App\Services\SemesterAktifService;
use App\Services\Tenant\CustomDomainDnsVerifier;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiSchoolStage5SaasPolishTest extends TestCase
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

    public function test_superadmin_dapat_menyimpan_nama_platform_dan_masa_tenggang_langganan(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $superAdmin = User::factory()->superAdmin()->create();

        $res = $this->actingAs($superAdmin)->put(route('superadmin.settings.update'), [
            'platform_name' => 'SIMANTAP Cloud Daerah',
            'maintenance_banner_active' => '0',
            'maintenance_banner_level' => 'info',
            'maintenance_banner_message' => '',
            'billing_instansi' => 'Dinas Pendidikan',
            'billing_npwp' => '01.234.567.8-901.000',
            'billing_bank_nama' => 'Bank Daerah',
            'billing_bank_rekening' => '1234567890',
            'billing_bank_atas_nama' => 'Bendahara Platform',
            'billing_kontak_wa' => '081234567890',
            'default_kuota_siswa' => 600,
            'default_kuota_storage_mb' => 2048,
            'default_kuota_ai_harian' => 60,
            'default_trial_days' => 30,
            'subscription_grace_days' => 7,
        ]);

        $res->assertSessionHas('success');
        $this->assertSame('SIMANTAP Cloud Daerah', platformBrandName());
        $this->assertSame(7, PlatformSettingService::subscriptionGraceDays());

        // Reset ke 0 juga harus tersimpan dengan benar
        $this->actingAs($superAdmin)->put(route('superadmin.settings.update'), [
            'platform_name' => 'SIMANTAP Cloud Daerah',
            'maintenance_banner_active' => '0',
            'maintenance_banner_level' => 'info',
            'billing_instansi' => 'Dinas Pendidikan',
            'billing_bank_nama' => 'Bank Daerah',
            'billing_bank_rekening' => '1234567890',
            'billing_bank_atas_nama' => 'Bendahara Platform',
            'default_kuota_siswa' => 600,
            'default_kuota_storage_mb' => 2048,
            'default_kuota_ai_harian' => 60,
            'default_trial_days' => 30,
            'subscription_grace_days' => 0,
        ])->assertSessionHas('success');

        $this->assertSame(0, PlatformSettingService::subscriptionGraceDays());
    }

    public function test_masa_tenggang_langganan_mengizinkan_akses_sebelum_batas_akhir_dan_blokir_402_setelahnya(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'app.url' => 'https://simantap.sch.id',
        ]);

        PlatformSettingService::savePlainMany(['subscription_grace_days' => '7']);

        $tenantGrace = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '75000001',
            'nama_sekolah' => 'SMP Negeri Masa Tenggang',
            'subdomain' => 'smpgrace',
            'aktif' => true,
            'tgl_kedaluwarsa' => now()->subDays(3)->toDateString(),
        ]);

        $adminGrace = User::factory()->admin()->create([
            'tenant_id' => $tenantGrace->id,
            'aktif' => true,
        ]);

        $this->assertTrue($tenantGrace->isExpired());
        $this->assertTrue($tenantGrace->isInGracePeriod());
        $this->assertFalse($tenantGrace->isHardExpired());
        $this->assertSame(4, $tenantGrace->sisaHariGrace());

        $dashboard = $this->actingAs($adminGrace)->get(route('admin.dashboard'));
        $dashboard->assertOk();
        $dashboard->assertSee('Masa Tenggang Langganan');
        $dashboard->assertSee('https://smpgrace.simantap.sch.id/login');

        // Lewat masa tenggang (10 hari lalu dengan grace 7 hari) => diblokir 402
        $tenantHardExpired = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '75000002',
            'nama_sekolah' => 'SMP Negeri Lewat Tenggang',
            'subdomain' => 'smphardexp',
            'aktif' => true,
            'tgl_kedaluwarsa' => now()->subDays(10)->toDateString(),
        ]);

        $adminHard = User::factory()->admin()->create([
            'tenant_id' => $tenantHardExpired->id,
            'aktif' => true,
        ]);

        $this->assertTrue($tenantHardExpired->isHardExpired());
        $this->actingAs($adminHard)->get(route('admin.dashboard'))->assertStatus(402);
    }

    public function test_daftar_sekolah_dan_superadmin_store_otomatis_membuat_semester_awal_per_tenant(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'simantap.school_registration_enabled' => true,
        ]);

        // 1. Jalur daftar mandiri
        $resSelf = $this->post(route('sekolah.register.store'), [
            'npsn' => '75000101',
            'nama_sekolah' => 'SDN 1 Mandiri',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Drs. Kepala Mandiri',
            'subdomain' => 'sdn1mandiri',
            'alamat' => 'Jl. Pendidikan No. 1',
            'kota' => 'Kota Uji',
            'nama_lengkap' => 'Operator Mandiri',
            'nama_pengguna' => 'opmandiri',
            'email' => 'op@sdn1mandiri.sch.id',
            'kata_sandi' => 'SandiKuat#2026',
            'kata_sandi_confirmation' => 'SandiKuat#2026',
            'setuju_syarat' => true,
            '_reg_ts' => (string) (now()->timestamp - 10),
        ]);

        $tenantSelf = Tenant::where('npsn', '75000101')->firstOrFail();
        $resSelf->assertRedirect(route('sekolah.status', $tenantSelf->uuid));
        $this->assertFalse($tenantSelf->aktif);
        $this->assertTrue($tenantSelf->isPendingApproval());
        $semesterSelf = Semester::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantSelf->id)
            ->first();
        $this->assertNotNull(
            $semesterSelf,
            'Pendaftaran mandiri harus otomatis membuat semester awal untuk tenant baru.'
        );
        $this->assertContains($semesterSelf->nama_semester, ['ganjil', 'genap']);
        $this->assertSame(
            $semesterSelf->id,
            app(SemesterAktifService::class)->currentId($tenantSelf->id)
        );

        // 2. Jalur Super Admin store
        $superAdmin = User::factory()->superAdmin()->create();
        $resAdmin = $this->actingAs($superAdmin)->post(route('superadmin.tenants.store'), [
            'npsn' => '75000102',
            'nama_sekolah' => 'SMPN 2 SuperAdmin',
            'jenjang' => 'SMP',
            'subdomain' => 'smpn2sa',
            'wilayah' => 'Kec. Pusat',
            'paket' => 'standar',
            'kuota_siswa' => 500,
            'kuota_storage_mb' => 2048,
            'admin_nama' => 'Admin SMPN 2',
            'admin_user' => 'adminsmp2',
            'admin_email' => 'admin@smpn2sa.sch.id',
            'admin_password' => 'SandiKuat#2026',
        ]);

        $resAdmin->assertRedirect(route('superadmin.tenants.index'));
        $tenantSa = Tenant::where('npsn', '75000102')->firstOrFail();
        $semesterSa = Semester::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantSa->id)
            ->first();
        $this->assertNotNull(
            $semesterSa,
            'Pembuatan tenant oleh Super Admin harus otomatis membuat semester awal.'
        );
        $this->assertSame(
            $semesterSa->id,
            app(SemesterAktifService::class)->currentId($tenantSa->id)
        );
    }

    public function test_anti_bot_honeypot_dan_waktu_isi_menolak_pendaftaran_otomatis(): void
    {
        config([
            'simantap.multi_tenant_enabled' => true,
            'simantap.school_registration_enabled' => true,
        ]);

        $payload = [
            'npsn' => '75000201',
            'nama_sekolah' => 'SDN Bot Tes',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepala Bot',
            'subdomain' => 'sdnbottes',
            'nama_lengkap' => 'Bot Operator',
            'nama_pengguna' => 'botop',
            'email' => 'bot@sdnbottes.sch.id',
            'kata_sandi' => 'SandiKuat#2026',
            'kata_sandi_confirmation' => 'SandiKuat#2026',
            'setuju_syarat' => true,
        ];

        // 1. Honeypot terisi
        $this->post(route('sekolah.register.store'), array_merge($payload, [
            'website_hp' => 'https://spam.example.com',
            '_reg_ts' => (string) (now()->timestamp - 10),
        ]))->assertSessionHasErrors('nama_sekolah');

        $this->assertDatabaseMissing('tenants', ['npsn' => '75000201']);

        // 2. Submit terlalu cepat (< 2 detik)
        $this->post(route('sekolah.register.store'), array_merge($payload, [
            '_reg_ts' => (string) now()->timestamp,
        ]))->assertSessionHasErrors('nama_sekolah');

        $this->assertDatabaseMissing('tenants', ['npsn' => '75000201']);
    }

    public function test_verifikasi_dns_domain_kustom_menyimpan_status_di_meta_dan_tampil_di_superadmin(): void
    {
        config(['app.url' => 'https://simantap.sch.id']);

        // Unit check CustomDomainDnsVerifier dengan resolver tiruan
        $verifier = new CustomDomainDnsVerifier(function (string $host, int $type): array {
            if ($host === 'portal.sman1.sch.id' && $type === DNS_CNAME) {
                return [['target' => 'simantap.sch.id']];
            }
            if ($host === 'salah.sman1.sch.id' && $type === DNS_A) {
                return [['ip' => '203.0.113.9']];
            }
            if ($host === 'simantap.sch.id' && $type === DNS_A) {
                return [['ip' => '198.51.100.10']];
            }

            return [];
        });

        $okRes = $verifier->verify('portal.sman1.sch.id');
        $this->assertTrue($okRes['ok']);
        $this->assertSame('verified', $okRes['status']);

        $mismatchRes = $verifier->verify('salah.sman1.sch.id');
        $this->assertFalse($mismatchRes['ok']);
        $this->assertSame('mismatch', $mismatchRes['status']);

        $emptyRes = $verifier->verify('belumada.sman1.sch.id');
        $this->assertFalse($emptyRes['ok']);
        $this->assertSame('not_found', $emptyRes['status']);

        // Integrasi route Super Admin dengan verifier yang di-bind ke container
        $this->app->instance(CustomDomainDnsVerifier::class, $verifier);
        $superAdmin = User::factory()->superAdmin()->create();
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '75000301',
            'nama_sekolah' => 'SMA Negeri 1 DNS',
            'subdomain' => 'sman1dns',
            'domain_kustom' => 'portal.sman1.sch.id',
            'aktif' => true,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.tenants.verify-dns', $tenant->uuid))
            ->assertSessionHas('success');

        $tenant->refresh();
        $this->assertSame('verified', $tenant->meta['domain_kustom_dns_status'] ?? null);
        $this->assertNotEmpty($tenant->meta['domain_kustom_verified_at'] ?? null);

        $show = $this->actingAs($superAdmin)->get(route('superadmin.tenants.show', $tenant->uuid));
        $show->assertOk();
        $show->assertSee('DNS Terverifikasi');
        $show->assertSee('Cek DNS Domain Kustom');
    }

    public function test_perintah_verifikasi_audit_nilai_mendukung_filter_tenant_dan_gsheet_job_anti_tumpang_tindih(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '75000401',
            'nama_sekolah' => 'SMP Audit Tenant',
            'subdomain' => 'smpaudit',
            'aktif' => true,
        ]);

        $this->artisan('nilai:audit:verifikasi', ['--tenant' => $tenant->id])
            ->assertExitCode(0);

        $singleJob = new SyncGoogleSheetJob('presensi', User::class, 1, $tenant->id);
        $batchJob = new SyncGoogleSheetBatchJob('presensi', User::class, [1, 2], $tenant->id);

        $singleMw = $singleJob->middleware();
        $batchMw = $batchJob->middleware();

        $this->assertCount(1, $singleMw);
        $this->assertInstanceOf(WithoutOverlapping::class, $singleMw[0]);
        $this->assertSame("gsheet-sync:{$tenant->id}", $singleMw[0]->key);

        $this->assertCount(1, $batchMw);
        $this->assertInstanceOf(WithoutOverlapping::class, $batchMw[0]);
        $this->assertSame("gsheet-sync:{$tenant->id}", $batchMw[0]->key);
    }

    public function test_scheduler_mendaftarkan_backup_otomatis_berdasarkan_mode_multi_sekolah(): void
    {
        $schedule = app(Schedule::class);
        $commands = collect($schedule->events())
            ->map(fn ($event): string => (string) ($event->command ?? ''))
            ->implode("\n");

        $this->assertStringContainsString('simantap:backup', $commands);
    }
}
