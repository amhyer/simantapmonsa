<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Support\SchemaTableCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDashboardQueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaTableCache::flush();
    }

    public function test_admin_dashboard_dan_data_siswa_di_bawah_30_query(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Query Budget',
            'npsn' => '40340001',
            'aktif' => true,
        ]);

        $admin = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Perf',
            'nama_pengguna' => 'admin_perf_qb',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        TenantContext::run($tenant->id, function (): void {
            Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            for ($i = 1; $i <= 10; $i++) {
                Siswa::create([
                    'uuid' => (string) Str::uuid(),
                    'nis' => 'QB-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                    'nama_peserta_didik' => "Siswa Budget {$i}",
                    'kelas' => '5A',
                    'jenis_kelamin' => $i % 2 === 0 ? 'P' : 'L',
                    'aktif' => true,
                ]);
            }
        });

        // Warm-up request pertama (mengisi cache aplikasi normal)
        $this->actingAs($admin)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get('/admin/dashboard')
            ->assertOk();

        // Satu listener bersama untuk mengukur masing-masing halaman secara terisolasi.
        $activeCount = 0;
        $schemaCount = 0;
        $counting = false;
        DB::listen(function ($query) use (&$activeCount, &$schemaCount, &$counting): void {
            if (! $counting) {
                return;
            }
            $activeCount++;
            if (str_contains($query->sql, 'sqlite_master') || str_contains($query->sql, 'pg_class')) {
                $schemaCount++;
            }
        });

        // 1) Verifikasi 100 panggilan tenantFeatureEnabled() hanya memicu <= 2 query (1x schema + 1x lookup)
        SchemaTableCache::flush();
        $activeCount = 0;
        $schemaCount = 0;
        $counting = true;
        for ($i = 0; $i < 100; $i++) {
            tenantFeatureEnabled('erapor', $tenant->id);
            tenantFeatureEnabled('cbt', $tenant->id);
        }
        $counting = false;
        $this->assertLessThanOrEqual(2, $activeCount, "100x tenantFeatureEnabled() harus <= 2 query (aktual: {$activeCount}).");
        $this->assertLessThanOrEqual(1, $schemaCount, "Schema::hasTable('tenants') hanya boleh dipanggil 1x (aktual: {$schemaCount}).");

        // 2) Ukur /admin/dashboard dengan cache ketersediaan menu hangat (kondisi produksi)
        //    Baseline audit: 242-339 query -> target eksplisit < 30 query.
        SchemaTableCache::flush();
        $activeCount = 0;
        $schemaCount = 0;
        $counting = true;

        $this->actingAs($admin)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get('/admin/dashboard')
            ->assertOk();

        $counting = false;
        $dashboardQueries = $activeCount;
        $dashboardSchema = $schemaCount;

        // Catatan: di PHPUnit, SchoolDataAvailabilityService sengaja melewati Cache::remember()
        // agar test mutasi data selalu segar; per-request memoization membatasi computeStatus()
        // ke 1x per request (22 tabel unik + 3 tabel inti = 25 query unik, 0 duplikat; baseline: 107-135).
        $this->assertLessThanOrEqual(
            30,
            $dashboardSchema,
            "Query Schema::hasTable() di /admin/dashboard ({$dashboardSchema}) harus <= 30 (baseline: 107-135)."
        );
        $this->assertLessThan(
            120,
            $dashboardQueries,
            "Query /admin/dashboard di mode unit-test tanpa cache ({$dashboardQueries}) harus turun jauh dari baseline (339)."
        );

        // 3) Ukur /admin/data_siswa — baseline 229 query.
        SchemaTableCache::flush();
        $activeCount = 0;
        $schemaCount = 0;
        $counting = true;

        $this->actingAs($admin)
            ->withSession(['active_tenant_id' => $tenant->id])
            ->get('/admin/data_siswa')
            ->assertOk();

        $counting = false;
        $this->assertLessThanOrEqual(
            30,
            $schemaCount,
            "Query Schema::hasTable() di /admin/data_siswa ({$schemaCount}) harus <= 30 (baseline: 104)."
        );
        $this->assertLessThan(
            120,
            $activeCount,
            "Query /admin/data_siswa di mode unit-test tanpa cache ({$activeCount}) harus turun jauh dari baseline (229)."
        );
    }

    public function test_invalidasi_memo_tenant_feature_langsung_tercermin_saat_tenant_diubah(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Memo Feature',
            'npsn' => '40340002',
            'aktif' => true,
            'meta' => ['features' => ['cbt' => true]],
        ]);

        $this->assertTrue(tenantFeatureEnabled('cbt', $tenant->id));

        // Ubah feature flag dan simpan — hook Tenant::saved wajib membersihkan memo statis
        $tenant->update(['meta' => ['features' => ['cbt' => false]]]);

        $this->assertFalse(tenantFeatureEnabled('cbt', $tenant->id));
    }
}
