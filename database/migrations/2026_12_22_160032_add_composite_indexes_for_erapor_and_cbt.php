<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kehadiran')
            && Schema::hasColumns('kehadiran', ['tenant_id', 'tanggal'])
            && ! $this->indexExists('kehadiran', 'kehadiran_tenant_tanggal_idx')) {
            Schema::table('kehadiran', function (Blueprint $table): void {
                $table->index(['tenant_id', 'tanggal'], 'kehadiran_tenant_tanggal_idx');
            });
        }

        if (Schema::hasTable('cbt_results')
            && Schema::hasColumns('cbt_results', ['tenant_id', 'session_id'])
            && ! $this->indexExists('cbt_results', 'cbt_results_tenant_session_idx')) {
            Schema::table('cbt_results', function (Blueprint $table): void {
                $table->index(['tenant_id', 'session_id'], 'cbt_results_tenant_session_idx');
            });
        }

        if (Schema::hasTable('siswa')
            && Schema::hasColumns('siswa', ['tenant_id', 'semester_id'])
            && ! $this->indexExists('siswa', 'siswa_tenant_semester_idx')) {
            Schema::table('siswa', function (Blueprint $table): void {
                $table->index(['tenant_id', 'semester_id'], 'siswa_tenant_semester_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('kehadiran') && $this->indexExists('kehadiran', 'kehadiran_tenant_tanggal_idx')) {
            Schema::table('kehadiran', function (Blueprint $table): void {
                $table->dropIndex('kehadiran_tenant_tanggal_idx');
            });
        }

        if (Schema::hasTable('cbt_results') && $this->indexExists('cbt_results', 'cbt_results_tenant_session_idx')) {
            Schema::table('cbt_results', function (Blueprint $table): void {
                $table->dropIndex('cbt_results_tenant_session_idx');
            });
        }

        if (Schema::hasTable('siswa') && $this->indexExists('siswa', 'siswa_tenant_semester_idx')) {
            Schema::table('siswa', function (Blueprint $table): void {
                $table->dropIndex('siswa_tenant_semester_idx');
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        if (DB::getDriverName() === 'pgsql') {
            return DB::selectOne(
                "SELECT 1 FROM pg_indexes WHERE schemaname = 'public' AND tablename = ? AND indexname = ?",
                [$table, $indexName]
            ) !== null;
        }

        return false;
    }
};
