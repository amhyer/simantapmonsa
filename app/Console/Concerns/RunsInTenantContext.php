<?php

namespace App\Console\Concerns;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Menjalankan command Artisan di dalam konteks tenant yang terisolasi.
 */
trait RunsInTenantContext
{
    /**
     * @param  callable(): int  $callback
     */
    protected function runInTenantContext(callable $callback): int
    {
        if (TenantContext::check()) {
            return (int) $callback();
        }

        $pilihanTenant = $this->hasOption('tenant') ? trim((string) $this->option('tenant')) : '';

        if ($pilihanTenant !== '') {
            if (! ctype_digit($pilihanTenant)) {
                $this->error('Opsi --tenant harus berupa ID sekolah (angka).');

                return Command::FAILURE;
            }

            $tenant = Tenant::query()->whereKey((int) $pilihanTenant)->first();
            if (! $tenant) {
                $this->error('Sekolah (tenant) dengan ID '.$pilihanTenant.' tidak ditemukan.');

                return Command::FAILURE;
            }

            if (! $tenant->aktif) {
                $this->error('Sekolah '.$tenant->nama_sekolah.' sedang tidak aktif.');

                return Command::FAILURE;
            }

            return (int) TenantContext::run((int) $tenant->id, $callback);
        }

        $tenantAktif = Tenant::query()->where('aktif', true)->pluck('id');

        if ($tenantAktif->count() === 1) {
            return (int) TenantContext::run((int) $tenantAktif->first(), $callback);
        }

        if ($tenantAktif->count() > 1) {
            $this->error('Ada lebih dari satu sekolah aktif. Jalankan dengan --tenant=ID agar data tidak tercampur.');

            return Command::FAILURE;
        }

        return (int) $callback();
    }
}
