<?php

namespace App\Jobs;

use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\MassPasswordResetService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ResetMassalPasswordJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 600;

    /**
     * @param  array{peran: array<int, string>, kelas?: ?string, hanya_belum_login?: bool, sertakan_sudah_diterbitkan?: bool}  $filters
     */
    public function __construct(
        private readonly array $filters,
        private readonly int $adminId,
        private readonly ?int $tenantId = null,
    ) {}

    public function uniqueId(): string
    {
        return 'reset-massal-password:'.($this->tenantId ?? 'single');
    }

    public static function exportCacheKey(int $adminId, ?int $tenantId = null): string
    {
        return 'reset_massal_export:'.$adminId.':'.($tenantId ?? 'single');
    }

    public static function lastExportUrlFor(int $adminId, ?int $tenantId = null): ?string
    {
        $url = Cache::get(self::exportCacheKey($adminId, $tenantId));

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function handle(MassPasswordResetService $service): void
    {
        if ($this->tenantId === null
            && (config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant())) {
            throw new \RuntimeException('Reset sandi massal tidak memiliki konteks sekolah.');
        }

        TenantContext::run($this->tenantId, function () use ($service): void {
            $admin = User::forSchool()->findOrFail($this->adminId);
            $result = $service->execute($this->filters, $admin, false);

            if (! empty($result['ekspor_url'])) {
                Cache::put(
                    self::exportCacheKey($this->adminId, $this->tenantId),
                    $result['ekspor_url'],
                    now()->addMinutes(15)
                );
            }
        });
    }
}
