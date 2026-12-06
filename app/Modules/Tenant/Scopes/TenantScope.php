<?php

namespace App\Modules\Tenant\Scopes;

use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global Scope isolasi data multi-tenant (single-database).
 *
 * Saat `TenantContext` aktif, setiap query otomatis diberi klausa
 * `WHERE <tabel>.tenant_id = <current_tenant_id>` sehingga kebocoran data
 * lintas sekolah (cross-tenant leak) dicegah di level ORM.
 *
 * Kontrak fail-open yang disengaja: tanpa konteks tenant scope ini tidak
 * menyaring apa pun. Konteks tanpa tenant adalah wilayah super-admin,
 * console, dan job terjadwal yang memang harus melihat seluruh sekolah;
 * request sekolah selalu dipasangi konteks oleh IdentifyTenant (dan
 * ditolak 403/404/402 bila konteksnya tidak sah) SEBELUM controller
 * berjalan. Karena itu JANGAN mengubah scope ini menjadi fail-closed
 * (`1 = 0`) tanpa memisahkan jalur super-admin/console terlebih dahulu —
 * pola fail-closed hanya dipakai HasSchoolOwnership untuk tabel lama
 * yang tidak pernah diakses lintas-sekolah oleh super-admin.
 * Job antrean wajib membawa tenant_id dan menjalankan TenantContext::run.
 */
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = TenantContext::id();

        if ($tenantId !== null) {
            $builder->where($model->qualifyColumn('tenant_id'), $tenantId);
        }
    }
}
