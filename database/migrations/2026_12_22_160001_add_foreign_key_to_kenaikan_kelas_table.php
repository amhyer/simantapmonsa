<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kenaikan_kelas')) {
            return;
        }

            if (! $this->foreignKeyExists('kenaikan_kelas', 'kenaikan_kelas_tenant_id_foreign') && Schema::hasColumn('kenaikan_kelas', 'tenant_id')) {
                Schema::table('kenaikan_kelas', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'kenaikan_kelas_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('kenaikan_kelas')) {
            return;
        }

            if ($this->foreignKeyExists('kenaikan_kelas', 'kenaikan_kelas_tenant_id_foreign')) {
                Schema::table('kenaikan_kelas', function (Blueprint $table): void {
                    $table->dropForeign('kenaikan_kelas_tenant_id_foreign');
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
