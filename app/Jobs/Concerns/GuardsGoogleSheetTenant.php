<?php

namespace App\Jobs\Concerns;

use App\Models\SekolahSettings;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\TenantMode;
use Illuminate\Database\Eloquent\Model;

trait GuardsGoogleSheetTenant
{
    private function hasValidSheetTenant(): bool
    {
        if ($this->tenantId === null) {
            return ! TenantMode::isMultiSchool();
        }

        return Tenant::query()->whereKey($this->tenantId)->where('aktif', true)->exists();
    }

    private function belongsToSheetTenant(Model $model): bool
    {
        $owner = $model->getAttribute('tenant_id');

        return $owner === null
            ? $this->tenantId === null
            : (int) $owner === $this->tenantId;
    }

    private function spreadsheetIdForTenant(): ?string
    {
        if (TenantContext::id() !== $this->tenantId) {
            return null;
        }

        $settings = SekolahSettings::query()->where('tenant_id', $this->tenantId)->first();
        if (! $settings || ! $this->belongsToSheetTenant($settings)) {
            return null;
        }

        $sheet = $settings->pengaturan['google_sheet'] ?? null;
        if (! is_array($sheet) || empty($sheet['terhubung']) || ! is_string($sheet['spreadsheet_id'] ?? null)) {
            return null;
        }

        $id = trim($sheet['spreadsheet_id']);

        return $id !== '' ? $id : null;
    }
}
