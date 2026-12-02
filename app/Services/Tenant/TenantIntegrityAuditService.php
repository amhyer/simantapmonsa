<?php

namespace App\Services\Tenant;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan pemeriksaan integritas relasi lintas-tenant (READ-ONLY, hanya SELECT).
 *
 * Dipakai bersama oleh:
 * - `tenant:audit-integrity` (audit lintas-tenant per sekolah), dan
 * - `BackupController::import` (validasi pra-commit pada restore multi-tenant).
 */
class TenantIntegrityAuditService
{
    /**
     * Daftar pasangan relasi [childTable, fkColumn, parentTable, parentColumn].
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public const RELATIONS = [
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

    /**
     * Pindai satu tenant untuk tautan FK yang menunjuk record milik tenant lain.
     *
     * @return list<array{relation: string, mismatch_count: int, sample_child_ids: list<int>}>
     */
    public function scanTenant(int $tenantId, bool $includeSampleIds = true): array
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

            $sampleIds = $includeSampleIds
                ? (clone $query)
                    ->orderBy('c.id')
                    ->limit(10)
                    ->pluck('c.id')
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [];

            $results[] = [
                'relation' => "{$childTable}.{$fkColumn} -> {$parentTable}.{$parentColumn}",
                'mismatch_count' => $count,
                'sample_child_ids' => $sampleIds,
            ];
        }

        return $results;
    }

    /**
     * Ringkasan jumlah pelanggaran per relasi untuk log aplikasi (tanpa data siswa/ID).
     *
     * @param  list<array{relation: string, mismatch_count: int, sample_child_ids: list<int>}>  $findings
     * @return array<string, int>
     */
    public function summarizeForLog(array $findings): array
    {
        $summary = [];
        foreach ($findings as $finding) {
            $summary[$finding['relation']] = $finding['mismatch_count'];
        }

        return $summary;
    }
}
