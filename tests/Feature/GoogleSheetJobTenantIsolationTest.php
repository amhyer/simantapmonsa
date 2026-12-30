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
use Illuminate\Support\Str;
use Tests\TestCase;

class GoogleSheetJobTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $code): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(), 'npsn' => '7020'.$code,
            'nama_sekolah' => 'Sekolah '.$code, 'subdomain' => 'sheet-'.$code, 'aktif' => true,
        ]);
    }

    private function connectSchool(?Tenant $school): User
    {
        $admin = User::factory()->admin()->create(['tenant_id' => $school?->id]);
        TenantContext::run($school?->id, fn () => SekolahSettings::create([
            'guru_id' => $admin->id,
            'nama_sekolah' => $school?->nama_sekolah ?? 'Sekolah Tunggal',
            'npsn' => $school?->npsn ?? '70209999',
            'pengaturan' => ['google_sheet' => ['terhubung' => true, 'spreadsheet_id' => 'sheet-'.$admin->id]],
        ]));

        return $admin;
    }

    private function syncBoth(User $user, ?int $tenantId): void
    {
        (new SyncGoogleSheetJob('pengguna', User::class, $user->id, $tenantId))->handle();
        (new SyncGoogleSheetBatchJob('pengguna', User::class, [$user->id], $tenantId))->handle();
    }

    public function test_jobs_reject_missing_or_inactive_school_before_accessing_sheets(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        $school = $this->school('0001');
        $admin = $this->connectSchool($school);
        $this->mock(GoogleSheetsService::class)->shouldNotReceive('getOrCreateTab', 'buildRow', 'upsertRow', 'upsertRows');

        $this->syncBoth($admin, null);
        $school->update(['aktif' => false]);
        $this->syncBoth($admin, $school->id);
        $this->assertNull(TenantContext::id());
    }

    public function test_jobs_reject_configuration_owned_by_another_school(): void
    {
        $a = $this->school('0001');
        $b = $this->school('0002');
        $admin = $this->connectSchool($a);
        $this->mock(GoogleSheetsService::class)->shouldNotReceive('getOrCreateTab', 'buildRow', 'upsertRow', 'upsertRows');

        // Simulasikan konfigurasi salah yang sudah terlanjur dimuat meski kueri dibatasi.
        SekolahSettings::retrieved(static function (SekolahSettings $settings) use ($b): void {
            $settings->tenant_id = $b->id;
        });

        TenantContext::run($b->id, function () use ($a, $b, $admin): void {
            $this->syncBoth($admin, $a->id);
            $this->assertSame($b->id, TenantContext::id());
        });
    }

    public function test_only_owned_rows_are_written_for_single_and_mixed_batch_jobs(): void
    {
        $a = $this->school('0001');
        $b = $this->school('0002');
        $owner = $this->connectSchool($a);
        $other = $this->connectSchool($b);
        $service = $this->mock(GoogleSheetsService::class);
        $id = 'sheet-'.$owner->id;
        $service->shouldReceive('getOrCreateTab')->twice()->with($id, 'PENGGUNA');
        $service->shouldReceive('ensureHeaders')->twice()->with($id, 'PENGGUNA', config('google.headers.pengguna'));
        $service->shouldReceive('buildRow')->twice()->withArgs(
            fn (string $type, User $row): bool => $type === 'pengguna' && $row->is($owner) && TenantContext::id() === $a->id
        )->andReturn([$owner->id]);
        $service->shouldReceive('upsertRow')->once()->with($id, 'PENGGUNA', [$owner->id]);
        $service->shouldReceive('upsertRows')->once()->with($id, 'PENGGUNA', [[$owner->id]]);

        $this->syncBoth($other, $a->id);
        (new SyncGoogleSheetJob('pengguna', User::class, $owner->id, $a->id))->handle();
        (new SyncGoogleSheetBatchJob('pengguna', User::class, [$other->id, $owner->id], $a->id))->handle();
        $this->assertNull(TenantContext::id());
    }

    public function test_single_school_sync_is_rejected_when_multi_school_mode_is_enabled(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        $admin = $this->connectSchool(null);
        $service = $this->mock(GoogleSheetsService::class);
        $service->shouldReceive('getOrCreateTab')->twice();
        $service->shouldReceive('ensureHeaders')->twice();
        $service->shouldReceive('buildRow')->twice()->andReturn([$admin->id]);
        $service->shouldReceive('upsertRow')->once();
        $service->shouldReceive('upsertRows')->once();

        $this->syncBoth($admin, null);
        config(['simantap.multi_tenant_enabled' => true]);
        $this->syncBoth($admin, null);
        $this->assertNull(TenantContext::id());
    }
}
