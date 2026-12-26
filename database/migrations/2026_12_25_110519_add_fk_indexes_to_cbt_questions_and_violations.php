<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Index FK untuk mendukung subquery isolasi parent-tenant dan cascade delete
     * pada tabel anak CBT (PostgreSQL tidak otomatis mengindeks kolom FK).
     *
     * @var list<array{0: string, 1: string, 2: string}>
     */
    private const INDEXES = [
        ['cbt_questions', 'bank_id', 'idx_cbt_questions_bank_id'],
        ['cbt_violations', 'result_id', 'idx_cbt_violations_result_id'],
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
