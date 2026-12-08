<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tryout_packages', function (Blueprint $table) {
            if (! Schema::hasColumn('tryout_packages', 'tipe_ujian')) {
                $table->string('tipe_ujian', 20)->default('USBN')->after('jenjang');
                $table->index('tipe_ujian');
            }

            if (! Schema::hasColumn('tryout_packages', 'mata_pelajaran_id')) {
                $table->foreignId('mata_pelajaran_id')
                    ->nullable()
                    ->after('tahun_paket')
                    ->constrained('mata_pelajaran')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('tryout_packages', 'total_soal')) {
                $table->unsignedInteger('total_soal')->nullable()->after('jumlah_mapel');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tryout_packages', function (Blueprint $table) {
            if (Schema::hasColumn('tryout_packages', 'mata_pelajaran_id')) {
                $table->dropConstrainedForeignId('mata_pelajaran_id');
            }

            if (Schema::hasColumn('tryout_packages', 'tipe_ujian')) {
                $table->dropIndex(['tipe_ujian']);
                $table->dropColumn('tipe_ujian');
            }

            if (Schema::hasColumn('tryout_packages', 'total_soal')) {
                $table->dropColumn('total_soal');
            }
        });
    }
};
