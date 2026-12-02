<?php

namespace App\Console\Commands;

use App\Services\TenantSettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class MigrasiSettingsKeDbCommand extends Command
{
    protected $signature = 'settings:migrasi-ke-db
        {--dry-run : Simulasikan migrasi tanpa menulis ke database}
        {--overwrite : Timpa key yang sudah ada di database dengan nilai dari file JSON}
        {--tenant= : Batasi migrasi pada satu scope saja ("single" atau angka tenant_id)}';

    protected $description = 'Migrasi pengaturan dari berkas storage/app/settings*.json ke tabel tenant_settings (DB-first).';

    public function handle(TenantSettingService $service): int
    {
        if (! Schema::hasTable(TenantSettingService::TABLE)) {
            $this->error('Tabel tenant_settings belum tersedia. Jalankan php artisan migrate terlebih dahulu.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $overwrite = (bool) $this->option('overwrite');
        $tenantFilter = $this->option('tenant');

        $targets = $this->discoverTargets($tenantFilter !== null ? (string) $tenantFilter : null);
        if ($targets === []) {
            $this->info('Tidak ditemukan berkas settings*.json yang perlu dimigrasi.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn('Mode DRY-RUN aktif — tidak ada perubahan yang ditulis ke database.');
        }

        $totalMigrated = 0;
        $totalSkipped = 0;
        $totalDb = 0;

        foreach ($targets as [$scope, $tenantId]) {
            $result = $service->migrateScopeFromJson($scope, $tenantId, $dryRun, $overwrite);
            $totalMigrated += $result['migrated'];
            $totalSkipped += $result['skipped'];
            $totalDb += $result['total_db'];

            $this->line(sprintf(
                '[%s] %d setting terbaca dari DB (JSON: %d, dimigrasi: %d, dilewati: %d)',
                $result['scope'],
                $result['total_db'],
                $result['json_count'],
                $result['migrated'],
                $result['skipped'],
            ));
        }

        $this->info(sprintf(
            'Selesai: %d setting terbaca dari DB (dimigrasi: %d, dilewati: %d).',
            $totalDb,
            $totalMigrated,
            $totalSkipped,
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{0: string, 1: int|null}>
     */
    private function discoverTargets(?string $tenantFilter): array
    {
        $targets = [];
        $appDir = storage_path('app');

        if ($tenantFilter !== null && trim($tenantFilter) !== '') {
            $trimmed = trim($tenantFilter);
            if ($trimmed === 'single') {
                if (file_exists($appDir.DIRECTORY_SEPARATOR.'settings.json')) {
                    $targets[] = ['single', null];
                }

                return $targets;
            }

            if (ctype_digit($trimmed)) {
                $id = (int) $trimmed;
                $scope = 't'.$id;
                if (file_exists($appDir.DIRECTORY_SEPARATOR."settings-{$scope}.json")) {
                    $targets[] = [$scope, $id];
                }
            }

            return $targets;
        }

        if (file_exists($appDir.DIRECTORY_SEPARATOR.'settings.json')) {
            $targets[] = ['single', null];
        }

        $files = glob($appDir.DIRECTORY_SEPARATOR.'settings-t*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            $base = basename($file);
            if (preg_match('/^settings-t(\d+)\.json$/', $base, $matches) === 1) {
                $id = (int) $matches[1];
                $targets[] = ['t'.$id, $id];
            }
        }

        return $targets;
    }
}
