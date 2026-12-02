<?php

namespace App\Console\Commands\Concerns;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Facades\Schema;

/**
 * Helper bersama untuk menjalankan Artisan command secara terisolasi per tenant.
 *
 * - Dengan `--tenant=<id|subdomain>`: hanya memproses tenant tersebut.
 * - Tanpa `--tenant`: iterasi tiap tenant di dalam `TenantContext::run(...)`
 *   (dan bila tabel `tenants` kosong / mode satu sekolah, berjalan sekali dengan konteks `null`).
 */
trait RunsPerTenant
{
    /**
     * @param  callable(?int): int  $callback
     */
    protected function runInTenantScope(callable $callback): int
    {
        $tenantOption = $this->hasOption('tenant') ? $this->option('tenant') : null;
        if ($tenantOption !== null && trim((string) $tenantOption) !== '') {
            $tenant = $this->resolveTenantOption(trim((string) $tenantOption));
            if (! $tenant) {
                $this->error("Tenant '{$tenantOption}' tidak ditemukan.");

                return self::FAILURE;
            }

            return (int) TenantContext::run((int) $tenant->id, fn (): int => $callback((int) $tenant->id));
        }

        if (TenantContext::check()) {
            return (int) $callback(TenantContext::id());
        }

        $tenantIds = Schema::hasTable('tenants')
            ? Tenant::query()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        if ($tenantIds === []) {
            return (int) TenantContext::run(null, fn (): int => $callback(null));
        }

        $overall = self::SUCCESS;
        foreach ($tenantIds as $tenantId) {
            $code = (int) TenantContext::run($tenantId, fn (): int => $callback($tenantId));
            if ($code !== self::SUCCESS) {
                $overall = $code;
            }
        }

        return $overall;
    }

    protected function resolveTenantOption(string $identifier): ?Tenant
    {
        if (ctype_digit($identifier)) {
            return Tenant::query()->find((int) $identifier);
        }

        return Tenant::query()->where('subdomain', strtolower($identifier))->first();
    }
}
