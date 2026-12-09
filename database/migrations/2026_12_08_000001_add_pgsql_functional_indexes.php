<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE INDEX IF NOT EXISTS nilai_erapor_lower_semester_idx ON nilai_erapor (tenant_id, tahun_ajaran, LOWER(semester))');
        DB::statement('CREATE INDEX IF NOT EXISTS nilai_erapor_lower_kelas_idx ON nilai_erapor (tenant_id, LOWER(TRIM(kelas)))');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS nilai_erapor_lower_semester_idx');
        DB::statement('DROP INDEX IF EXISTS nilai_erapor_lower_kelas_idx');
    }
};
