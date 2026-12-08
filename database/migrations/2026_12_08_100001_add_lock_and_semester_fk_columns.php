<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('semesters')) {
            Schema::table('semesters', function (Blueprint $table) {
                if (! Schema::hasColumn('semesters', 'dikunci_at')) {
                    $table->timestamp('dikunci_at')->nullable();
                }
                if (! Schema::hasColumn('semesters', 'dikunci_oleh')) {
                    $table->foreignId('dikunci_oleh')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('semesters', 'alasan_buka_kunci')) {
                    $table->text('alasan_buka_kunci')->nullable();
                }
            });
        }

        if (Schema::hasTable('nilai_erapor')) {
            Schema::table('nilai_erapor', function (Blueprint $table) {
                if (! Schema::hasColumn('nilai_erapor', 'semester_id')) {
                    $table->foreignId('semester_id')
                        ->nullable()
                        ->constrained('semesters')
                        ->nullOnDelete();
                    $table->index(['tenant_id', 'semester_id'], 'nilai_erapor_tenant_semester_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nilai_erapor') && Schema::hasColumn('nilai_erapor', 'semester_id')) {
            Schema::table('nilai_erapor', function (Blueprint $table) {
                $table->dropIndex('nilai_erapor_tenant_semester_idx');
                $table->dropConstrainedForeignId('semester_id');
            });
        }

        if (Schema::hasTable('semesters')) {
            Schema::table('semesters', function (Blueprint $table) {
                if (Schema::hasColumn('semesters', 'alasan_buka_kunci')) {
                    $table->dropColumn('alasan_buka_kunci');
                }
                if (Schema::hasColumn('semesters', 'dikunci_oleh')) {
                    $table->dropConstrainedForeignId('dikunci_oleh');
                }
                if (Schema::hasColumn('semesters', 'dikunci_at')) {
                    $table->dropColumn('dikunci_at');
                }
            });
        }
    }
};
