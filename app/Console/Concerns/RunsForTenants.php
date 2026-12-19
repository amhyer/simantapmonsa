<?php

namespace App\Console\Concerns;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Facades\Schema;

/**
 * Jalankan perintah console yang menyentuh data sekolah untuk setiap tenant.
 *
 * Sebelum perubahan ini, `TenantScope` yang fail-open membuat perintah tanpa
 * konteks membaca/menulis data SEMUA sekolah sekaligus. Trait ini memastikan
 * setiap sekolah diproses di dalam `TenantContext::run()` sendiri.
 *
 * Mode satu sekolah (tanpa baris tenant) tetap dijalankan sekali dengan
 * konteks null agar instalasi lama tidak berubah perilakunya.
 */
trait RunsForTenants
{
    /**
     * @return list<int|null>
     */
    protected function tenantTargets(?int $onlyTenantId = null): array
    {
        if ($onlyTenantId !== null) {
            return [$onlyTenantId];
        }

        // Samakan dengan IdentifyTenant, tetapi juga fail-safe bila tabel
        // tenants sudah berisi data meskipun flag env belum dinyalakan.
        if (! config('simantap.multi_tenant_enabled', false)
            && ! (Schema::hasTable('tenants') && Tenant::hasAnyTenant())) {
            return [null];
        }

        return Tenant::query()
            ->where('aktif', true)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  callable(int|null): bool  $callback  Kembalikan false bila gagal.
     */
    protected function runForTenants(callable $callback, ?int $onlyTenantId = null): int
    {
        if ($onlyTenantId !== null) {
            $tenantAktif = Schema::hasTable('tenants')
                && Tenant::query()
                    ->whereKey($onlyTenantId)
                    ->where('aktif', true)
                    ->exists();

            if (! $tenantAktif) {
                $this->error("Sekolah #{$onlyTenantId} tidak ditemukan atau tidak aktif.");

                return self::FAILURE;
            }
        }

        $targets = $this->tenantTargets($onlyTenantId);

        if ($targets === []) {
            $this->warn('Tidak ada sekolah aktif untuk diproses.');

            return self::SUCCESS;
        }

        $gagal = 0;
        $tampilkanJudul = count($targets) > 1;

        foreach ($targets as $tenantId) {
            if ($tampilkanJudul) {
                $this->newLine();
                $this->info($tenantId === null ? 'Sekolah tunggal' : "Sekolah #{$tenantId}");
            }

            $berhasil = TenantContext::run($tenantId, fn (): bool => $callback($tenantId));

            if (! $berhasil) {
                $gagal++;
            }
        }

        if ($tampilkanJudul) {
            $this->newLine();
            $this->info(sprintf(
                'Selesai: %d sekolah diproses, %d gagal.',
                count($targets),
                $gagal,
            ));
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
