<?php

namespace Tests\Feature;

use App\Jobs\SyncGoogleSheetBatchJob;
use App\Jobs\SyncGoogleSheetJob;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\GoogleSheetsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class GoogleSheetJobTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $npsn, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$npsn,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    private function buatSettings(Tenant $tenant, string $spreadsheetId, User $admin): void
    {
        TenantContext::run($tenant->id, fn () => SekolahSettings::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $admin->id,
            'nama_sekolah' => $tenant->nama_sekolah,
            'npsn' => $tenant->npsn,
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => $spreadsheetId,
                ],
            ],
        ]));
    }

    public function test_job_menolak_tenant_null_pada_mode_multi_tenant(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = $this->buatTenant('70200001', 'sheet-job-a');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        $this->buatSettings($tenant, 'sheet-job-a-id', $admin);

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('upsertRow');
            $mock->shouldNotReceive('upsertRows');
        });

        (new SyncGoogleSheetJob('pengguna', User::class, $admin->id, null))->handle();
        (new SyncGoogleSheetBatchJob('pengguna', User::class, [$admin->id], null))->handle();

        $this->assertNull(TenantContext::id());
    }

    public function test_job_menolak_tenant_null_bila_baris_tenant_ada_meskipun_flag_belum_menyala(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        $tenant = $this->buatTenant('70200005', 'sheet-job-flag-off');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        $this->buatSettings($tenant, 'sheet-job-flag-off-id', $admin);

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('upsertRow');
            $mock->shouldNotReceive('upsertRows');
        });

        (new SyncGoogleSheetJob('pengguna', User::class, $admin->id, null))->handle();
        (new SyncGoogleSheetBatchJob('pengguna', User::class, [$admin->id], null))->handle();

        $this->assertNull(TenantContext::id());
    }

    public function test_job_menolak_model_milik_tenant_lain_dan_menyaring_batch(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenantA = $this->buatTenant('70200002', 'sheet-job-b');
        $tenantB = $this->buatTenant('70200003', 'sheet-job-c');
        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        $userB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);
        $this->buatSettings($tenantA, 'sheet-job-b-id', $adminA);
        Cache::flush();

        $upserted = [];

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock) use (&$upserted): void {
            $mock->shouldReceive('getOrCreateTab')->andReturnNull();
            $mock->shouldReceive('ensureHeaders')->andReturnNull();
            $mock->shouldReceive('buildRow')->andReturnUsing(
                fn (string $type, $model): array => [$type, $model->id, $model->tenant_id ?? null],
            );
            $mock->shouldReceive('upsertRow')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $row) use (&$upserted): void {
                    $upserted[] = $row;
                },
            );
            $mock->shouldReceive('upsertRows')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $rows) use (&$upserted): void {
                    array_push($upserted, ...$rows);
                },
            );
        });

        // Single job: model tenant B dengan konteks tenant A harus ditolak.
        (new SyncGoogleSheetJob('pengguna', User::class, $userB->id, $tenantA->id))->handle();

        // Batch job: user tenant B harus tersaring, hanya user tenant A yang dikirim.
        (new SyncGoogleSheetBatchJob('pengguna', User::class, [$adminA->id, $userB->id], $tenantA->id))->handle();

        $this->assertCount(1, $upserted);
        $this->assertSame([$adminA->id, $tenantA->id], [$upserted[0][1], $upserted[0][2]]);
        $this->assertNotContains($userB->id, array_column($upserted, 1));
    }

    public function test_job_tenant_valid_mengirim_baris(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = $this->buatTenant('70200004', 'sheet-job-d');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        $this->buatSettings($tenant, 'sheet-job-d-id', $admin);
        Cache::flush();

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('getOrCreateTab')->once()->andReturnNull();
            $mock->shouldReceive('ensureHeaders')->once()->andReturnNull();
            $mock->shouldReceive('buildRow')->once()->andReturnUsing(
                fn (string $type, $model): array => [$type, $model->id],
            );
            $mock->shouldReceive('upsertRow')->once()->andReturnNull();
        });

        (new SyncGoogleSheetJob('pengguna', User::class, $admin->id, $tenant->id))->handle();
    }
}
