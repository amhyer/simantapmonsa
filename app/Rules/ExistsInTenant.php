<?php

namespace App\Rules;

use App\Modules\Tenant\Contexts\TenantContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Helper aturan validasi `exists` yang sadar-tenant menggunakan `TenantContext`.
 *
 * - Untuk tabel yang memiliki kolom `tenant_id` langsung, gunakan `ExistsInTenant::make('siswa')`.
 * - Untuk tabel anak tanpa kolom `tenant_id` (mis. `tryout_subjects`, `tryout_questions`),
 *   gunakan `ExistsInTenant::viaRelation(Subject::class, 'package')` agar isolasi tetap
 *   ditegakkan lewat relasi induk yang sah tanpa memaksakan kolom baru.
 * - Pada mode satu sekolah (`SIMANTAP_MULTI_TENANT=false`, `TenantContext::check() === false`),
 *   perilaku identik dengan `exists:` biasa.
 */
class ExistsInTenant implements ValidationRule
{
    /**
     * @param  class-string<Model>  $modelClass
     */
    private function __construct(
        private readonly string $modelClass,
        private readonly string $relationPath,
        private readonly string $column = 'id',
    ) {}

    /**
     * Buat aturan `Rule::exists` ter-scope `tenant_id` untuk tabel yang memiliki kolom `tenant_id`.
     */
    public static function make(string $table, string $column = 'id'): Exists
    {
        $rule = Rule::exists($table, $column);

        if (TenantContext::check()) {
            $tenantId = TenantContext::id();
            $rule->where(fn ($query) => $query->where('tenant_id', $tenantId));
        }

        return $rule;
    }

    /**
     * Buat aturan validasi `exists` ter-scope tenant lewat relasi Eloquent (untuk tabel anak tanpa `tenant_id`).
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function viaRelation(string $modelClass, string $relationPath, string $column = 'id'): self
    {
        return new self($modelClass, $relationPath, $column);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        /** @var Builder<Model> $query */
        $query = ($this->modelClass)::query()->where($this->column, $value);

        if (TenantContext::check()) {
            $tenantId = TenantContext::id();
            $query->whereHas($this->relationPath, function (Builder $relationQuery) use ($tenantId): void {
                $relationQuery->where('tenant_id', $tenantId);
            });
        }

        if (! $query->exists()) {
            $fail(__('validation.exists', ['attribute' => $attribute]));
        }
    }
}
