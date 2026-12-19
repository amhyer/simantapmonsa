<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pisahkan tabel `nilai` per semester (sebelumnya hanya `tanggal`).
 *
 * Kolom dibuat nullable agar baris lama tetap valid; isi baris lama dengan
 * `php artisan simantap:backfill-nilai-semester` (dry-run dulu, lalu `--apply`).
 * Selama belum di-backfill, SemesterGuard menurunkan semester dari `tanggal`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nilai') || Schema::hasColumn('nilai', 'semester_id')) {
            return;
        }

        Schema::table('nilai', function (Blueprint $table) {
            $table->foreignId('semester_id')
                ->nullable()
                ->constrained('semesters')
                ->nullOnDelete();
            $table->index('semester_id', 'nilai_semester_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nilai') || ! Schema::hasColumn('nilai', 'semester_id')) {
            return;
        }

        Schema::table('nilai', function (Blueprint $table) {
            $table->dropForeign(['semester_id']);
            $table->dropIndex('nilai_semester_idx');
            $table->dropColumn('semester_id');
        });
    }
};
