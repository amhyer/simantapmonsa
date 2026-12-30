<?php

namespace Tests\Feature;

use App\Jobs\ProsesAkunMassalJob;
use App\Jobs\ResetMassalPasswordJob;
use App\Models\User;
use App\Services\Admin\MassPasswordResetService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ResetMassalPasswordJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_resets_accounts_beyond_sync_limit_and_caches_export_url(): void
    {
        config(['simantap.reset_massal_max' => 2]);

        $admin = User::factory()->admin()->create();
        $siswa = User::factory()->siswa()->count(4)->create([
            'terakhir_masuk' => null,
            'sandi_awal_diterbitkan_at' => null,
        ]);

        $job = new ResetMassalPasswordJob(
            ['peran' => ['siswa'], 'hanya_belum_login' => true],
            $admin->id,
            null
        );
        $job->handle(app(MassPasswordResetService::class));

        foreach ($siswa as $s) {
            $fresh = $s->fresh();
            $this->assertNotNull($fresh->sandi_awal_diterbitkan_at);
            $this->assertFalse(Hash::check('password', $fresh->kata_sandi));
        }

        $this->assertNotNull(ResetMassalPasswordJob::lastExportUrlFor($admin->id, null));
    }

    public function test_dispatch_queued_pushes_job_to_queue(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        User::factory()->siswa()->create([
            'terakhir_masuk' => null,
            'sandi_awal_diterbitkan_at' => null,
        ]);

        $res = app(MassPasswordResetService::class)->dispatchQueued(
            ['peran' => ['siswa'], 'hanya_belum_login' => true],
            $admin
        );

        $this->assertTrue($res['queued']);
        Queue::assertPushed(ResetMassalPasswordJob::class);
    }

    public function test_mass_account_and_reset_jobs_enforce_uniqueness_and_lock_duration(): void
    {
        $resetJob = new ResetMassalPasswordJob(['peran' => ['siswa']], 1, 7);
        $this->assertInstanceOf(ShouldBeUnique::class, $resetJob);
        $this->assertSame('reset-massal-password:7', $resetJob->uniqueId());
        $this->assertGreaterThanOrEqual($resetJob->timeout, MassPasswordResetService::LOCK_SECONDS);

        $akunJobA = new ProsesAkunMassalJob(['siswa_ids' => [3, 1, 2], 'buat_ortu' => true, 'buat_siswa' => true], 7, 1);
        $akunJobB = new ProsesAkunMassalJob(['siswa_ids' => [1, 2, 3], 'buat_ortu' => true, 'buat_siswa' => true], 7, 1);
        $akunJobOtherTenant = new ProsesAkunMassalJob(['siswa_ids' => [1, 2, 3], 'buat_ortu' => true, 'buat_siswa' => true], 8, 1);

        $this->assertInstanceOf(ShouldBeUnique::class, $akunJobA);
        $this->assertSame($akunJobA->uniqueId(), $akunJobB->uniqueId());
        $this->assertNotSame($akunJobA->uniqueId(), $akunJobOtherTenant->uniqueId());
    }
}
