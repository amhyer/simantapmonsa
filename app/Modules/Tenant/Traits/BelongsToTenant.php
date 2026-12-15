<?php

namespace App\Modules\Tenant\Traits;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $contextId = TenantContext::id();

            // Saat konteks sekolah aktif, tenant_id selalu mengikuti konteks.
            // Mass assignment tidak boleh membuat data milik sekolah lain.
            // Di luar konteks (job/command/seed), tenant_id eksplisit tetap diizinkan.
            if ($contextId !== null) {
                $model->setAttribute('tenant_id', $contextId);
            }
        });

        static::updating(function (Model $model): void {
            $contextId = TenantContext::id();

            // Data yang sudah dimiliki satu sekolah tidak boleh dipindahkan
            // ke sekolah lain lewat update biasa saat konteks sedang aktif.
            if ($contextId !== null && $model->isDirty('tenant_id')) {
                $model->setAttribute('tenant_id', $contextId);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
