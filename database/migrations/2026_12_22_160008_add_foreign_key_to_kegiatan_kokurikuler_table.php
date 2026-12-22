<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('kegiatan_kokurikuler')) {
            return;
        }

            if (! $this->foreignKeyExists('kegiatan_kokurikuler', 'kegiatan_kokurikuler_koordinator_id_foreign') && Schema::hasColumn('kegiatan_kokurikuler', 'koordinator_id')) {
                Schema::table('kegiatan_kokurikuler', function (Blueprint $table): void {
                    $table->foreign('koordinator_id', 'kegiatan_kokurikuler_koordinator_id_foreign')
                        ->references('id')
                        ->on('ptk')
                        ->nullOnDelete();
                });
            }
    }

    public function down(): void
    {
        if (! Schema::hasTable('kegiatan_kokurikuler')) {
            return;
        }

            if ($this->foreignKeyExists('kegiatan_kokurikuler', 'kegiatan_kokurikuler_koordinator_id_foreign')) {
                Schema::table('kegiatan_kokurikuler', function (Blueprint $table): void {
                    $table->dropForeign('kegiatan_kokurikuler_koordinator_id_foreign');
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
