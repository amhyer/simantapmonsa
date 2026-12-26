<?php

namespace App\Console\Concerns;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\TenantMode;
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
        $option = $this->option('tenant');
        $contextId = TenantContext::id();
        $pilihanTenant = trim((string) ($option ?? $contextId));

        if ($option !== null || $contextId !== null) {
            if (! ctype_digit($pilihanTenant) || (int) $pilihanTenant < 1) {
                $this->error('Opsi --tenant harus berupa ID sekolah (angka).');

                return Command::FAILURE;
            }

            if ($contextId !== null && (int) $pilihanTenant !== $contextId) {
                $this->error('Opsi --tenant berbeda dari konteks sekolah aktif.');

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

        $tenantAktif = Tenant::query()->where('aktif', true)->limit(2)->pluck('id');

        if ($tenantAktif->count() === 1) {
            return (int) TenantContext::run((int) $tenantAktif->first(), $callback);
        }

        if ($tenantAktif->count() > 1) {
            $this->error('Ada lebih dari satu sekolah aktif. Jalankan dengan --tenant=ID agar data tidak tercampur.');

            return Command::FAILURE;
        }

        if (TenantMode::isMultiSchool()) {
            $this->error('Tidak ada sekolah aktif untuk menjalankan perintah.');

            return Command::FAILURE;
        }

        return (int) $callback();
    }
}
