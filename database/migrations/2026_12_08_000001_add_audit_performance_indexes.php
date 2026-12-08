<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit 2026-12-06: index kolom filter yang belum terindeks
        // (catatan per tanggal, attempt per pengguna, jadwal per semester).
        Schema::table('catatan', function (Blueprint $table) {
            $table->index('tanggal');
        });
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index('user_id');
        });
        Schema::table('jadwal_pelajaran', function (Blueprint $table) {
            $table->index('semester_id');
        });
    }

    public function down(): void
    {
        Schema::table('catatan', function (Blueprint $table) {
            $table->dropIndex(['tanggal']);
        });
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });
        Schema::table('jadwal_pelajaran', function (Blueprint $table) {
            $table->dropIndex(['semester_id']);
        });
    }
};
