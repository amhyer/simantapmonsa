<?php

use App\Models\PengaturanGuru;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Modules\Tenant\Support\TenantMode;
use App\Services\Platform\PlatformSettingService;
use App\Services\SemesterAktifService;
use App\Support\SchemaTableCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

if (! function_exists('tenantCacheScope')) {
    function tenantCacheScope(?int $tenantId = null): string
    {
        if ($tenantId !== null) {
            return 't'.$tenantId;
        }

        return TenantContext::check() ? 't'.TenantContext::id() : 'single';
    }
}

if (! function_exists('setting')) {
    function setting(string|array|null $key = null, mixed $default = null): mixed
    {
        $hasTenantContext = TenantContext::check();
        $isMultiSchool = $hasTenantContext
            || (bool) config('simantap.multi_tenant_enabled', false)
            || Tenant::hasAnyTenant();

        // Pada mode multi-tenant tanpa konteks sekolah aktif, jangan membaca atau
        // menulis berkas global `settings.json` agar konfigurasi tidak bocor lintas tenant.
        if ($isMultiSchool && ! $hasTenantContext) {
            if (is_array($key)) {
                return false;
            }

            return $key === null ? [] : $default;
        }

        $tenantId = $hasTenantContext ? (int) TenantContext::id() : null;
        $scope = tenantCacheScope($tenantId);
        $settingsBase = config('simantap.settings_storage_path') ?: storage_path('app');
        $path = $scope === 'single'
            ? $settingsBase.'/settings.json'
            : $settingsBase.'/settings-'.preg_replace('/[^a-zA-Z0-9_-]/', '_', $scope).'.json';
        $cacheKey = 'app_settings:'.$scope;

        $settings = SchemaTableCache::remember('app_settings', $scope, fn (): array => Cache::remember($cacheKey, 300, function () use ($tenantId, $path): array {
            if (SchemaTableCache::has('sekolah_settings')) {
                $row = SekolahSettings::withoutGlobalScope(TenantScope::class)
                    ->when(
                        $tenantId !== null,
                        fn ($q) => $q->where('tenant_id', $tenantId),
                        fn ($q) => $q->whereNull('tenant_id')
                    )
                    ->first(['pengaturan']);

                $dbSettings = is_array($row?->pengaturan) ? ($row->pengaturan['app_settings'] ?? null) : null;
                if (is_array($dbSettings)) {
                    return $dbSettings;
                }
            }

            return file_exists($path) ? (json_decode((string) file_get_contents($path), true) ?? []) : [];
        }));

        if (is_array($key)) {
            if (! auth()->check() || ! in_array(auth()->user()->peran, ['admin', 'super_admin'], true)) {
                return false;
            }
            $settings = array_merge($settings, $key);
            SchemaTableCache::forget('app_settings', $scope);

            if (SchemaTableCache::has('sekolah_settings')) {
                $row = SekolahSettings::withoutGlobalScope(TenantScope::class)
                    ->when(
                        $tenantId !== null,
                        fn ($q) => $q->where('tenant_id', $tenantId),
                        fn ($q) => $q->whereNull('tenant_id')
                    )
                    ->first();

                $pengaturan = is_array($row?->pengaturan) ? $row->pengaturan : [];
                $pengaturan['app_settings'] = $settings;

                if ($row) {
                    $row->update(['pengaturan' => $pengaturan]);
                } else {
                    SekolahSettings::withoutGlobalScope(TenantScope::class)->create([
                        'tenant_id' => $tenantId,
                        'nama_sekolah' => config('app.name', 'SIMANTAP'),
                        'pengaturan' => $pengaturan,
                    ]);
                }
            } else {
                $dir = dirname($path);
                if (! is_dir($dir)) {
                    mkdir($dir, 0750, true);
                }
                file_put_contents($path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
            }

            Cache::forget($cacheKey);

            return true;
        }

        if ($key === null) {
            return $settings;
        }

        return data_get($settings, $key, $default);
    }
}

if (! function_exists('forgetKKMCache')) {
    function forgetKKMCache(?int $guruId = null, ?int $tenantId = null): void
    {
        $scopes = ['single'];
        if ($tenantId !== null) {
            $scopes[] = 't'.$tenantId;
        }
        if (TenantContext::check()) {
            $scopes[] = 't'.TenantContext::id();
        }
        $scopes = array_values(array_unique($scopes));

        foreach ($scopes as $scope) {
            // Naikkan versi scope agar seluruh cache guru (termasuk fallback) langsung usang.
            $verKey = "kkm-ver-{$scope}";
            $nextVer = ((int) Cache::get($verKey, 1)) + 1;
            Cache::forever($verKey, $nextVer);
            Cache::forget("kkm-{$scope}-default");
            if ($guruId !== null) {
                Cache::forget("kkm-{$scope}-guru-{$guruId}");
            }
        }

        if ($guruId !== null) {
            Cache::forget('kkm-guru-'.$guruId);
        }
        Cache::forget('kkm-global');
    }
}

if (! function_exists('getKKM')) {
    function getKKM(?int $guruId = null): int
    {
        $hasTenantContext = TenantContext::check();
        $tenantId = $hasTenantContext ? (int) TenantContext::id() : null;
        $isMultiSchool = $hasTenantContext
            || (bool) config('simantap.multi_tenant_enabled', false)
            || Tenant::hasAnyTenant();

        // Di instalasi multi-tenant tanpa konteks sekolah aktif, jangan pernah
        // menarik KKM acak dari sekolah lain; bila guruId disuplai, batasi ke
        // guru itu sendiri dan tenant miliknya.
        if ($isMultiSchool && $tenantId === null) {
            if ($guruId === null) {
                return 70;
            }
            $guruTenantId = User::whereKey($guruId)->value('tenant_id');
            if ($guruTenantId === null) {
                return 70;
            }
            $tenantId = (int) $guruTenantId;
        }

        $scope = $tenantId !== null ? 't'.$tenantId : 'single';
        $ver = (int) Cache::get("kkm-ver-{$scope}", 1);

        // Cache 5 menit per scope sekolah + versi: dipanggil per-baris nilai, tanpa cache jadi N+1 query.
        if ($guruId) {
            return Cache::remember("kkm-{$scope}-v{$ver}-guru-{$guruId}", 300, function () use ($guruId, $tenantId) {
                $guruQuery = PengaturanGuru::query()->where('guru_id', $guruId);
                if ($tenantId !== null) {
                    $guruQuery->whereHas('guru', fn ($q) => $q->where('users.tenant_id', $tenantId));
                } else {
                    $guruQuery->forSchool();
                }

                $pengaturan = $guruQuery->first();
                if ($pengaturan && $pengaturan->kkm) {
                    return (int) $pengaturan->kkm;
                }

                $fallbackQuery = PengaturanGuru::query();
                if ($tenantId !== null) {
                    $fallbackQuery->whereHas('guru', fn ($q) => $q->where('users.tenant_id', $tenantId));
                } else {
                    $fallbackQuery->forSchool();
                }

                $latest = $fallbackQuery->orderByDesc('id')->first();

                return $latest && $latest->kkm ? (int) $latest->kkm : 70;
            });
        }

        return Cache::remember("kkm-{$scope}-v{$ver}-default", 300, function () use ($tenantId) {
            $fallbackQuery = PengaturanGuru::query();
            if ($tenantId !== null) {
                $fallbackQuery->whereHas('guru', fn ($q) => $q->where('users.tenant_id', $tenantId));
            } else {
                $fallbackQuery->forSchool();
            }

            $latest = $fallbackQuery->orderByDesc('id')->first();

            return $latest && $latest->kkm ? (int) $latest->kkm : 70;
        });
    }
}

if (! function_exists('sidebarRouteActive')) {
    /** Cocokkan halaman daftar/profil dengan halaman detail atau editnya,
     * tanpa mengaktifkan menu saudara seperti statistik atau daftar lain.
     */
    function sidebarRouteActive(string $route): bool
    {
        if (request()->routeIs($route)) {
            return true;
        }

        if (str_ends_with($route, '.index') || str_ends_with($route, '.show')) {
            $prefix = substr($route, 0, strrpos($route, '.'));

            if ($route === 'siswa.tka-simulasi.index') {
                return request()->routeIs(
                    'siswa.tka-simulasi.confirm',
                    'siswa.tka-simulasi.exam',
                    'siswa.tka-simulasi.result',
                    'siswa.tka-simulasi.adaptif.*'
                );
            }

            return request()->routeIs(
                $prefix.'.show',
                $prefix.'.detail',
                $prefix.'.edit',
                $prefix.'.create',
                $prefix.'.pertemuan',
                $prefix.'.tugas.*',
                $prefix.'.start',
                $prefix.'.result',
                $prefix.'.confirm',
                $prefix.'.exam'
            );
        }

        return request()->routeIs($route.'.*');
    }
}

if (! function_exists('activeAdminTab')) {
    function activeAdminTab(): string
    {
        // CBT tab
        if (request()->routeIs('admin.cbt.*', 'admin.tryout.*', 'tryout.*')) {
            return 'cbt';
        }

        // TKA tab
        if (request()->routeIs('admin.tka.*', 'admin.tka-kesiapan.*')) {
            return 'tka';
        }

        // Setup tab (Dasbor, Master Data Sekolah, Siswa, Guru, Rombel, Akun, Dapodik, Sistem)
        if (request()->routeIs(
            'admin.dashboard',
            'admin.profile',
            'admin.pemberitahuan.*',
            'admin.tagihan.*',
            'admin.sekolah.*',
            'admin.validasi-data.*',
            'admin.dapodik.*',
            'admin.users.*',
            'admin.data-pengguna.*',
            'admin.data-siswa.*',
            'admin.data-guru.*',
            'admin.edit-guru.*',
            'admin.foto-siswa.*',
            'admin.referensi.guru',
            'admin.referensi.guru.*',
            'admin.referensi.pembelajaran',
            'admin.referensi.pembelajaran.*',
            'admin.referensi.foto-siswa',
            'admin.referensi.foto-siswa.*',
            'admin.referensi.ekstrakurikuler',
            'admin.referensi.ekstrakurikuler.*',
            'admin.referensi.kelompok-mapel',
            'admin.peta-kelas.*',
            'admin.mapel.*',
            'admin.pm.*',
            'admin.semester.*',
            'admin.presensi.*',
            'admin.rapor.teknik-penilaian*',
            'admin.rapor.siswa-belajar*',
            'admin.modul.*',
            'admin.backup.*',
            'admin.api-keys.*',
            'admin.log.*',
            'admin.sheet.*'
        )) {
            return 'setup';
        }

        // E-Rapor tab
        if (request()->routeIs(
            'admin.erapor.*',
            'admin.penilaian.*',
            'admin.perkembangan.*',
            'admin.kokurikuler.*',
            'admin.transkrip.*',
            'admin.cetak.*',
            'admin.bobot.*',
            'admin.referensi.*',
            'admin.rapor.*'
        )) {
            return 'erapor';
        }

        return 'setup';
    }
}

if (! function_exists('tenantFeatureEnabled')) {
    /**
     * Periksa apakah modul layanan tertentu (erapor, cbt, ai, presensi)
     * diizinkan untuk sekolah aktif oleh Super Admin (Feature Flags).
     * Default true bila belum diset atau mode sekolah tunggal.
     */
    function tenantFeatureEnabled(string $feature, ?int $explicitTenantId = null): bool
    {
        $tid = $explicitTenantId
            ?? TenantContext::id()
            ?? (auth()->check() && auth()->user()->tenant_id !== null ? (int) auth()->user()->tenant_id : null);

        if ($tid === null) {
            return true;
        }

        try {
            if (! SchemaTableCache::has('tenants')) {
                return true;
            }

            $features = SchemaTableCache::remember('tenant_features', (string) $tid, function () use ($tid): array {
                $compute = function () use ($tid): array {
                    $raw = Tenant::query()->whereKey($tid)->value('meta');
                    $meta = is_string($raw) ? (json_decode($raw, true) ?? []) : (is_array($raw) ? $raw : []);

                    return is_array($meta['features'] ?? null) ? $meta['features'] : [];
                };

                return app()->runningUnitTests()
                    ? $compute()
                    : Cache::remember("tenant:features:{$tid}", 300, $compute);
            });

            if (! array_key_exists($feature, $features)) {
                return true;
            }

            return (bool) $features[$feature];
        } catch (Throwable) {
            return true;
        }
    }
}

if (! function_exists('modulAsesmenAktif')) {
    /**
     * Apakah modul asesmen (CBT / Tryout / TKA) dapat diakses.
     *
     * Menu CBT, Tryout dan TKA yang bergantung pada flag disembunyikan saat
     * `simantap.cbt_enabled` false. Sebagian route CBT tidak didaftarkan
     * sama sekali; middleware modul lainnya memiliki pengecualian admin.
     * TKA guru dan simulasi siswa mandiri tidak bergantung pada flag ini.
     */
    function modulAsesmenAktif(): bool
    {
        return (bool) config('simantap.cbt_enabled', false) && tenantFeatureEnabled('cbt');
    }
}

if (! function_exists('modulElearningAktif')) {
    /**
     * Apakah e-learning (Kelas Digital) tersedia di menu siswa.
     *
     * Default aktif selama rute kelas digital terdaftar dan flag tenant
     * `e-learning` tidak diset eksplisit `false` (tidak bergantung flag `cbt`).
     */
    function modulElearningAktif(?int $explicitTenantId = null): bool
    {
        return Route::has('siswa.kelas-digital.index')
            && tenantFeatureEnabled('e-learning', $explicitTenantId);
    }
}

if (! function_exists('kesiapanTkaAktif')) {
    /**
     * Apakah modul Pemantauan Kesiapan TKA aktif.
     */
    function kesiapanTkaAktif(): bool
    {
        return (bool) config('tka_kesiapan.aktif', true) && tenantFeatureEnabled('cbt');
    }
}

if (! function_exists('guruAdalahWaliKelas')) {
    /**
     * Apakah pengguna aktif (atau pengguna yang diberikan) adalah guru Wali Kelas.
     * Aman dipanggil ketika belum ada pengguna terautentikasi (mengembalikan false).
     */
    function guruAdalahWaliKelas(?User $user = null): bool
    {
        $target = $user ?? auth()->user();

        if (! $target instanceof User) {
            return false;
        }

        return $target->isWaliKelas();
    }
}

if (! function_exists('forgetSemesterAktifLabelCache')) {
    function forgetSemesterAktifLabelCache(?int $tenantId = null): void
    {
        $scope = tenantCacheScope($tenantId);
        Cache::forget('app_semester_aktif_label:v2:'.$scope);
        Cache::forget('app_semester_aktif_label:v1');
        SchemaTableCache::forget('semester_aktif_label', $scope);
    }
}

if (! function_exists('semesterAktifLabel')) {
    /**
     * Label semester dan tahun ajaran aktif untuk konteks header.
     * Hanya menyimpan string skalar di cache (bukan model Eloquent).
     */
    function semesterAktifLabel(): ?string
    {
        $scope = tenantCacheScope();
        $cacheKey = 'app_semester_aktif_label:v2:'.$scope;

        return SchemaTableCache::remember('semester_aktif_label', $scope, fn (): ?string => Cache::remember($cacheKey, 300, function () {
            try {
                if (! SchemaTableCache::has('semesters')) {
                    return null;
                }
                $semester = app(SemesterAktifService::class)->current();
                if (! $semester) {
                    return null;
                }
                $ta = $semester->tahun_ajaran ?? '';
                $smt = $semester->nama_semester ?? $semester->semester ?? '';
                $label = trim($ta.($smt ? " ({$smt})" : ''));

                return $label !== '' ? $label : null;
            } catch (Throwable) {
                return null;
            }
        }));
    }
}

if (! function_exists('labelPeran')) {
    /**
     * Terjemahkan kode peran internal menjadi label bahasa Indonesia yang ramah pengguna.
     */
    function labelPeran(?string $peran): string
    {
        return match ($peran) {
            'super_admin' => 'Super Admin',
            'admin' => 'Administrator',
            'kepsek' => 'Kepala Sekolah',
            'pengawas' => 'Pengawas Sekolah',
            'guru' => 'Guru',
            'tendik' => 'Tenaga Kependidikan',
            'siswa' => 'Peserta Didik',
            'ortu' => 'Orang Tua / Wali',
            default => $peran ? ucwords(str_replace('_', ' ', $peran)) : '',
        };
    }
}

if (! function_exists('formatAngka')) {
    /**
     * Format angka dengan pemisah ribuan titik (.) dan desimal koma (,).
     * Gaya Indonesia: 1.234,5  bukan 1,234.5
     */
    function formatAngka(float|int|null $num, int $decimals = 0): string
    {
        // avg()/sum() koleksi kosong bisa null — samakan dgn perilaku lama
        // number_format(null) yang menulis "0" (tanpa TypeError).
        $num ??= 0;
        if ($decimals > 0) {
            return number_format($num, $decimals, ',', '.');
        }

        return number_format($num, 0, ',', '.');
    }
}

if (! function_exists('platformBrandName')) {
    /**
     * Nama merek platform yang aman untuk instalasi banyak sekolah (multi-tenant).
     * Memprioritaskan pengaturan platform Super Admin (`platform_name`), lalu `APP_NAME`,
     * dan otomatis menormalkan nama warisan sekolah tunggal `SIMANTAP_MONSA` menjadi
     * `SIMANTAP` saat mode multi-sekolah aktif.
     */
    function platformBrandName(): string
    {
        $configured = trim(PlatformSettingService::get('platform_name'));
        if ($configured !== '') {
            return $configured;
        }

        $appName = trim((string) config('app.name', 'SIMANTAP'));
        if ($appName === '' || $appName === 'Laravel') {
            return 'SIMANTAP';
        }

        if (TenantMode::isMultiSchool()
            && in_array(strtoupper($appName), ['SIMANTAP_MONSA', 'SIMANTAP MONSA'], true)) {
            return 'SIMANTAP';
        }

        return $appName;
    }
}

if (! function_exists('platformEmailDomain')) {
    /**
     * Domain email sintetis platform (`config('simantap.platform_email_domain')`).
     *
     * Mengembalikan null bila belum diatur — artinya sistem TIDAK boleh
     * membuat email fiktif untuk akun baru (pengganti perilaku lama
     * `@simantap.sch.id`). Akun tanpa email nyata dibiarkan `email = null`
     * (kolom `users.email` memang nullable); administrator sekolah wajib
     * memakai email aslinya.
     */
    function platformEmailDomain(): ?string
    {
        $domain = strtolower(trim((string) config('simantap.platform_email_domain', '')));
        $domain = ltrim($domain, '@');

        return $domain !== '' ? $domain : null;
    }
}
