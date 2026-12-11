<?php

namespace App\Traits;

use App\Jobs\SyncGoogleSheetBatchJob;
use App\Jobs\SyncGoogleSheetJob;
use App\Models\SekolahSettings;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Support\Facades\Log;

trait SyncableToSheet
{
    /** @var array<string, array{terhubung: bool, spreadsheet_id: string, tenant_id: int|null}|null> */
    private static array $memoizedSheetConfig = [];

    public static function resetSheetConfigMemo(): void
    {
        self::$memoizedSheetConfig = [];
    }

    /**
     * @return array{terhubung: bool, spreadsheet_id: string, tenant_id: int|null}|null
     */
    private function resolveSheetConfig(): ?array
    {
        $scope = tenantCacheScope();
        if (array_key_exists($scope, self::$memoizedSheetConfig)) {
            return self::$memoizedSheetConfig[$scope];
        }

        $settings = SekolahSettings::first();
        $googleSheet = $settings->pengaturan['google_sheet'] ?? null;

        if (! is_array($googleSheet) || empty($googleSheet['terhubung']) || empty($googleSheet['spreadsheet_id'])) {
            self::$memoizedSheetConfig[$scope] = null;

            return null;
        }

        $rawTenant = $settings?->getAttribute('tenant_id');
        $resolved = [
            'terhubung' => true,
            'spreadsheet_id' => (string) $googleSheet['spreadsheet_id'],
            'tenant_id' => $rawTenant !== null ? (int) $rawTenant : null,
        ];
        self::$memoizedSheetConfig[$scope] = $resolved;

        return $resolved;
    }

    /**
     * Antrekan sinkronisasi baris ke Google Sheets di background.
     * Pemanggilan Google API tidak lagi dilakukan inline di request web.
     * Mengembalikan false (tanpa antre) bila integrasi Sheets sekolah
     * belum terhubung.
     */
    protected function syncToGoogleSheet(string $type, $model): bool
    {
        try {
            $config = $this->resolveSheetConfig();
            if ($config === null) {
                return false;
            }

            if (! is_object($model) || ! method_exists($model, 'getKey')) {
                Log::warning("SyncableToSheet: model tidak dapat diantrekan untuk tipe {$type}");

                return false;
            }

            $tenantId = TenantContext::id()
                ?? ($model->tenant_id ?? null)
                ?? $config['tenant_id'];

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

    /**
     * Antrekan banyak model sekaligus dalam 1 SyncGoogleSheetBatchJob
     * untuk menghindari badai job dan kuota HTTP 429 Google Sheets API.
     *
     * @param  array<int, int|string>  $modelKeys
     */
    protected function syncBatchToGoogleSheet(string $type, string $modelClass, array $modelKeys): bool
    {
        if ($modelKeys === []) {
            return false;
        }

        try {
            $config = $this->resolveSheetConfig();
            if ($config === null) {
                return false;
            }

            $tenantId = TenantContext::id() ?? $config['tenant_id'];

            SyncGoogleSheetBatchJob::dispatch(
                $type,
                $modelClass,
                array_values(array_unique($modelKeys)),
                $tenantId !== null ? (int) $tenantId : null
            );

            return true;
        } catch (\Exception $e) {
            Log::error("Google Sheets batch sync failed for {$type}: ".$e->getMessage());

            return false;
        }
    }
}
