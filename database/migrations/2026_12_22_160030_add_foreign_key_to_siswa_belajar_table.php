<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('siswa_belajar')) {
            return;
        }

            if (! $this->foreignKeyExists('siswa_belajar', 'siswa_belajar_tenant_id_foreign') && Schema::hasColumn('siswa_belajar', 'tenant_id')) {
                Schema::table('siswa_belajar', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'siswa_belajar_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('siswa_belajar')) {
            return;
        }

            if ($this->foreignKeyExists('siswa_belajar', 'siswa_belajar_tenant_id_foreign')) {
                Schema::table('siswa_belajar', function (Blueprint $table): void {
                    $table->dropForeign('siswa_belajar_tenant_id_foreign');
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
