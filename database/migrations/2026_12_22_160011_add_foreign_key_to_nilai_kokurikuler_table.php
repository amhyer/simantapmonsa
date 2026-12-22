<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nilai_kokurikuler')) {
            return;
        }

            if (! $this->foreignKeyExists('nilai_kokurikuler', 'nilai_kokurikuler_tenant_id_foreign') && Schema::hasColumn('nilai_kokurikuler', 'tenant_id')) {
                Schema::table('nilai_kokurikuler', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'nilai_kokurikuler_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('nilai_kokurikuler')) {
            return;
        }

            if ($this->foreignKeyExists('nilai_kokurikuler', 'nilai_kokurikuler_tenant_id_foreign')) {
                Schema::table('nilai_kokurikuler', function (Blueprint $table): void {
                    $table->dropForeign('nilai_kokurikuler_tenant_id_foreign');
                });
            }
    }

    private function foreignKeyExists(string $table, string $constraint): bool
    {
        if (DB::getDriverName() === 'pgsql') {
            return DB::selectOne(
                'SELECT 1 FROM pg_constraint WHERE conname = ? AND conrelid = ?::regclass',
                [$constraint, $table]
            ) !== null;
        }

        return false;
    }
};
