<?php

namespace App\Console\Commands;

use App\Modules\Tenant\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Audit integritas lintas-tenant (READ-ONLY — hanya SELECT, tanpa UPDATE/DELETE).
 *
 * Memeriksa apakah ada baris data sekolah yang relasi FK-nya menunjuk ke record
 * milik tenant_id yang berbeda (mis. akibat bug rekonsiliasi atau migrasi lama).
 */
class TenantAuditIntegrityCommand extends Command
{
    protected $signature = 'tenant:audit-integrity
                            {--tenant= : Batasi pemeriksaan ke ID atau subdomain tenant tertentu}
                            {--json : Keluarkan hasil sebagai JSON}';

    protected $description = 'Audit integritas relasi lintas-tenant (READ-ONLY, hanya SELECT)';

    /**
     * Daftar pasangan relasi [childTable, fkColumn, parentTable, parentColumn].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    private const RELATIONS = [
        ['siswa', 'rombel_id', 'rombel', 'id'],
        ['siswa', 'guru_id', 'users', 'id'],
        ['siswa', 'semester_id', 'semesters', 'id'],
        ['rombel', 'guru_id', 'users', 'id'],
        ['rombel', 'wali_kelas_id', 'users', 'id'],
        ['rombel', 'semester_id', 'semesters', 'id'],
        ['jadwal_pelajaran', 'guru_id', 'users', 'id'],
        ['jadwal_pelajaran', 'rombel_id', 'rombel', 'id'],
        ['jadwal_pelajaran', 'semester_id', 'semesters', 'id'],
        ['kehadiran', 'siswa_id', 'siswa', 'id'],
        ['catatan', 'siswa_id', 'siswa', 'id'],
        ['catatan', 'guru_id', 'users', 'id'],
        ['dimensi', 'siswa_id', 'siswa', 'id'],
        ['nilai_erapor', 'siswa_id', 'siswa', 'id'],
        ['cbt_test_sessions', 'bank_id', 'cbt_question_banks', 'id'],
        ['cbt_results', 'session_id', 'cbt_test_sessions', 'id'],
        ['cbt_results', 'siswa_id', 'siswa', 'id'],
        ['tryout_sessions', 'package_id', 'tryout_packages', 'id'],
        ['tryout_results', 'tryout_session_id', 'tryout_sessions', 'id'],
        ['tryout_results', 'siswa_id', 'siswa', 'id'],
    ];

    public function handle(): int
    {
        $tenantFilterId = null;
        $tenantOption = $this->option('tenant');
        if ($tenantOption !== null && trim((string) $tenantOption) !== '') {
            $tenant = $this->resolveTenant(trim((string) $tenantOption));
            if (! $tenant) {
                $this->error("Tenant '{$tenantOption}' tidak ditemukan.");

                return self::FAILURE;
            }
            $tenantFilterId = (int) $tenant->id;
        }

        $tenants = Schema::hasTable('tenants')
            ? Tenant::query()
                ->when($tenantFilterId !== null, fn ($q) => $q->where('id', $tenantFilterId))
                ->orderBy('id')
                ->get(['id', 'nama_sekolah', 'subdomain'])
            : collect();

        $reportByTenant = [];
        $totalAnomalies = 0;

        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;
            $findings = $this->scanTenant($tenantId);
            $count = array_sum(array_column($findings, 'mismatch_count'));
            $totalAnomalies += $count;

            $reportByTenant[] = [
                'tenant_id' => $tenantId,
                'nama_sekolah' => $tenant->nama_sekolah,
                'subdomain' => $tenant->subdomain,
                'total_mismatches' => $count,
                'relations' => $findings,
            ];
        }

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'read_only' => true,
                'total_tenants_checked' => count($reportByTenant),
                'total_mismatches' => $totalAnomalies,
                'by_tenant' => $reportByTenant,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $totalAnomalies === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->info('Audit Integritas Lintas-Tenant (READ-ONLY)');
        foreach ($reportByTenant as $entry) {
            $this->line("- Tenant #{$entry['tenant_id']} ({$entry['nama_sekolah']}): {$entry['total_mismatches']} anomali");
            foreach ($entry['relations'] as $rel) {
                if ($rel['mismatch_count'] > 0) {
                    $ids = implode(', ', $rel['sample_child_ids']);
                    $this->warn("  [MISMATCH] {$rel['relation']}: {$rel['mismatch_count']} baris (contoh ID: {$ids})");
                }
            }
        }

        if ($totalAnomalies === 0) {
            $this->info('Tidak ditemukan tautan lintas-tenant.');

            return self::SUCCESS;
        }

        $this->error("Total ditemukan {$totalAnomalies} tautan lintas-tenant.");

        return self::FAILURE;
    }

    private function resolveTenant(string $identifier): ?Tenant
    {
        if (ctype_digit($identifier)) {
            return Tenant::query()->find((int) $identifier);
        }

        return Tenant::query()->where('subdomain', strtolower($identifier))->first();
    }

    /**
     * @return list<array{relation: string, mismatch_count: int, sample_child_ids: list<int>}>
     */
    private function scanTenant(int $tenantId): array
    {
        $results = [];

        foreach (self::RELATIONS as [$childTable, $fkColumn, $parentTable, $parentColumn]) {
            if (
                ! Schema::hasTable($childTable)
                || ! Schema::hasTable($parentTable)
                || ! Schema::hasColumn($childTable, 'tenant_id')
                || ! Schema::hasColumn($childTable, $fkColumn)
                || ! Schema::hasColumn($parentTable, 'tenant_id')
                || ! Schema::hasColumn($parentTable, $parentColumn)
            ) {
                continue;
            }

            $query = DB::table($childTable.' as c')
                ->join($parentTable.' as p', 'c.'.$fkColumn, '=', 'p.'.$parentColumn)
                ->where('c.tenant_id', $tenantId)
                ->whereNotNull('c.'.$fkColumn)
                ->where(function ($q) use ($tenantId): void {
                    $q->whereNull('p.tenant_id')
                        ->orWhere('p.tenant_id', '!=', $tenantId);
                });

            $count = (int) (clone $query)->count();
            if ($count === 0) {
                continue;
            }

            $sampleIds = (clone $query)
                ->orderBy('c.id')
                ->limit(10)
                ->pluck('c.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $results[] = [
                'relation' => "{$childTable}.{$fkColumn} -> {$parentTable}.{$parentColumn}",
                'mismatch_count' => $count,
                'sample_child_ids' => $sampleIds,
            ];
        }

        return $results;
    }
}
