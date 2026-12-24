<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 10 kolom guru_id / siswa_id berfrekuensi query tinggi yang belum memiliki
     * leading index pada skema PostgreSQL.
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private const INDEXES = [
        ['cbt_question_banks', 'guru_id', 'idx_cbt_question_banks_guru_id'],
        ['cbt_results', 'siswa_id', 'idx_cbt_results_siswa_id'],
        ['exam_attempts', 'siswa_id', 'idx_exam_attempts_siswa_id'],
        ['exam_banks', 'guru_id', 'idx_exam_banks_guru_id'],
        ['jurnal_mengajar', 'guru_id', 'idx_jurnal_mengajar_guru_id'],
        ['kelas_digital', 'guru_id', 'idx_kelas_digital_guru_id'],
        ['kelas_digital_pengumpulan', 'siswa_id', 'idx_kelas_digital_pengumpulan_siswa_id'],
        ['kelas_digital_progress', 'siswa_id', 'idx_kelas_digital_progress_siswa_id'],
        ['nilai_mapel', 'guru_id', 'idx_nilai_mapel_guru_id'],
        ['perangkat_pembelajaran', 'guru_id', 'idx_perangkat_pembelajaran_guru_id'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $column, $indexName]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            if ($this->hasLeadingIndex($table, $column, $indexName)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $indexName): void {
                $blueprint->index($column, $indexName);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $column, $indexName]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            if (! $this->hasNamedIndex($table, $indexName)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($indexName): void {
                $blueprint->dropIndex($indexName);
            });
        }
    }

    private function hasLeadingIndex(string $table, string $column, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }

            $columns = $index['columns'] ?? [];
            if (($columns[0] ?? null) === $column) {
                return true;
            }
        }

        return false;
    }

    private function hasNamedIndex(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }
};
