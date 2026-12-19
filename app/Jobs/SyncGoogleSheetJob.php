<?php

namespace App\Jobs;

use App\Jobs\Concerns\GuardsGoogleSheetTenant;
use App\Models\SekolahSettings;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\GoogleSheetsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi satu baris ke Google Sheets di background.
 *
 * Sebelumnya pemanggilan Google API dilakukan inline di dalam request
 * web (≥3 panggilan per penyimpanan, dan dalam loop per siswa pada
 * presensi massal) sehingga satu kegagalan jaringan Google memperlambat
 * atau menggagalkan penyimpanan pengguna. Job ini menyimpan hanya
 * tipe + kelas model + kunci primer, lalu membangun baris dari model
 * segar di dalam konteks tenant yang sama dengan pengirim.
 */
class SyncGoogleSheetJob implements ShouldQueue
{
    use GuardsGoogleSheetTenant, Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        protected string $type,
        protected string $modelClass,
        protected mixed $modelKey,
        protected ?int $tenantId = null,
    ) {
        $this->tenantId = $tenantId ?? TenantContext::id();
    }

    public function handle(): void
    {
        if (! $this->tenantSiapUntukSheet()) {
            return;
        }

        TenantContext::run($this->tenantId, function (): void {
            $modelClass = $this->modelClass;
            if (! class_exists($modelClass)) {
                Log::warning("SyncGoogleSheetJob: kelas model tidak ditemukan {$modelClass}");

                return;
            }

            $settings = SekolahSettings::first();
            if (! $settings || ! $this->settingsCocokDenganTenant($settings)) {
                return;
            }

            $googleSheet = is_array($settings->pengaturan) ? ($settings->pengaturan['google_sheet'] ?? null) : null;
            if (! is_array($googleSheet) || empty($googleSheet['terhubung']) || empty($googleSheet['spreadsheet_id'])) {
                return;
            }

            $tabName = config("google.sheet_tabs.{$this->type}");
            if (! $tabName) {
                Log::warning("SyncGoogleSheetJob: tipe tidak dikenal {$this->type}");

                return;
            }

            $model = $modelClass::find($this->modelKey);
            if (! $model) {
                Log::warning("SyncGoogleSheetJob: model {$modelClass}#{$this->modelKey} tidak ditemukan (sudah dihapus?).");

                return;
            }

            if (! $this->modelMilikTenant($model)) {
                Log::warning("SyncGoogleSheetJob: model {$modelClass}#{$this->modelKey} bukan milik sekolah #{$this->tenantId}; sinkronisasi dibatalkan.");

                return;
            }

            $service = app(GoogleSheetsService::class);
            $service->getOrCreateTab($googleSheet['spreadsheet_id'], $tabName);
            $service->ensureHeaders($googleSheet['spreadsheet_id'], $tabName, config("google.headers.{$this->type}"));
            $rowData = $service->buildRow($this->type, $model);
            $service->upsertRow($googleSheet['spreadsheet_id'], $tabName, $rowData);
        });
    }
}
