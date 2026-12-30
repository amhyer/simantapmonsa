<?php

namespace App\Jobs;

use App\Jobs\Concerns\GuardsGoogleSheetTenant;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\GoogleSheetsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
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
        if (! $this->hasValidSheetTenant()) {
            return;
        }

        TenantContext::run($this->tenantId, function (): void {
            $modelClass = $this->modelClass;
            if (! is_a($modelClass, Model::class, true)) {
                Log::warning("SyncGoogleSheetJob: kelas model tidak ditemukan {$modelClass}");

                return;
            }

            $spreadsheetId = $this->spreadsheetIdForTenant();
            if ($spreadsheetId === null) {
                return;
            }

            $model = $modelClass::find($this->modelKey);
            if (! $model instanceof Model || ! $this->belongsToSheetTenant($model)) {
                Log::warning('SyncGoogleSheetJob: data tidak ditemukan di sekolah tujuan.');

                return;
            }

            $tabName = config("google.sheet_tabs.{$this->type}");
            if (! $tabName) {
                Log::warning("SyncGoogleSheetJob: tipe tidak dikenal {$this->type}");

                return;
            }

            $service = app(GoogleSheetsService::class);
            $service->getOrCreateTab($spreadsheetId, $tabName);
            $service->ensureHeaders($spreadsheetId, $tabName, config("google.headers.{$this->type}"));
            $rowData = $service->buildRow($this->type, $model);
            $service->upsertRow($spreadsheetId, $tabName, $rowData);
        });
    }
}
