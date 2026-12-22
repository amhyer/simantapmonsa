<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pm_buku_paket')) {
            return;
        }

            if (! $this->foreignKeyExists('pm_buku_paket', 'pm_buku_paket_tenant_id_foreign') && Schema::hasColumn('pm_buku_paket', 'tenant_id')) {
                Schema::table('pm_buku_paket', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'pm_buku_paket_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pm_buku_paket')) {
            return;
        }

            if ($this->foreignKeyExists('pm_buku_paket', 'pm_buku_paket_tenant_id_foreign')) {
                Schema::table('pm_buku_paket', function (Blueprint $table): void {
                    $table->dropForeign('pm_buku_paket_tenant_id_foreign');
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
