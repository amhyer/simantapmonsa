<?php

namespace App\Services\Tenant;

/**
 * Satu sumber kebenaran untuk sekolah (tenant) yang boleh diakses pengawas.
 *
 * Aturan ini sebelumnya ditulis ganda di {@see \App\Http\Middleware\IdentifyTenant}
 * dan {@see \App\Http\Middleware\EnsureSchoolContext} sehingga rawan berbeda.
 *
 * Pengawas boleh mengakses:
 * 1. Sekolah asalnya (`users.tenant_id`).
 * 2. Sekolah binaan yang tercatat di `users.terhubung_dengan`.
 */
class PengawasTenantAccess
{
    /**
     * Semua ID sekolah yang boleh diakses pengawas, tanpa duplikat.
     *
     * @return array<int, int>
     */
    public static function allowedTenantIds(object $pengawas): array
    {
        $ids = [];

        $homeTenantId = $pengawas->tenant_id ?? null;
        if ($homeTenantId !== null && is_numeric($homeTenantId)) {
            $ids[] = (int) $homeTenantId;
        }

        $linked = $pengawas->terhubung_dengan ?? null;
        if (is_array($linked)) {
            foreach ($linked as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /** Apakah pengawas boleh mengakses sekolah tertentu. */
    public static function allowsTenant(object $pengawas, ?int $tenantId): bool
    {
        return $tenantId !== null
            && in_array($tenantId, self::allowedTenantIds($pengawas), true);
    }

    /** Apakah pengawas sama sekali belum terhubung ke sekolah mana pun. */
    public static function hasNoTenant(object $pengawas): bool
    {
        return self::allowedTenantIds($pengawas) === [];
    }

    /**
     * Sekolah binaan yang dipilih pada sesi, hanya bila masih diizinkan.
     *
     * Nilai sesi yang tidak valid atau bukan sekolah binaan akan diabaikan,
     * sehingga pengawas tidak bisa berpindah ke sekolah lain lewat sesi.
     */
    public static function activeTenantId(object $pengawas, mixed $sessionValue): ?int
    {
        if (! is_numeric($sessionValue)) {
            return null;
        }

        $tenantId = (int) $sessionValue;

        return self::allowsTenant($pengawas, $tenantId) ? $tenantId : null;
    }
}
