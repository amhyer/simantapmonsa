<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tryout_packages', function (Blueprint $table) {
            // Audit 2026-12-06: kolom tipe_ujian (USBN/UNBK/AKM) dipakai form
            // dan filter admin, tetapi belum pernah dibuat di skema. Tanpa
            // kolom ini, filter index melempar "column does not exist" di
            // PostgreSQL dan nilai form dibuang diam-diam oleh fillable.
            $table->string('tipe_ujian', 20)->nullable()->after('jenjang')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tryout_packages', function (Blueprint $table) {
            $table->dropIndex(['tipe_ujian']);
            $table->dropColumn('tipe_ujian');
        });
    }
};
