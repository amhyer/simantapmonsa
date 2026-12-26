<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\PembelajaranMendalam\ProtaItem;
use App\Models\PembelajaranMendalam\SupervisiPm;
use App\Models\PembelajaranMendalam\TujuanPembelajaranPm;
use App\Models\Perangkat\JurnalMengajar;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Verifikasi PR 3 Audit Pass 2 (#6 / P3-6):
 * 12 tabel Pembelajaran Mendalam (pm_*) dan jurnal_mengajar.tp_id memiliki FK constraint.
 */
class AuditPass2Pr3PmForeignKeysTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji FK PM',
            'subdomain' => 'sdn-uji-fk-pm',
            'aktif' => true,
        ]);
        TenantContext::set($this->tenant->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_semua_fk_tabel_pm_dan_jurnal_tp_terdaftar_di_skema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Probe PRAGMA foreign_key_list khusus SQLite.');
        }

        $expected = [
            'pm_alokasi_waktu' => [['mata_pelajaran_id', 'mata_pelajaran']],
            'pm_capaian_pembelajaran' => [['guru_id', 'users'], ['mata_pelajaran_id', 'mata_pelajaran']],
            'pm_tujuan_pembelajaran' => [['guru_id', 'users'], ['mata_pelajaran_id', 'mata_pelajaran']],
            'pm_buku_paket' => [['guru_id', 'users'], ['mata_pelajaran_id', 'mata_pelajaran']],
            'pm_kktp_interval' => [['mata_pelajaran_id', 'mata_pelajaran']],
            'pm_kktp_item' => [['guru_id', 'users']],
            'pm_ai_usage_logs' => [['user_id', 'users']],
            'pm_prota' => [['guru_id', 'users']],
            'pm_prosem' => [['guru_id', 'users']],
            'pm_kokurikuler' => [['guru_id', 'users']],
            'pm_supervisi' => [['guru_id', 'users'], ['kepsek_id', 'users'], ['pengawas_id', 'users']],
            'pm_visitasi_pengawas' => [['pengawas_id', 'users'], ['guru_id', 'users']],
            'jurnal_mengajar' => [['tp_id', 'pm_tujuan_pembelajaran']],
        ];

        foreach ($expected as $table => $pairs) {
            $fks = DB::select("PRAGMA foreign_key_list({$table})");
            $actual = array_map(
                static fn (object $fk): string => "{$fk->from}->{$fk->table}",
                $fks
            );

            foreach ($pairs as [$col, $ref]) {
                $this->assertContains("{$col}->{$ref}", $actual, "FK {$table}.{$col} -> {$ref} tidak ditemukan.");
            }
        }
    }

    public function test_fk_null_on_delete_dan_cascade_on_delete_bekerja(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        $guru = User::factory()->guru()->create(['tenant_id' => $this->tenant->id]);
        $kepsek = User::factory()->kepsek()->create(['tenant_id' => $this->tenant->id]);
        $mapel = MataPelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'aktif' => true]);

        $tp = TujuanPembelajaranPm::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'nama_mapel' => 'Matematika',
            'tingkat' => 1,
            'fase' => 'A',
            'kode_tp' => 'TP-1',
            'deskripsi' => 'Memahami bilangan cacah',
            'semester_target' => 1,
            'alokasi_jp' => 4,
            'urutan' => 1,
        ]);

        $prota = ProtaItem::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'tahun_ajaran' => '2026/2027',
            'tingkat' => 1,
            'nama_mapel' => 'Matematika',
            'semester' => 1,
            'bab' => 'Bab 1',
            'materi' => 'Bilangan',
            'alokasi_jp' => 4,
            'tp_id' => $tp->id,
            'urutan' => 1,
        ]);

        $jurnal = JurnalMengajar::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'tp_id' => $tp->id,
            'tanggal' => '2026-07-15',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '1A',
            'topik' => 'Bilangan Cacah',
            'kegiatan' => 'Eksplorasi bilangan cacah',
        ]);

        $supervisi = SupervisiPm::forceCreate([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'kepsek_id' => $kepsek->id,
            'tahun_ajaran' => '2026/2027',
            'semester' => 1,
            'status' => 'diajukan',
        ]);

        // 1. Force-delete TP -> jurnal_mengajar.tp_id menjadi NULL (nullOnDelete)
        $tp->forceDelete();
        $this->assertNull($jurnal->fresh()->tp_id);

        // 2. Force-delete kepsek -> pm_supervisi.kepsek_id menjadi NULL (nullOnDelete)
        $kepsek->forceDelete();
        $this->assertNull($supervisi->fresh()->kepsek_id);

        // 3. Force-delete guru -> pm_prota.guru_id menjadi NULL, pm_supervisi terhapus (cascadeOnDelete)
        $guru->forceDelete();
        $this->assertNull($prota->fresh()->guru_id);
        $this->assertNull(SupervisiPm::find($supervisi->id));
    }
}
