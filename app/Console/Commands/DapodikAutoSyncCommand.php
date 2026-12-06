<?php

namespace App\Console\Commands;

use App\Jobs\DapodikAutoSyncJob;
use App\Models\DapodikConfig;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Memeriksa konfigurasi Dapodik yang `auto_sync_enabled` dan sudah jatuh
 * tempo, lalu mengantrekan satu DapodikAutoSyncJob per sekolah.
 *
 * Dijadwalkan per jam di routes/console.php; keputusan "jatuh tempo"
 * diambil di sini (dan divalidasi ulang di dalam job) berdasarkan
 * `auto_sync_interval_hours` masing-masing sekolah.
 */
class DapodikAutoSyncCommand extends Command
{
    protected $signature = 'dapodik:auto-sync
                            {--dry-run : Tampilkan kandidat tanpa mengantrekan job}';

    protected $description = 'Antrekan auto-sync Dapodik untuk sekolah yang aktif dan jatuh tempo';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $diantrekan = 0;

        if (config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant()) {
            foreach (Tenant::where('aktif', true)->pluck('id') as $tenantId) {
                $antre = TenantContext::run((int) $tenantId, function () use ($dryRun): bool {
                    $config = DapodikConfig::withoutGlobalScope('schoolOwnership')
                        ->where('tenant_id', TenantContext::id())
                        ->where('auto_sync_enabled', true)
                        ->first();

                    if (! $config || ! DapodikAutoSyncJob::isDue($config)) {
                        return false;
                    }

                    if (! $dryRun) {
                        DapodikAutoSyncJob::dispatch((int) TenantContext::id());
                    }

                    return true;
                });

                $diantrekan += $antre ? 1 : 0;
            }
        } else {
            $config = DapodikConfig::withoutGlobalScope('schoolOwnership')
                ->where('id', 'singleton')
                ->where('auto_sync_enabled', true)
                ->first();

            if ($config && DapodikAutoSyncJob::isDue($config)) {
                if (! $dryRun) {
                    DapodikAutoSyncJob::dispatch();
                }
                $diantrekan++;
            }
        }

        $this->info("dapodik:auto-sync: {$diantrekan} sekolah ".($dryRun ? 'kandidat (dry-run).' : 'diantrekan.'));

        return self::SUCCESS;
    }
}
