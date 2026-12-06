<?php

namespace App\Traits;

use App\Jobs\SyncGoogleSheetJob;
use App\Models\SekolahSettings;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Support\Facades\Log;

trait SyncableToSheet
{
    /**
     * Antrekan sinkronisasi baris ke Google Sheets di background.
     * Pemanggilan Google API tidak lagi dilakukan inline di request web.
     * Mengembalikan false (tanpa antre) bila integrasi Sheets sekolah
     * belum terhubung.
     */
    protected function syncToGoogleSheet(string $type, $model): bool
    {
        try {
            $settings = SekolahSettings::first();
            $googleSheet = $settings->pengaturan['google_sheet'] ?? null;

            if (! $googleSheet || empty($googleSheet['terhubung']) || empty($googleSheet['spreadsheet_id'])) {
                return false;
            }

            if (! is_object($model) || ! method_exists($model, 'getKey')) {
                Log::warning("SyncableToSheet: model tidak dapat diantrekan untuk tipe {$type}");

                return false;
            }

            $tenantId = TenantContext::id()
                ?? ($model->tenant_id ?? null)
                ?? ($settings->tenant_id ?? null);

            SyncGoogleSheetJob::dispatch(
                $type,
                $model::class,
                $model->getKey(),
                $tenantId !== null ? (int) $tenantId : null
            );

            return true;
        } catch (\Exception $e) {
            Log::error("Google Sheets sync failed for {$type}: ".$e->getMessage());

            return false;
        }
    }
}
