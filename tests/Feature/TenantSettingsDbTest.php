<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\TenantSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TenantSettingsDbTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'admin_set', ?int $tenantId = null): User
    {
        return User::factory()->create([
            'tenant_id' => $tenantId,
            'nama_pengguna' => $username,
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
    }

    public function test_single_school_setting_writes_to_db_and_preserves_types(): void
    {
        Cache::flush();
        $jsonPath = storage_path('app/settings.json');
        @unlink($jsonPath);

        $admin = $this->createAdmin();
        $this->actingAs($admin);

        $this->assertTrue(setting([
            'active_semester_id' => 42,
            'fitur_uji' => true,
            'daftar_kelas' => ['1A', '2B'],
            'nama_kepsek' => 'Ibu Rahma',
        ]));

        $this->assertDatabaseHas('tenant_settings', [
            'scope' => 'single',
            'tenant_id' => null,
            'key' => 'active_semester_id',
            'value' => '42',
        ]);

        $this->assertSame(42, setting('active_semester_id'));
        $this->assertTrue(setting('fitur_uji'));
        $this->assertSame(['1A', '2B'], setting('daftar_kelas'));
        $this->assertSame('Ibu Rahma', setting('nama_kepsek'));
        $this->assertFileDoesNotExist($jsonPath);
    }

    public function test_dual_read_reads_legacy_json_and_prefers_db_when_present(): void
    {
        Cache::flush();
        $jsonPath = storage_path('app/settings.json');
        file_put_contents($jsonPath, json_encode([
            'active_semester_id' => 20251,
            'legacy_only_key' => 'dari-json',
        ], JSON_PRETTY_PRINT));

        try {
            // Sebelum dimigrasi, nilai di JSON tetap terbaca (dual-read).
            $this->assertSame(20251, setting('active_semester_id'));
            $this->assertSame('dari-json', setting('legacy_only_key'));

            // Setelah admin menulis ke DB, nilai DB mengalahkan JSON, sementara key legacy lain tetap terbaca.
            $this->actingAs($this->createAdmin());
            $this->assertTrue(setting(['active_semester_id' => 20261]));

            $this->assertSame(20261, setting('active_semester_id'));
            $this->assertSame('dari-json', setting('legacy_only_key'));
        } finally {
            @unlink($jsonPath);
        }
    }

    public function test_multi_tenant_settings_are_isolated_in_db_and_guard_missing_context(): void
    {
        Cache::flush();

        $tenantA = Tenant::create([
            'slug' => 'set-db-a',
            'nama_sekolah' => 'SD DB A',
            'jenjang' => 'SD',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'slug' => 'set-db-b',
            'nama_sekolah' => 'SD DB B',
            'jenjang' => 'SD',
            'aktif' => true,
        ]);

        $adminA = $this->createAdmin('admin_db_a', $tenantA->id);
        $adminB = $this->createAdmin('admin_db_b', $tenantB->id);
        $guruA = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'nama_pengguna' => 'guru_db_a',
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        // Tanpa TenantContext, tulis ditolak & baca mengembalikan default
        TenantContext::clear();
        $this->actingAs($adminA);
        $this->assertFalse(setting(['active_semester_id' => 999]));
        $this->assertSame('aman', setting('active_semester_id', 'aman'));

        // Tenant A & B menulis secara terpisah di DB
        TenantContext::run($tenantA->id, fn () => $this->assertTrue(setting(['active_semester_id' => 101])));
        $this->actingAs($adminB);
        TenantContext::run($tenantB->id, fn () => $this->assertTrue(setting(['active_semester_id' => 202])));

        // Guru tidak boleh menulis setting
        $this->actingAs($guruA);
        TenantContext::run($tenantA->id, fn () => $this->assertFalse(setting(['active_semester_id' => 777])));

        $this->assertSame(101, TenantContext::run($tenantA->id, fn () => setting('active_semester_id')));
        $this->assertSame(202, TenantContext::run($tenantB->id, fn () => setting('active_semester_id')));

        $this->assertDatabaseHas('tenant_settings', ['scope' => 't'.$tenantA->id, 'tenant_id' => $tenantA->id, 'key' => 'active_semester_id', 'value' => '101']);
        $this->assertDatabaseHas('tenant_settings', ['scope' => 't'.$tenantB->id, 'tenant_id' => $tenantB->id, 'key' => 'active_semester_id', 'value' => '202']);
    }

    public function test_migrasi_ke_db_command_supports_dry_run_idempotency_and_reports_db_count(): void
    {
        Cache::flush();
        $singleJson = storage_path('app/settings.json');
        $tenantJson = storage_path('app/settings-t99.json');

        file_put_contents($singleJson, json_encode([
            'active_semester_id' => 20261,
            'nama_app' => 'SIMANTAP Single',
        ]));
        file_put_contents($tenantJson, json_encode([
            'active_semester_id' => 20262,
        ]));

        try {
            // 1. Dry-run tidak menulis ke DB
            $this->artisan('settings:migrasi-ke-db --dry-run')
                ->expectsOutputToContain('Mode DRY-RUN aktif')
                ->expectsOutputToContain('setting terbaca dari DB')
                ->assertSuccessful();

            $this->assertDatabaseCount('tenant_settings', 0);

            // 2. Migrasi nyata
            $this->artisan('settings:migrasi-ke-db')
                ->expectsOutputToContain('[single] 2 setting terbaca dari DB (JSON: 2, dimigrasi: 2, dilewati: 0)')
                ->expectsOutputToContain('[t99] 1 setting terbaca dari DB (JSON: 1, dimigrasi: 1, dilewati: 0)')
                ->assertSuccessful();

            $this->assertDatabaseCount('tenant_settings', 3);

            // 3. Idempoten: jalankan ulang tanpa --overwrite -> semua dilewati
            $this->artisan('settings:migrasi-ke-db --tenant=single')
                ->expectsOutputToContain('[single] 2 setting terbaca dari DB (JSON: 2, dimigrasi: 0, dilewati: 2)')
                ->assertSuccessful();

            $stats = app(TenantSettingService::class)->stats(null);
            $this->assertSame(2, $stats['db_count']);
            $this->assertSame([], $stats['json_only_keys']);
        } finally {
            @unlink($singleJson);
            @unlink($tenantJson);
        }
    }
}
