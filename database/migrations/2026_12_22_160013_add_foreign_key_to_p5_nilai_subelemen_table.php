<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('p5_nilai_subelemen')) {
            return;
        }

            if (! $this->foreignKeyExists('p5_nilai_subelemen', 'p5_nilai_subelemen_tenant_id_foreign') && Schema::hasColumn('p5_nilai_subelemen', 'tenant_id')) {
                Schema::table('p5_nilai_subelemen', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'p5_nilai_subelemen_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('p5_nilai_subelemen')) {
            return;
        }

            if ($this->foreignKeyExists('p5_nilai_subelemen', 'p5_nilai_subelemen_tenant_id_foreign')) {
                Schema::table('p5_nilai_subelemen', function (Blueprint $table): void {
                    $table->dropForeign('p5_nilai_subelemen_tenant_id_foreign');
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
