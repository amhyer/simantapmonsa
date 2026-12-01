<?php

namespace App\Services\Presensi;

use Illuminate\Support\Facades\Cache;

/**
 * Menyimpan status progres antrean cetak kartu massal di Cache.
 *
 * Hanya menyimpan data skalar/array (tidak pernah Eloquent Model) agar aman
 * terhadap unserialize dan terisolasi per tenant.
 */
class CetakKartuMassalBatchStore
{
    public const TTL_SECONDS = 7200;

    public function scope(?int $tenantId): string
    {
        return $tenantId !== null ? 't'.$tenantId : 'single';
    }

    public function stateKey(string $batchId, ?int $tenantId): string
    {
        return 'simantap:kartu_cetak_batch:'.$this->scope($tenantId).':'.$batchId;
    }

    public function cancelKey(string $batchId, ?int $tenantId): string
    {
        return 'simantap:kartu_cetak_cancel:'.$this->scope($tenantId).':'.$batchId;
    }

    public function latestKey(?int $tenantId, int $userId, string $jenis): string
    {
        return 'simantap:kartu_cetak_latest:'.$this->scope($tenantId).':'.$userId.':'.$jenis;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function init(
        string $batchId,
        ?int $tenantId,
        int $userId,
        string $jenis,
        array $filters,
        int $total,
    ): array {
        $now = now()->toIso8601String();
        $state = [
            'batch_id' => $batchId,
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'jenis' => $jenis,
            'rombel_id' => isset($filters['rombel_id']) ? (int) $filters['rombel_id'] : null,
            'peran' => isset($filters['peran']) ? (string) $filters['peran'] : null,
            'sisi' => (string) ($filters['sisi'] ?? 'depan'),
            'status' => 'antre',
            'total' => max(0, $total),
            'diproses' => 0,
            'file_path' => null,
            'filename' => null,
            'error' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'selesai_at' => null,
        ];

        Cache::forget($this->cancelKey($batchId, $tenantId));
        Cache::put($this->stateKey($batchId, $tenantId), $state, self::TTL_SECONDS);
        Cache::put($this->latestKey($tenantId, $userId, $jenis), $batchId, self::TTL_SECONDS);

        return $state;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $batchId, ?int $tenantId): ?array
    {
        $state = Cache::get($this->stateKey($batchId, $tenantId));

        return is_array($state) ? $state : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public function update(string $batchId, ?int $tenantId, array $attributes): ?array
    {
        $current = $this->get($batchId, $tenantId);
        if ($current === null) {
            return null;
        }

        $next = array_merge($current, $attributes, [
            'updated_at' => now()->toIso8601String(),
        ]);

        Cache::put($this->stateKey($batchId, $tenantId), $next, self::TTL_SECONDS);

        return $next;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function requestCancel(string $batchId, ?int $tenantId): ?array
    {
        $current = $this->get($batchId, $tenantId);
        if ($current === null) {
            return null;
        }

        Cache::put($this->cancelKey($batchId, $tenantId), true, self::TTL_SECONDS);

        if (in_array($current['status'] ?? '', ['antre', 'memproses'], true)) {
            return $this->update($batchId, $tenantId, [
                'status' => 'dibatalkan',
                'error' => null,
            ]);
        }

        return $current;
    }

    public function isCancelled(string $batchId, ?int $tenantId): bool
    {
        if (Cache::get($this->cancelKey($batchId, $tenantId), false) === true) {
            return true;
        }

        $current = $this->get($batchId, $tenantId);

        return ($current['status'] ?? null) === 'dibatalkan';
    }

    public function latestBatchId(?int $tenantId, int $userId, string $jenis): ?string
    {
        $id = Cache::get($this->latestKey($tenantId, $userId, $jenis));

        return is_string($id) && $id !== '' ? $id : null;
    }
}
