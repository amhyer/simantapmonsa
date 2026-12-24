<?php

namespace App\Modules\Tenant\Traits;

use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Tabel anak tanpa tenant_id mengikuti sekolah pemilik relasi induk. */
trait BelongsToTenantThroughParent
{
    public static function bootBelongsToTenantThroughParent(): void
    {
        static::addGlobalScope('parentTenant', function (Builder $query): void {
            $tenant = TenantContext::id();
            if ($tenant === null) {
                return;
            }
            foreach (static::TENANT_PARENTS as $column => $table) {
                $query->whereIn($query->getModel()->qualifyColumn($column),
                    DB::table($table)->select('id')->where('tenant_id', $tenant));
            }
        });

        static::saving(function (Model $model): void {
            $tenant = TenantContext::id();
            if ($tenant === null) {
                return;
            }
            foreach (static::TENANT_PARENTS as $column => $table) {
                $ids = [$model->getAttribute($column)];
                if ($model->exists && $model->isDirty($column)) {
                    $ids[] = $model->getOriginal($column);
                }
                abort_unless(DB::table($table)->where('tenant_id', $tenant)
                    ->whereIn('id', $ids)->count() === count(array_unique($ids)), 404);
            }
        });
    }
}
