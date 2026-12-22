<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('status_nilai')) {
            return;
        }

            if (! $this->foreignKeyExists('status_nilai', 'status_nilai_tenant_id_foreign') && Schema::hasColumn('status_nilai', 'tenant_id')) {
                Schema::table('status_nilai', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'status_nilai_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }

            if (! $this->foreignKeyExists('status_nilai', 'status_nilai_guru_id_foreign') && Schema::hasColumn('status_nilai', 'guru_id')) {
                Schema::table('status_nilai', function (Blueprint $table): void {
                    $table->foreign('guru_id', 'status_nilai_guru_id_foreign')
                        ->references('id')
                        ->on('users')
                        ->cascadeOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('status_nilai')) {
            return;
        }

            if ($this->foreignKeyExists('status_nilai', 'status_nilai_tenant_id_foreign')) {
                Schema::table('status_nilai', function (Blueprint $table): void {
                    $table->dropForeign('status_nilai_tenant_id_foreign');
                });
            }

            if ($this->foreignKeyExists('status_nilai', 'status_nilai_guru_id_foreign')) {
                Schema::table('status_nilai', function (Blueprint $table): void {
                    $table->dropForeign('status_nilai_guru_id_foreign');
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
