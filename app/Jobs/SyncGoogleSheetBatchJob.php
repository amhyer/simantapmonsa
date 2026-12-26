<?php

namespace App\Jobs;

use App\Jobs\Concerns\GuardsGoogleSheetTenant;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\GoogleSheetsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi banyak baris ke Google Sheets dalam satu batch API call
 * (1 baca indeks kolom A + 1 batchUpdate + 1 append) agar terhindar dari
 * badai job dan batas kuota HTTP 429 Google Sheets API.
 */
class SyncGoogleSheetBatchJob implements ShouldQueue
{
    use GuardsGoogleSheetTenant, Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    /**
     * @param  array<int, int|string>  $modelKeys
     */
    public function __construct(
        protected string $type,
        protected string $modelClass,
        protected array $modelKeys,
        protected ?int $tenantId = null,
    ) {
        $this->tenantId = $tenantId ?? TenantContext::id();
    }

    /**
     * Cegah tabrakan rate-limit / tulis bersamaan ke spreadsheet sekolah yang sama.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('gsheet-sync:'.($this->tenantId ?? 'single')))
                ->releaseAfter(30)
                ->expireAfter(180),
        ];
    }

    public function handle(): void
    {
        if ($this->modelKeys === [] || ! $this->hasValidSheetTenant()) {
            return;
        }

        TenantContext::run($this->tenantId, function (): void {
            $modelClass = $this->modelClass;
            if (! is_a($modelClass, Model::class, true)) {
                Log::warning("SyncGoogleSheetBatchJob: kelas model tidak ditemukan {$modelClass}");

                return;
            }

            $spreadsheetId = $this->spreadsheetIdForTenant();
            if ($spreadsheetId === null) {
                return;
            }

            $tabName = config("google.sheet_tabs.{$this->type}");
            if (! is_string($tabName) || $tabName === '') {
                Log::warning("SyncGoogleSheetBatchJob: tipe tidak dikenal {$this->type}");

                return;
            }

            $models = $modelClass::whereKey($this->modelKeys)->get()
                ->filter(fn (Model $model): bool => $this->belongsToSheetTenant($model));
            if ($models->isEmpty()) {
                return;
            }

            $service = app(GoogleSheetsService::class);

            $tabCacheKey = 'gsheet:tab_ready:'.sha1($spreadsheetId.':'.$tabName);
            if (! Cache::has($tabCacheKey)) {
                $service->getOrCreateTab($spreadsheetId, $tabName);
                $headers = config("google.headers.{$this->type}");
                if (is_array($headers) && $headers !== []) {
                    $service->ensureHeaders($spreadsheetId, $tabName, $headers);
                }
                Cache::put($tabCacheKey, true, now()->addMinutes(15));
            }

            $rows = [];
            foreach ($models as $model) {
                $rows[] = $service->buildRow($this->type, $model);
            }

            $service->upsertRows($spreadsheetId, $tabName, $rows);
        });
    }
}
