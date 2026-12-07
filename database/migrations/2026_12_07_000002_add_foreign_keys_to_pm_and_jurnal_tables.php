<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar FK untuk 12 tabel Pembelajaran Mendalam (pm_*) dan jurnal_mengajar.tp_id.
     * Format: [table, column, referenced_table, on_delete]
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: 'set null'|'cascade'}>
     */
    private const FOREIGN_KEYS = [
        ['pm_alokasi_waktu', 'mata_pelajaran_id', 'mata_pelajaran', 'set null'],
        ['pm_capaian_pembelajaran', 'guru_id', 'users', 'set null'],
        ['pm_capaian_pembelajaran', 'mata_pelajaran_id', 'mata_pelajaran', 'set null'],
        ['pm_tujuan_pembelajaran', 'guru_id', 'users', 'set null'],
        ['pm_tujuan_pembelajaran', 'mata_pelajaran_id', 'mata_pelajaran', 'set null'],
        ['pm_buku_paket', 'guru_id', 'users', 'set null'],
        ['pm_buku_paket', 'mata_pelajaran_id', 'mata_pelajaran', 'set null'],
        ['pm_kktp_interval', 'mata_pelajaran_id', 'mata_pelajaran', 'set null'],
        ['pm_kktp_item', 'guru_id', 'users', 'set null'],
        ['pm_ai_usage_logs', 'user_id', 'users', 'set null'],
        ['pm_prota', 'guru_id', 'users', 'set null'],
        ['pm_prosem', 'guru_id', 'users', 'set null'],
        ['pm_kokurikuler', 'guru_id', 'users', 'set null'],
        ['pm_supervisi', 'guru_id', 'users', 'cascade'],
        ['pm_supervisi', 'kepsek_id', 'users', 'set null'],
        ['pm_supervisi', 'pengawas_id', 'users', 'set null'],
        ['pm_visitasi_pengawas', 'pengawas_id', 'users', 'cascade'],
        ['pm_visitasi_pengawas', 'guru_id', 'users', 'set null'],
        ['jurnal_mengajar', 'tp_id', 'pm_tujuan_pembelajaran', 'set null'],
    ];

    public function up(): void
    {
        // Kelompokkan per tabel agar SQLite hanya melakukan 1x table rebuild per tabel.
        $byTable = [];
        foreach (self::FOREIGN_KEYS as $spec) {
            $byTable[$spec[0]][] = $spec;
        }

        foreach ($byTable as $table => $specs) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            // Bersihkan referensi yatim sebelum menambah constraint agar migrasi produksi aman.
            foreach ($specs as [, $column, $refTable, $onDelete]) {
                if (! Schema::hasColumn($table, $column) || ! Schema::hasTable($refTable)) {
                    continue;
                }

                if ($onDelete === 'set null') {
                    DB::table($table)
                        ->whereNotNull($column)
                        ->whereNotIn($column, fn ($q) => $q->select('id')->from($refTable))
                        ->update([$column => null]);
                } else {
                    DB::table($table)
                        ->whereNotIn($column, fn ($q) => $q->select('id')->from($refTable))
                        ->delete();
                }
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table, $specs): void {
                foreach ($specs as [, $column, $refTable, $onDelete]) {
                    if (! Schema::hasColumn($table, $column) || ! Schema::hasTable($refTable)) {
                        continue;
                    }

                    $fk = $blueprint->foreign($column)->references('id')->on($refTable);
                    if ($onDelete === 'cascade') {
                        $fk->cascadeOnDelete();
                    } else {
                        $fk->nullOnDelete();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        $byTable = [];
        foreach (self::FOREIGN_KEYS as $spec) {
            $byTable[$spec[0]][] = $spec;
        }

        foreach ($byTable as $table => $specs) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($table, $specs): void {
                foreach ($specs as [, $column]) {
                    if (Schema::hasColumn($table, $column)) {
                        $blueprint->dropForeign([$column]);
                    }
                }
            });
        }
    }
};
