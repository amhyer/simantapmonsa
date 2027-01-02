<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NormalizeLegacyEmailsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['simantap.platform_email_domain' => 'platform.example.test']);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '3000'.$code,
            'nama_sekolah' => 'Sekolah '.$code,
            'subdomain' => 'norm-email-'.$code,
            'aktif' => true,
        ]);
    }

    public function test_dry_run_single_school_tidak_mengubah_database(): void
    {
        $nullEmailUser = User::factory()->guru()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'guru.alpha',
            'email' => null,
        ]);
        $legacyEmailUser = User::factory()->siswa()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'siswa.beta',
            'email' => 'siswa.beta@erapor.id',
        ]);

        $this->artisan('simantap:normalize-legacy-emails', ['--dry-run' => true])
            ->expectsOutputToContain('[DRY-RUN]')
            ->expectsOutputToContain('diperiksa=2, kandidat diperbarui=2, dilewati_konflik=0')
            ->assertExitCode(0);

        $this->assertNull($nullEmailUser->fresh()->email);
        $this->assertSame('siswa.beta@erapor.id', $legacyEmailUser->fresh()->email);
    }

    public function test_single_school_menormalisasi_email_dan_melewati_konflik_soft_deleted(): void
    {
        $trashed = User::factory()->guru()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'lama.aktif',
            'email' => 'bentrok@platform.example.test',
        ]);
        $trashed->delete();

        $conflictUser = User::factory()->guru()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'bentrok',
            'email' => null,
        ]);
        $validLegacy = User::factory()->siswa()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'siswa.valid',
            'email' => 'siswa.valid@erapor.id',
        ]);
        $superAdmin = User::factory()->create([
            'tenant_id' => null,
            'peran' => 'super_admin',
            'nama_pengguna' => 'super.legacy',
            'email' => null,
        ]);

        $this->artisan('simantap:normalize-legacy-emails')
            ->expectsOutputToContain('[LIVE]')
            ->expectsOutputToContain('diperiksa=2, diperbarui=1, dilewati_konflik=1')
            ->assertExitCode(0);

        $this->assertNull($conflictUser->fresh()->email);
        $this->assertSame('siswa.valid@platform.example.test', $validLegacy->fresh()->email);
        $this->assertNull($superAdmin->fresh()->email);
    }

    public function test_multi_tenant_menghormati_opsi_tenant_dan_cek_bentrokan_global(): void
    {
        $tenantA = $this->createTenant('0001');
        $tenantB = $this->createTenant('0002');

        // Tenant B sudah memakai email target yang sama (indeks users_email_unique bersifat global).
        User::factory()->guru()->create([
            'tenant_id' => $tenantB->id,
            'nama_pengguna' => 'guru.sama',
            'email' => 'guru.sama@platform.example.test',
        ]);
        $tenantBLegacy = User::factory()->siswa()->create([
            'tenant_id' => $tenantB->id,
            'nama_pengguna' => 'siswa.tenantb',
            'email' => 'siswa.tenantb@erapor.id',
        ]);

        $tenantAConflict = User::factory()->guru()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => 'guru.sama',
            'email' => null,
        ]);
        $tenantAValid = User::factory()->siswa()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => 'siswa.tenanta',
            'email' => 'siswa.tenanta@erapor.id',
        ]);

        $this->artisan('simantap:normalize-legacy-emails', ['--tenant' => (string) $tenantA->id])
            ->expectsOutputToContain("tenant #{$tenantA->id}")
            ->expectsOutputToContain('diperiksa=2, diperbarui=1, dilewati_konflik=1')
            ->assertExitCode(0);

        $this->assertNull($tenantAConflict->fresh()->email);
        $this->assertSame('siswa.tenanta@platform.example.test', $tenantAValid->fresh()->email);
        // Tenant B tidak ikut tersentuh karena dibatasi --tenant=A.
        $this->assertSame('siswa.tenantb@erapor.id', $tenantBLegacy->fresh()->email);
    }

    public function test_opsi_tenant_tidak_valid_mengembalikan_failure(): void
    {
        $this->artisan('simantap:normalize-legacy-emails', ['--tenant' => '999999'])
            ->assertExitCode(1);
    }

    public function test_tanpa_platform_email_domain_command_menolak_dan_service_tidak_mengubah_data(): void
    {
        config(['simantap.platform_email_domain' => null]);

        $user = User::factory()->siswa()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'siswa.nullemail',
            'email' => 'siswa.nullemail@erapor.id',
        ]);

        $this->artisan('simantap:normalize-legacy-emails')
            ->assertExitCode(1);

        $summary = app(UserAccountService::class)->normalizeLegacyEmails(false);
        $this->assertSame(['checked' => 0, 'updated' => 0, 'skipped_conflict' => 0], $summary);
        $this->assertSame('siswa.nullemail@erapor.id', $user->fresh()->email);
    }
}
