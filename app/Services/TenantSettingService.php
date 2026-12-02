<?php

namespace App\Services;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyimpanan pengaturan aplikasi per-tenant berbasis DB (`tenant_settings`)
 * dengan dual-read fallback ke berkas JSON lama (`settings.json` / `settings-t{id}.json`).
 *
 * Guardrails:
 * - Hanya meng-cache array/skalar pada `app_settings:{scope}` (tidak pernah Eloquent Model).
 * - Kompatibel SQLite & PostgreSQL 16 (tanpa SQL khusus PostgreSQL).
 * - Pada mode multi-tenant tanpa TenantContext aktif, baca/tulis ditolak agar tidak bocor.
 */
class TenantSettingService
{
    public const CACHE_TTL_SECONDS = 300;

    public const TABLE = 'tenant_settings';

    public function scope(?int $tenantId = null): string
    {
        if ($tenantId !== null) {
            return 't'.$tenantId;
        }

        return TenantContext::check() ? 't'.TenantContext::id() : 'single';
    }

    public function cacheKey(string $scope): string
    {
        return 'app_settings:'.$scope;
    }

    public function legacyJsonPath(string $scope): string
    {
        if ($scope === 'single') {
            return storage_path('app/settings.json');
        }

        return storage_path('app/settings-'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope).'.json');
    }

    public function isContextBlocked(?int $explicitTenantId = null): bool
    {
        if ($explicitTenantId !== null) {
            return false;
        }

        $hasTenantContext = TenantContext::check();
        $isMultiSchool = $hasTenantContext
            || (bool) config('simantap.multi_tenant_enabled', false)
            || Tenant::hasAnyTenant();

        return $isMultiSchool && ! $hasTenantContext;
    }

    /**
     * Ambil seluruh setting untuk scope aktif (DB-first + dual-read fallback JSON lama).
     *
     * @return array<string, mixed>
     */
    public function all(?int $tenantId = null): array
    {
        if ($this->isContextBlocked($tenantId)) {
            return [];
        }

        $scope = $this->scope($tenantId);
        $cacheKey = $this->cacheKey($scope);

        $cached = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($scope): array {
            $jsonSettings = $this->readLegacyJson($scope);
            $dbSettings = $this->readFromDb($scope);

            // Dual-read: nilai dari DB selalu menimpa JSON lama, namun key yang
            // belum dimigrasi (mis. active_semester_id) tetap terbaca aman.
            return array_merge($jsonSettings, $dbSettings);
        });

        return is_array($cached) ? $cached : [];
    }

    public function get(string $key, mixed $default = null, ?int $tenantId = null): mixed
    {
        if ($this->isContextBlocked($tenantId)) {
            return $default;
        }

        return data_get($this->all($tenantId), $key, $default);
    }

    /**
     * Simpan pasangan key => value ke tabel `tenant_settings`.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(array $values, ?int $tenantId = null): bool
    {
        if ($this->isContextBlocked($tenantId)) {
            return false;
        }

        $resolvedTenantId = $tenantId ?? (TenantContext::check() ? (int) TenantContext::id() : null);
        $scope = $this->scope($resolvedTenantId);
        $cacheKey = $this->cacheKey($scope);

        if ($this->tableReady()) {
            $now = now();
            DB::transaction(function () use ($values, $resolvedTenantId, $scope, $now): void {
                foreach ($values as $k => $v) {
                    $key = trim((string) $k);
                    if ($key === '') {
                        continue;
                    }

                    $encoded = json_encode($v, JSON_UNESCAPED_UNICODE);

                    DB::table(self::TABLE)->updateOrInsert(
                        ['scope' => $scope, 'key' => $key],
                        [
                            'tenant_id' => $resolvedTenantId,
                            'value' => $encoded === false ? 'null' : $encoded,
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            });
        } else {
            // Fallback aman bila dipanggil sebelum migrasi dijalankan.
            $merged = array_merge($this->readLegacyJson($scope), $values);
            $path = $this->legacyJsonPath($scope);
            $dir = dirname($path);
            if (! is_dir($dir)) {
                mkdir($dir, 0750, true);
            }
            file_put_contents($path, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        }

        Cache::forget($cacheKey);

        return true;
    }

    /**
     * Statistik status sumber setting untuk scope tertentu (bukti migrasi DB).
     *
     * @return array{scope: string, db_count: int, json_count: int, json_only_keys: array<int, string>, json_exists: bool}
     */
    public function stats(?int $tenantId = null): array
    {
        $scope = $this->scope($tenantId);
        $json = $this->readLegacyJson($scope);
        $db = $this->readFromDb($scope);

        return [
            'scope' => $scope,
            'db_count' => count($db),
            'json_count' => count($json),
            'json_only_keys' => array_values(array_diff(array_keys($json), array_keys($db))),
            'json_exists' => file_exists($this->legacyJsonPath($scope)),
        ];
    }

    /**
     * Migrasi berkas JSON lama ke tabel `tenant_settings` untuk satu scope.
     *
     * @return array{scope: string, tenant_id: int|null, json_count: int, migrated: int, skipped: int, total_db: int}
     */
    public function migrateScopeFromJson(string $scope, ?int $tenantId, bool $dryRun = false, bool $overwrite = false): array
    {
        $json = $this->readLegacyJson($scope);
        $existingDb = $this->readFromDb($scope);

        $toWrite = [];
        $skipped = 0;

        foreach ($json as $key => $value) {
            $k = trim((string) $key);
            if ($k === '') {
                continue;
            }
            if (! $overwrite && array_key_exists($k, $existingDb)) {
                $skipped++;

                continue;
            }
            $toWrite[$k] = $value;
        }

        if (! $dryRun && $toWrite !== []) {
            $now = now();
            DB::transaction(function () use ($toWrite, $tenantId, $scope, $now): void {
                foreach ($toWrite as $k => $v) {
                    $encoded = json_encode($v, JSON_UNESCAPED_UNICODE);
                    DB::table(self::TABLE)->updateOrInsert(
                        ['scope' => $scope, 'key' => $k],
                        [
                            'tenant_id' => $tenantId,
                            'value' => $encoded === false ? 'null' : $encoded,
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            });
            Cache::forget($this->cacheKey($scope));
        }

        $finalDbCount = $dryRun
            ? count(array_merge($existingDb, $toWrite))
            : count($this->readFromDb($scope));

        return [
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'json_count' => count($json),
            'migrated' => count($toWrite),
            'skipped' => $skipped,
            'total_db' => $finalDbCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readLegacyJson(string $scope): array
    {
        $path = $this->legacyJsonPath($scope);
        if (! file_exists($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function readFromDb(string $scope): array
    {
        if (! $this->tableReady()) {
            return [];
        }

        $rows = DB::table(self::TABLE)
            ->where('scope', $scope)
            ->get(['key', 'value']);

        $result = [];
        foreach ($rows as $row) {
            $raw = $row->value;
            $result[(string) $row->key] = $raw === null
                ? null
                : json_decode((string) $raw, true);
        }

        return $result;
    }

    private function tableReady(): bool
    {
        try {
            return Schema::hasTable(self::TABLE);
        } catch (\Throwable) {
            return false;
        }
    }
}
