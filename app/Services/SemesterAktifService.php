<?php

namespace App\Services;

use App\Models\Ptk;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Support\SchemaTableCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
        if (! SchemaTableCache::has('semesters')) {
            return null;
        }

        if ($tenantId !== null) {
            return TenantContext::run($tenantId, fn (): ?Semester => $this->resolveCurrentForActiveContext());
        }

        return $this->resolveCurrentForActiveContext();
    }

    public function currentId(?int $tenantId = null): ?int
    {
        $scope = tenantCacheScope($tenantId);

        return SchemaTableCache::remember('semester_current_id', $scope, function () use ($tenantId): ?int {
            $semester = $this->current($tenantId);

            return $semester !== null ? (int) $semester->id : null;
        });
    }

    /**
     * Pastikan sekolah (tenant) baru langsung memiliki 1 semester awal sesuai
     * kalender pendidikan berjalan (Ganjil Jul–Des / Genap Jan–Jun).
     */
    public function ensureInitialSemesterForTenant(int $tenantId): ?Semester
    {
        if (! SchemaTableCache::has('semesters')) {
            return null;
        }

        $existing = Semester::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->orderByDesc('semester_id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $now = now();
        $isGanjil = $now->month >= 7;
        $startYear = $isGanjil ? $now->year : $now->year - 1;
        $semesterCode = $startYear.($isGanjil ? '1' : '2');
        $tahunAjaran = $startYear.'/'.($startYear + 1);
        $namaSemester = $isGanjil ? 'ganjil' : 'genap';

        return TenantContext::run($tenantId, fn (): Semester => Semester::firstOrCreate(
            [
                'semester_id' => $semesterCode,
            ],
            [
                'tahun_ajaran' => $tahunAjaran,
                'nama_semester' => $namaSemester,
            ]
        ));
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query, ?string $table = null, ?int $semesterId = null): Builder
    {
        $activeId = $semesterId ?? $this->currentId();
        if ($activeId === null) {
            return $query;
        }

        $col = $table !== null ? "{$table}.semester_id" : 'semester_id';

        return $query->where(function (Builder $q) use ($col, $activeId): void {
            $q->where($col, $activeId)->orWhereNull($col);
        });
    }

    /**
     * Filter query Siswa untuk semester aktif: cocokkan `siswa.semester_id`
     * ATAU riwayat `nilai_erapor` pada semester tersebut (karena tabel `siswa`
     * menyimpan 1 baris per siswa sehingga `semester_id` hanya mencatat semester terakhir).
     *
     * @param  Builder<Siswa>  $query
     * @return Builder<Siswa>
     */
    public function scopeSiswa(Builder $query, ?int $semesterId = null): Builder
    {
        $activeId = $semesterId ?? $this->currentId();
        if ($activeId === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($activeId): void {
            $q->where('siswa.semester_id', $activeId)
                ->orWhereNull('siswa.semester_id')
                ->orWhereExists(function ($sub) use ($activeId): void {
                    $sub->selectRaw('1')
                        ->from('nilai_erapor')
                        ->whereColumn('nilai_erapor.siswa_id', 'siswa.id')
                        ->where('nilai_erapor.semester_id', $activeId);
                });
        });
    }

    /**
     * Ambil PTK untuk semester aktif. Jika semester aktif memiliki data PTK,
     * tampilkan hanya semester tersebut; jika kosong (misal semester lampau
     * sebelum PTK ditarik ulang), fallback ke PTK unik sekolah (by dapodik_id).
     *
     * @return Collection<int, Ptk>
     */
    public function ptkForActiveSemester(?int $semesterId = null): Collection
    {
        $activeId = $semesterId ?? $this->currentId();
        if ($activeId !== null && Ptk::where('semester_id', $activeId)->exists()) {
            return $this->scope(Ptk::with('semester'), null, $activeId)
                ->orderBy('nama')
                ->get();
        }

        return Ptk::with('semester')
            ->orderByDesc('semester_id')
            ->orderBy('nama')
            ->get()
            ->unique(fn ($p) => ! empty($p->dapodik_id) ? 'dapodik:'.$p->dapodik_id : 'id:'.$p->id)
            ->sortBy(fn ($p) => mb_strtolower((string) $p->nama))
            ->values();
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
            SchoolDataAvailabilityService::forget($tenantId);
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
     * Aktifkan semester secara otomatis (mis. pasca sinkron Dapodik penuh)
     * HANYA jika kode semester lebih baru dari semester aktif saat ini.
     * Menarik ulang semester lama tidak pernah menurunkan semester aktif.
     *
     * @return array{activated: bool, semester_id: string, label: string, previous_label: ?string, message: ?string}
     */
    public function activateIfNewer(Semester $semester, string $sumber = self::SUMBER_DAPODIK): array
    {
        $tenantId = $semester->tenant_id !== null
            ? (int) $semester->tenant_id
            : TenantContext::id();

        $check = function () use ($semester): array {
            $activeId = setting(self::SETTING_KEY);
            $current = (is_numeric($activeId) && (int) $activeId > 0)
                ? Semester::query()->whereKey((int) $activeId)->first()
                : Semester::query()
                    ->whereKeyNot($semester->id)
                    ->orderByDesc('semester_id')
                    ->orderByDesc('id')
                    ->first();

            $newCode = self::numericCode((string) $semester->semester_id);
            $curCode = $current instanceof Semester ? self::numericCode((string) $current->semester_id) : 0;

            return [
                'current' => $current,
                'should_activate' => $current === null || $newCode > $curCode,
            ];
        };

        $eval = ($tenantId !== null && TenantContext::id() !== $tenantId)
            ? TenantContext::run($tenantId, $check)
            : $check();

        /** @var Semester|null $current */
        $current = $eval['current'];
        if (! $eval['should_activate']) {
            return [
                'activated' => false,
                'semester_id' => (string) $semester->semester_id,
                'label' => $semester->label,
                'previous_label' => $current?->label,
                'message' => null,
            ];
        }

        $this->activate($semester, $sumber);

        return [
            'activated' => true,
            'semester_id' => (string) $semester->semester_id,
            'label' => $semester->label,
            'previous_label' => $current?->label,
            'message' => "Semester aktif otomatis diperbarui ke {$semester->label} ({$semester->semester_id}) dari sinkronisasi Dapodik.",
        ];
    }

    private static function numericCode(string $semesterId): int
    {
        return (int) preg_replace('/\D/', '', $semesterId);
    }

    /**
     * Tutup/kunci semester sehingga tidak dapat lagi diubah oleh jalur tulis nilai.
     *
     * Menggunakan transaksi + `lockForUpdate()` (`SELECT ... FOR UPDATE`) agar saling
     * eksklusif dengan `sharedLock()` (`FOR SHARE`) di `SemesterGuard` (menutup celah TOCTOU).
     */
    public function close(Semester $semester, User $actor): Semester
    {
        return DB::transaction(function () use ($semester, $actor): Semester {
            /** @var Semester $locked */
            $locked = Semester::withoutGlobalScope(TenantScope::class)
                ->whereKey($semester->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'dikunci_at' => now(),
                'dikunci_oleh' => $actor->id,
            ])->save();

            AktivitasService::log(
                'ubah',
                'Tutup Semester',
                "Semester {$locked->label} ({$locked->semester_id}) ditutup/dikunci oleh {$actor->nama_lengkap}.",
                'semester',
                (int) $locked->id,
                ['dikunci_at' => null],
                ['dikunci_at' => $locked->dikunci_at?->toIso8601String(), 'dikunci_oleh' => $actor->id],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Buka kembali semester yang sebelumnya ditutup (wajib menyertakan alasan audit).
     */
    public function reopen(Semester $semester, User $actor, string $alasan): Semester
    {
        $alasanBersih = trim($alasan);
        if ($alasanBersih === '') {
            throw new InvalidArgumentException('Alasan pembukaan kembali semester wajib diisi.');
        }

        return DB::transaction(function () use ($semester, $actor, $alasanBersih): Semester {
            /** @var Semester $locked */
            $locked = Semester::withoutGlobalScope(TenantScope::class)
                ->whereKey($semester->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lama = [
                'dikunci_at' => $locked->dikunci_at?->toIso8601String(),
                'dikunci_oleh' => $locked->dikunci_oleh,
            ];

            $locked->forceFill([
                'dikunci_at' => null,
                'dikunci_oleh' => null,
                'alasan_buka_kunci' => $alasanBersih,
            ])->save();

            AktivitasService::log(
                'ubah',
                'Buka Kembali Semester',
                "Semester {$locked->label} ({$locked->semester_id}) dibuka kembali oleh {$actor->nama_lengkap}. Alasan: {$alasanBersih}",
                'semester',
                (int) $locked->id,
                $lama,
                ['dikunci_at' => null, 'alasan_buka_kunci' => $alasanBersih],
            );

            return $locked->fresh() ?? $locked;
        });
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
        SchemaTableCache::forget('app_settings', $scope);
        SchemaTableCache::forget('semester_current_id', $scope);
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
