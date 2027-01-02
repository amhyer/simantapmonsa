<?php

namespace App\Console\Commands;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\UserAccountService;
use App\Support\SchemaTableCache;
use Illuminate\Console\Command;

class NormalizeLegacyEmailsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simantap:normalize-legacy-emails
        {--tenant= : ID tenant tertentu yang akan dinormalisasi}
        {--dry-run : Simulasi baca-saja tanpa mengubah database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Normalisasi email pengguna legacy (NULL atau @erapor.id) menjadi email pada domain platform terkonfigurasi (SIMANTAP_PLATFORM_EMAIL_DOMAIN).';

    public function handle(UserAccountService $accounts): int
    {
        if (! function_exists('platformEmailDomain') || platformEmailDomain() === null) {
            $this->error('SIMANTAP_PLATFORM_EMAIL_DOMAIN belum diatur. Email fiktif @simantap.sch.id tidak lagi dibuat — atur domain email platform terlebih dahulu, lalu jalankan ulang perintah ini.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $tenantOption = $this->option('tenant');

        $totals = [
            'checked' => 0,
            'updated' => 0,
            'skipped_conflict' => 0,
        ];

        $hasTenantsTable = SchemaTableCache::has('tenants');

        if ($tenantOption !== null && $tenantOption !== '') {
            if (! ctype_digit((string) $tenantOption)) {
                $this->error('Opsi --tenant harus berupa ID tenant numerik yang valid.');

                return self::FAILURE;
            }

            $tenantId = (int) $tenantOption;
            if (! $hasTenantsTable || ! Tenant::query()->whereKey($tenantId)->exists()) {
                $this->error("Tenant dengan ID {$tenantId} tidak ditemukan.");

                return self::FAILURE;
            }

            $stats = TenantContext::run($tenantId, fn (): array => $accounts->normalizeLegacyEmails($dryRun));
            $this->accumulate($totals, $stats);
            $this->reportSummary($dryRun, "tenant #{$tenantId}", $totals);

            return self::SUCCESS;
        }

        if ($hasTenantsTable && Tenant::hasAnyTenant()) {
            $tenantIds = Tenant::query()->orderBy('id')->pluck('id');
            foreach ($tenantIds as $tid) {
                $stats = TenantContext::run((int) $tid, fn (): array => $accounts->normalizeLegacyEmails($dryRun));
                $this->accumulate($totals, $stats);
            }

            $this->reportSummary($dryRun, $tenantIds->count().' tenant', $totals);

            return self::SUCCESS;
        }

        TenantContext::clear();
        $stats = $accounts->normalizeLegacyEmails($dryRun);
        $this->accumulate($totals, $stats);
        $this->reportSummary($dryRun, 'single-school', $totals);

        return self::SUCCESS;
    }

    /**
     * @param  array{checked: int, updated: int, skipped_conflict: int}  $totals
     * @param  array{checked: int, updated: int, skipped_conflict: int}  $stats
     */
    private function accumulate(array &$totals, array $stats): void
    {
        $totals['checked'] += $stats['checked'];
        $totals['updated'] += $stats['updated'];
        $totals['skipped_conflict'] += $stats['skipped_conflict'];
    }

    /**
     * @param  array{checked: int, updated: int, skipped_conflict: int}  $totals
     */
    private function reportSummary(bool $dryRun, string $scopeLabel, array $totals): void
    {
        $mode = $dryRun ? 'DRY-RUN' : 'LIVE';
        $actionLabel = $dryRun ? 'kandidat diperbarui' : 'diperbarui';

        $this->info(sprintf(
            '[%s] Normalisasi email legacy (%s): diperiksa=%d, %s=%d, dilewati_konflik=%d.',
            $mode,
            $scopeLabel,
            $totals['checked'],
            $actionLabel,
            $totals['updated'],
            $totals['skipped_conflict'],
        ));
    }
}
