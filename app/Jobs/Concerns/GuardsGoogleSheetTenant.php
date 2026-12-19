<?php

namespace App\Jobs\Concerns;

use App\Models\SekolahSettings;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * Guard isolasi tenant untuk job sinkronisasi Google Sheets.
 *
 * Job lama/malformed dapat membawa tenant_id null. Karena TenantScope
 * fail-open saat konteks kosong, job seperti itu harus ditolak di mode
 * multi-sekolah sebelum menyentuh query atau spreadsheet.
 */
trait GuardsGoogleSheetTenant
{
    protected function tenantSiapUntukSheet(): bool
    {
        if ($this->tenantId === null) {
            if ((bool) config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant()) {
                Log::warning(static::class.': tenant_id kosong pada mode multi-sekolah; sinkronisasi dibatalkan.');

                return false;
            }

            return true;
        }

        if (! Tenant::query()->whereKey($this->tenantId)->where('aktif', true)->exists()) {
            Log::warning(static::class.": sekolah #{$this->tenantId} tidak ditemukan atau tidak aktif; sinkronisasi dibatalkan.");

            return false;
        }

        return true;
    }

    protected function settingsCocokDenganTenant(SekolahSettings $settings): bool
    {
        $settingsTenantId = $settings->tenant_id !== null ? (int) $settings->tenant_id : null;

        if ($settingsTenantId !== $this->tenantId) {
            Log::warning(static::class.': pengaturan sekolah tidak cocok dengan tenant job; sinkronisasi dibatalkan.', [
                'tenant_id' => $this->tenantId,
                'settings_tenant_id' => $settingsTenantId,
            ]);

            return false;
        }

        return true;
    }

    protected function modelMilikTenant(mixed $model): bool
    {
        if ($this->tenantId === null) {
            return true;
        }

        if (! is_object($model) || ! method_exists($model, 'getAttribute')) {
            return false;
        }

        $modelTenantId = $model->getAttribute('tenant_id');

        return $modelTenantId !== null && (int) $modelTenantId === $this->tenantId;
    }
}
