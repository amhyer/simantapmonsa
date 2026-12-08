<?php

namespace App\Console\Commands;

use App\Models\NilaiErapot;
use App\Models\Semester;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi kolom `nilai_erapor.semester_id` dari pasangan `(tenant_id, tahun_ajaran, semester)`.
 *
 * Bawaan berjalan dalam mode laporan (dry-run) untuk mendeteksi baris yatim/format
 * tidak seragam sebelum diterapkan dengan opsi `--apply`.
 */
class BackfillNilaiEraporSemesterCommand extends Command
{
    protected $signature = 'simantap:backfill-nilai-erapor-semester
        {--apply : Terapkan pembaruan semester_id ke database (bawaan: mode laporan/dry-run)}
        {--tenant= : Batasi pemrosesan ke tenant_id tertentu}';

    protected $description = 'Backfill kolom nilai_erapor.semester_id berdasarkan (tenant_id, tahun_ajaran, semester) dengan mode laporan dan terapkan';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $tenantOpt = $this->option('tenant');
        $filterTenantId = ($tenantOpt !== null && $tenantOpt !== '') ? (int) $tenantOpt : null;

        $semesterQuery = Semester::withoutGlobalScope(TenantScope::class)
            ->select(['id', 'tenant_id', 'tahun_ajaran', 'nama_semester']);

        if ($filterTenantId !== null) {
            $semesterQuery->where('tenant_id', $filterTenantId);
        }

        /** @var array<string, int> $lookup */
        $lookup = [];
        foreach ($semesterQuery->get() as $sem) {
            $key = self::buildKey($sem->tenant_id, (string) $sem->tahun_ajaran, (string) $sem->nama_semester);
            $lookup[$key] = (int) $sem->id;
        }

        $nilaiQuery = NilaiErapot::withoutGlobalScope(TenantScope::class)
            ->whereNull('semester_id')
            ->select(['id', 'tenant_id', 'tahun_ajaran', 'semester']);

        if ($filterTenantId !== null) {
            $nilaiQuery->where('tenant_id', $filterTenantId);
        }

        $totalScanned = 0;
        $totalMatched = 0;
        $totalUpdated = 0;
        /** @var array<string, array{tenant_id: string, tahun_ajaran: string, semester: string, jumlah: int}> $unmatchedGroups */
        $unmatchedGroups = [];

        $nilaiQuery->chunkById(500, function ($rows) use ($lookup, $apply, &$totalScanned, &$totalMatched, &$totalUpdated, &$unmatchedGroups): void {
            /** @var array<int, list<int>> $updatesBySemester */
            $updatesBySemester = [];

            foreach ($rows as $row) {
                $totalScanned++;
                $key = self::buildKey($row->tenant_id, (string) $row->tahun_ajaran, (string) $row->semester);

                if (isset($lookup[$key])) {
                    $totalMatched++;
                    $updatesBySemester[$lookup[$key]][] = (int) $row->id;
                } else {
                    if (! isset($unmatchedGroups[$key])) {
                        $unmatchedGroups[$key] = [
                            'tenant_id' => $row->tenant_id !== null ? (string) $row->tenant_id : 'null',
                            'tahun_ajaran' => trim((string) $row->tahun_ajaran),
                            'semester' => trim((string) $row->semester),
                            'jumlah' => 0,
                        ];
                    }
                    $unmatchedGroups[$key]['jumlah']++;
                }
            }

            if ($apply && $updatesBySemester !== []) {
                DB::transaction(function () use ($updatesBySemester, &$totalUpdated): void {
                    foreach ($updatesBySemester as $semId => $ids) {
                        $affected = NilaiErapot::withoutGlobalScope(TenantScope::class)
                            ->whereIn('id', $ids)
                            ->whereNull('semester_id')
                            ->update(['semester_id' => $semId]);
                        $totalUpdated += $affected;
                    }
                });
            }
        });

        $unmatchedTotal = $totalScanned - $totalMatched;
        $modeLabel = $apply ? 'TERAPKAN (--apply)' : 'LAPORAN (dry-run)';

        $this->info("Mode: {$modeLabel}");
        $this->line("Total baris nilai_erapor tanpa semester_id : {$totalScanned}");
        $this->line("Cocok dengan tabel semesters               : {$totalMatched}");
        $this->line("Tidak cocok (yatim / format tidak sesuai)  : {$unmatchedTotal}");

        if ($apply) {
            $this->info("Berhasil diperbarui                        : {$totalUpdated}");
        }

        if ($unmatchedGroups !== []) {
            $this->warn('Daftar kombinasi yang tidak cocok dengan tabel semesters:');
            $this->table(
                ['Tenant ID', 'Tahun Ajaran', 'Semester', 'Jumlah Baris'],
                array_values($unmatchedGroups),
            );
        }

        return self::SUCCESS;
    }

    public static function buildKey(?int $tenantId, string $tahunAjaran, string $semester): string
    {
        $tid = $tenantId !== null ? (string) $tenantId : 'single';
        $ta = trim($tahunAjaran);
        $smtRaw = mb_strtolower(trim($semester));
        $smt = str_contains($smtRaw, 'genap') ? 'genap' : (str_contains($smtRaw, 'ganjil') ? 'ganjil' : $smtRaw);

        return "{$tid}|{$ta}|{$smt}";
    }
}
