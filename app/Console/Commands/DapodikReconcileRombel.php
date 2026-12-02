<?php

namespace App\Console\Commands;

use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class DapodikReconcileRombel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dapodik:reconcile-rombel
                            {--tenant= : ID atau subdomain tenant tertentu (opsional)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menghubungkan siswa yang belum memiliki rombel_id ke rombel yang sesuai secara terisolasi per tenant';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Memulai rekonsiliasi siswa ke rombel...');

        $tenantOption = $this->option('tenant');
        $matchedTotal = 0;
        $unmatchedTotal = 0;

        if ($tenantOption !== null && trim((string) $tenantOption) !== '') {
            $tenant = $this->resolveTenant(trim((string) $tenantOption));
            if (! $tenant) {
                $this->error("Tenant '{$tenantOption}' tidak ditemukan.");

                return self::FAILURE;
            }

            [$matched, $unmatched] = TenantContext::run(
                $tenant->id,
                fn (): array => $this->reconcileForTenant($tenant->id)
            );
            $matchedTotal += $matched;
            $unmatchedTotal += $unmatched;
        } else {
            // Iterasi per tenant agar query tidak pernah mencampur data lintas sekolah.
            $tenantIds = Schema::hasTable('tenants')
                ? Tenant::query()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [];

            foreach ($tenantIds as $tenantId) {
                [$matched, $unmatched] = TenantContext::run(
                    $tenantId,
                    fn (): array => $this->reconcileForTenant($tenantId)
                );
                $matchedTotal += $matched;
                $unmatchedTotal += $unmatched;
            }

            // Tetap dukung baris legacy single-school (tenant_id = null) secara terpisah.
            [$matchedNull, $unmatchedNull] = TenantContext::run(
                null,
                fn (): array => $this->reconcileForTenant(null)
            );
            $matchedTotal += $matchedNull;
            $unmatchedTotal += $unmatchedNull;
        }

        $this->info("Rekonsiliasi selesai: {$matchedTotal} siswa berhasil dihubungkan, {$unmatchedTotal} siswa tidak cocok.");

        return self::SUCCESS;
    }

    private function resolveTenant(string $identifier): ?Tenant
    {
        if (ctype_digit($identifier)) {
            return Tenant::query()->find((int) $identifier);
        }

        return Tenant::query()->where('subdomain', strtolower($identifier))->first();
    }

    /**
     * @return array{0: int, 1: int} [matchedCount, unmatchedCount]
     */
    private function reconcileForTenant(?int $tenantId): array
    {
        $applyTenantFilter = static function (Builder $query) use ($tenantId): Builder {
            return $tenantId !== null
                ? $query->where('tenant_id', $tenantId)
                : $query->whereNull('tenant_id');
        };

        $siswaList = $applyTenantFilter(Siswa::withoutGlobalScopes())
            ->whereNull('rombel_id')
            ->get();

        if ($siswaList->isEmpty()) {
            return [0, 0];
        }

        $matchedCount = 0;
        $unmatchedCount = 0;

        foreach ($siswaList as $siswa) {
            $rombelDapodikId = $siswa->rekaman['rombongan_belajar_id'] ?? null;
            $rombelName = $siswa->rekaman['nama_rombel'] ?? $siswa->rekaman['rombel'] ?? $siswa->rekaman['kelas'] ?? $siswa->kelas;

            $rombel = null;
            if ($rombelDapodikId) {
                $rombel = $applyTenantFilter(Rombel::withoutGlobalScopes())
                    ->where('dapodik_id', $rombelDapodikId)
                    ->where('semester_id', $siswa->semester_id)
                    ->first();
            }

            if (! $rombel && $rombelName) {
                $rombel = $applyTenantFilter(Rombel::withoutGlobalScopes())
                    ->where('nama_rombel', $rombelName)
                    ->where('semester_id', $siswa->semester_id)
                    ->first();

                if (! $rombel) {
                    $rombel = $applyTenantFilter(Rombel::withoutGlobalScopes())
                        ->where('nama_rombel', 'like', '%'.$rombelName.'%')
                        ->where('semester_id', $siswa->semester_id)
                        ->first();
                }
            }

            if ($rombel) {
                $siswa->update([
                    'rombel_id' => $rombel->id,
                    'guru_id' => $rombel->guru_id ?? $siswa->guru_id,
                    'kelas' => $rombel->nama_rombel,
                ]);
                $matchedCount++;
            } else {
                $unmatchedCount++;
            }
        }

        return [$matchedCount, $unmatchedCount];
    }
}
