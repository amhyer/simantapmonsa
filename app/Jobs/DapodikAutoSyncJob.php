<?php

namespace App\Jobs;

use App\Models\DapodikConfig;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Dapodik\DapodikSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DapodikAutoSyncJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    // Null berarti job lama (format serialisasi sebelum konteks tenant
    // disimpan) atau dispatch mode sekolah tunggal.
    protected ?int $tenantId = null;

    public function __construct(?int $tenantId = null)
    {
        $this->tenantId = $tenantId ?? TenantContext::id();
    }

    public function uniqueId(): string
    {
        return 'dapodik-auto-sync:'.($this->tenantId ?? 'single');
    }

    /**
     * Cegah dua worker atau proses retry menjalankan sinkronisasi
     * untuk tenant yang sama secara tumpang-tindih.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->uniqueId()))
                ->expireAfter($this->timeout)
                ->dontRelease(),
        ];
    }

    /**
     * Apakah konfigurasi ini sudah jatuh tempo untuk dijalankan lagi
     * berdasarkan `auto_sync_interval_hours` (1–168 jam, default 24).
     */
    public static function isDue(DapodikConfig $config): bool
    {
        if (! $config->auto_sync_enabled) {
            return false;
        }

        if (! $config->auto_sync_last_run_at) {
            return true;
        }

        $interval = (int) ($config->auto_sync_interval_hours ?: 24);
        $interval = max(1, min(168, $interval));

        return $config->auto_sync_last_run_at->lte(now()->subHours($interval));
    }

    public function handle(): void
    {
        // Job lama tanpa konteks tenant tidak boleh menulis pada instalasi
        // multi-sekolah; job baru selalu membawa tenant_id dari command.
        if ($this->tenantId === null
            && (config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant())) {
            Log::warning('DapodikAutoSyncJob tanpa konteks tenant dilewati pada instalasi multi-sekolah.');

            return;
        }

        if ($this->tenantId !== null) {
            TenantContext::run($this->tenantId, fn () => $this->syncCurrentConfig());

            return;
        }

        $this->syncCurrentConfig();
    }

    private function syncCurrentConfig(): void
    {
        $config = DapodikConfig::getInstance();

        if (! self::isDue($config)) {
            return;
        }

        try {
            $service = new DapodikSyncService;
            $service->commit();

            $config->update([
                'auto_sync_last_run_at' => now(),
                'auto_sync_run_status' => 'success',
                'auto_sync_run_error' => null,
                'last_sync_at' => now(),
                'last_sync_by' => 'auto-sync',
            ]);
        } catch (\Exception $e) {
            // Kosakata status kanonis: 'success' | 'gagal' (dipakai juga
            // oleh IntegrasiDapodikCheck dan tampilan status).
            $config->update([
                'auto_sync_last_run_at' => now(),
                'auto_sync_run_status' => 'gagal',
                'auto_sync_run_error' => $e->getMessage(),
            ]);

            // Kegagalan sinkronisasi TIDAK dilempar ulang: status 'gagal'
            // pada konfigurasi adalah kanal pelaporan ke admin, dan job
            // berikutnya baru berjalan setelah interval berikutnya.
            Log::error('Auto-sync Dapodik gagal.', [
                'tenant_id' => $this->tenantId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
