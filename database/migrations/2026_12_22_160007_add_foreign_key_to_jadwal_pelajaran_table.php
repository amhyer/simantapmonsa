<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal_pelajaran')) {
            return;
        }

            if (! $this->foreignKeyExists('jadwal_pelajaran', 'jadwal_pelajaran_parent_id_foreign') && Schema::hasColumn('jadwal_pelajaran', 'parent_id')) {
                Schema::table('jadwal_pelajaran', function (Blueprint $table): void {
                    $table->foreign('parent_id', 'jadwal_pelajaran_parent_id_foreign')
                        ->references('id')
                        ->on('jadwal_pelajaran')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('jadwal_pelajaran')) {
            return;
        }

            if ($this->foreignKeyExists('jadwal_pelajaran', 'jadwal_pelajaran_parent_id_foreign')) {
                Schema::table('jadwal_pelajaran', function (Blueprint $table): void {
                    $table->dropForeign('jadwal_pelajaran_parent_id_foreign');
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
