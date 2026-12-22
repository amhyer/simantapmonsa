<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sikap_siswa')) {
            return;
        }

            if (! $this->foreignKeyExists('sikap_siswa', 'sikap_siswa_tenant_id_foreign') && Schema::hasColumn('sikap_siswa', 'tenant_id')) {
                Schema::table('sikap_siswa', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'sikap_siswa_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sikap_siswa')) {
            return;
        }

            if ($this->foreignKeyExists('sikap_siswa', 'sikap_siswa_tenant_id_foreign')) {
                Schema::table('sikap_siswa', function (Blueprint $table): void {
                    $table->dropForeign('sikap_siswa_tenant_id_foreign');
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
