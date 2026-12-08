<?php

namespace App\Services;

use App\Models\Semester;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Satu sumber kebenaran untuk semester aktif per sekolah (tenant).
 *
 * Menyimpan hanya ID skalar `active_semester_id` pada tabel `settings`
 * per tenant (bukan model Eloquent di cache).
 */
class SemesterAktifService
{
    public const SETTING_KEY = 'active_semester_id';

    public const SUMBER_MANUAL = 'manual';

    public const SUMBER_DAPODIK = 'dapodik';

    /**
     * Ambil semester aktif sekolah. Jika belum diatur atau tidak valid,
     * kembali ke semester dengan kode `semester_id` terbaru.
     */
    public function current(?int $tenantId = null): ?Semester
    {
        if (! Schema::hasTable('semesters')) {
            return null;
        }

        if ($tenantId !== null) {
            return TenantContext::run($tenantId, fn (): ?Semester => $this->resolveCurrentForActiveContext());
        }

        return $this->resolveCurrentForActiveContext();
    }

    public function currentId(?int $tenantId = null): ?int
    {
        $semester = $this->current($tenantId);

        return $semester !== null ? (int) $semester->id : null;
    }

    /**
     * Kembalikan periode default dalam format tahun ajaran & semester (Ganjil/Genap).
     *
     * @return array{tahun_ajaran: string, semester: string}|null
     */
    public function currentPeriode(?int $tenantId = null): ?array
    {
        $semester = $this->current($tenantId);
        if (! $semester || empty($semester->tahun_ajaran)) {
            return null;
        }

        return [
            'tahun_ajaran' => trim((string) $semester->tahun_ajaran),
            'semester' => stripos((string) $semester->nama_semester, 'genap') !== false ? 'Genap' : 'Ganjil',
        ];
    }

    /**
     * Aktifkan semester untuk sekolah saat ini, bersihkan cache label,
     * dan catat ke log aktivitas.
     */
    public function activate(Semester $semester, string $sumber = self::SUMBER_MANUAL): Semester
    {
        if (! in_array($sumber, [self::SUMBER_MANUAL, self::SUMBER_DAPODIK], true)) {
            throw new InvalidArgumentException("Sumber aktivasi semester tidak valid: {$sumber}");
        }

        $tenantId = $semester->tenant_id !== null
            ? (int) $semester->tenant_id
            : TenantContext::id();

        $sebelumnya = $this->current($tenantId);

        $write = function () use ($semester, $tenantId): void {
            $this->writeSetting((int) $semester->id, $tenantId);
            forgetSemesterAktifLabelCache($tenantId);
        };

        if ($tenantId !== null && TenantContext::id() !== $tenantId) {
            TenantContext::run($tenantId, $write);
        } else {
            $write();
        }

        AktivitasService::log(
            'ubah',
            'Aktivasi Semester Aktif',
            "Semester {$semester->label} ({$semester->semester_id}) diaktifkan melalui {$sumber}.",
            'semester',
            (int) $semester->id,
            $sebelumnya ? ['semester_id' => $sebelumnya->semester_id, 'label' => $sebelumnya->label] : null,
            ['semester_id' => $semester->semester_id, 'label' => $semester->label, 'sumber' => $sumber],
        );

        return $semester;
    }

    /**
     * Bersihkan pointer semester aktif jika semester yang dihapus sedang aktif.
     */
    public function clearIfActive(Semester $semester): void
    {
        $tenantId = $semester->tenant_id !== null
            ? (int) $semester->tenant_id
            : TenantContext::id();

        $clear = function () use ($semester, $tenantId): void {
            if ((int) setting(self::SETTING_KEY) === (int) $semester->id) {
                $this->writeSetting(null, $tenantId);
            }
            forgetSemesterAktifLabelCache($tenantId);
        };

        if ($tenantId !== null && TenantContext::id() !== $tenantId) {
            TenantContext::run($tenantId, $clear);
        } else {
            $clear();
        }
    }

    private function writeSetting(?int $semesterId, ?int $tenantId): void
    {
        $scope = tenantCacheScope($tenantId);
        $settingsBase = config('simantap.settings_storage_path') ?: storage_path('app');
        $path = $scope === 'single'
            ? $settingsBase.'/settings.json'
            : $settingsBase.'/settings-'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope).'.json';
        $cacheKey = 'app_settings:'.$scope;

        $settings = file_exists($path)
            ? (json_decode((string) file_get_contents($path), true) ?? [])
            : [];

        $settings[self::SETTING_KEY] = $semesterId;

        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        Cache::forget($cacheKey);
    }

    private function resolveCurrentForActiveContext(): ?Semester
    {
        $activeId = setting(self::SETTING_KEY);
        if (is_numeric($activeId) && (int) $activeId > 0) {
            $active = Semester::query()->whereKey((int) $activeId)->first();
            if ($active instanceof Semester) {
                return $active;
            }
        }

        return Semester::query()
            ->orderByDesc('semester_id')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Cari semester berdasarkan id tanpa melepas isolasi tenant secara sembarangan.
     */
    public function findForTenant(int $semesterId, ?int $tenantId = null): ?Semester
    {
        if ($tenantId !== null) {
            return Semester::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)
                ->whereKey($semesterId)
                ->first();
        }

        return Semester::query()->whereKey($semesterId)->first();
    }
}
