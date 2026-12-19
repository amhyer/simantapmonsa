<?php

namespace App\Console\Commands;

use App\Models\Nilai;
use App\Models\Semester;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\SemesterGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengisi `nilai.semester_id` dari `tanggal` (Jul–Des = ganjil Y/Y+1, Jan–Jun = genap Y-1/Y)
 * dengan pencocokan ke tabel `semesters` milik tenant yang sama.
 *
 * Bawaan berjalan dalam mode laporan (dry-run); gunakan `--apply` untuk menulis.
 * Baris yang tidak punya semester padanan dibiarkan NULL dan dilaporkan.
 */
class BackfillNilaiSemesterCommand extends Command
{
    protected $signature = 'simantap:backfill-nilai-semester
        {--apply : Terapkan pembaruan semester_id ke database (bawaan: mode laporan/dry-run)}
        {--tenant= : Batasi pemrosesan ke tenant_id tertentu}';

    protected $description = 'Backfill kolom nilai.semester_id berdasarkan tanggal nilai, dengan mode laporan dan terapkan';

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
            $lookup[self::buildKey($sem->tenant_id, (string) $sem->tahun_ajaran, (string) $sem->nama_semester)] = (int) $sem->id;
        }

        $nilaiQuery = Nilai::withoutGlobalScope(TenantScope::class)
            ->withTrashed()
            ->whereNull('semester_id')
            ->select(['id', 'tenant_id', 'tanggal']);
        if ($filterTenantId !== null) {
            $nilaiQuery->where('tenant_id', $filterTenantId);
        }

        $totalScanned = 0;
        $totalMatched = 0;
        $totalUpdated = 0;
        /** @var array<string, array{tenant_id: string, tahun_ajaran: string, semester: string, jumlah: int}> $unmatched */
        $unmatched = [];

        $nilaiQuery->chunkById(500, function ($rows) use ($lookup, $apply, &$totalScanned, &$totalMatched, &$totalUpdated, &$unmatched): void {
            /** @var array<int, list<int>> $updatesBySemester */
            $updatesBySemester = [];

            foreach ($rows as $row) {
                $totalScanned++;
                [$ta, $smt] = SemesterGuard::turunkanDariTanggal($row->tanggal);
                $key = self::buildKey($row->tenant_id, $ta, $smt);

                if (isset($lookup[$key])) {
                    $totalMatched++;
                    $updatesBySemester[$lookup[$key]][] = (int) $row->id;

                    continue;
                }

                $unmatched[$key] ??= [
                    'tenant_id' => $row->tenant_id !== null ? (string) $row->tenant_id : 'null',
                    'tahun_ajaran' => $ta,
                    'semester' => $smt,
                    'jumlah' => 0,
                ];
                $unmatched[$key]['jumlah']++;
            }

            if ($apply && $updatesBySemester !== []) {
                DB::transaction(function () use ($updatesBySemester, &$totalUpdated): void {
                    foreach ($updatesBySemester as $semId => $ids) {
                        $totalUpdated += Nilai::withoutGlobalScope(TenantScope::class)
                            ->withTrashed()
                            ->whereIn('id', $ids)
                            ->whereNull('semester_id')
                            ->update(['semester_id' => $semId]);
                    }
                });
            }
        });

        $this->info('Mode: '.($apply ? 'TERAPKAN (--apply)' : 'LAPORAN (dry-run)'));
        $this->line("Total baris nilai tanpa semester_id    : {$totalScanned}");
        $this->line("Cocok dengan tabel semesters           : {$totalMatched}");
        $this->line('Tidak cocok (semester belum ada)       : '.($totalScanned - $totalMatched));
        if ($apply) {
            $this->info("Berhasil diperbarui                    : {$totalUpdated}");
        }

        if ($unmatched !== []) {
            $this->warn('Kombinasi tanggal yang tidak punya semester padanan:');
            $this->table(['Tenant ID', 'Tahun Ajaran', 'Semester', 'Jumlah Baris'], array_values($unmatched));
        }

        return self::SUCCESS;
    }

    public static function buildKey(?int $tenantId, string $tahunAjaran, string $semester): string
    {
        return ($tenantId !== null ? (string) $tenantId : 'single').'|'.trim($tahunAjaran).'|'.mb_strtolower(trim($semester));
    }
}
