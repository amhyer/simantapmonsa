<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('p5_kelompok')) {
            return;
        }

            if (! $this->foreignKeyExists('p5_kelompok', 'p5_kelompok_tenant_id_foreign') && Schema::hasColumn('p5_kelompok', 'tenant_id')) {
                Schema::table('p5_kelompok', function (Blueprint $table): void {
                    $table->foreign('tenant_id', 'p5_kelompok_tenant_id_foreign')
                        ->references('id')
                        ->on('tenants')
                        ->nullOnDelete();
                });
            }

            if (! $this->foreignKeyExists('p5_kelompok', 'p5_kelompok_koordinator_id_foreign') && Schema::hasColumn('p5_kelompok', 'koordinator_id')) {
                Schema::table('p5_kelompok', function (Blueprint $table): void {
                    $table->foreign('koordinator_id', 'p5_kelompok_koordinator_id_foreign')
                        ->references('id')
                        ->on('ptk')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('p5_kelompok')) {
            return;
        }

            if ($this->foreignKeyExists('p5_kelompok', 'p5_kelompok_tenant_id_foreign')) {
                Schema::table('p5_kelompok', function (Blueprint $table): void {
                    $table->dropForeign('p5_kelompok_tenant_id_foreign');
                });
            }

            if ($this->foreignKeyExists('p5_kelompok', 'p5_kelompok_koordinator_id_foreign')) {
                Schema::table('p5_kelompok', function (Blueprint $table): void {
                    $table->dropForeign('p5_kelompok_koordinator_id_foreign');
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
