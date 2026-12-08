<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi audit 2026-12-06: tipe_ujian harus benar-benar tersimpan
 * (sebelumnya lolos validasi tetapi dibuang fillable karena kolomnya
 * tidak ada di skema), dan filter index tidak boleh menyentuh kolom
 * fiktif (memicu 500 di PostgreSQL).
 */
class TryoutPackageTipeUjianTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private MataPelajaran $mapel;

    private Category $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'simantap.cbt_enabled' => true,
            'simantap.exam_engine_tryout' => true,
        ]);

        $this->admin = User::factory()->admin()->create();
        $this->mapel = MataPelajaran::create(['nama' => 'Matematika', 'jenjang' => 'SD']);
        $this->kategori = Category::create(['nama_kategori' => 'Akademik']);
    }

    /** @return array<string, mixed> */
    private function payload(string $kode, string $tipe = 'AKM'): array
    {
        return [
            'category_id' => $this->kategori->id,
            'kode_paket' => $kode,
            'nama_paket' => 'Paket '.$kode,
            'jenjang' => 'SD',
            'tipe_ujian' => $tipe,
            'tahun_paket' => 2026,
            'total_soal' => 1,
            'waktu_menit' => 60,
            'kkm' => 60,
        ];
    }

    public function test_tipe_ujian_tersimpan_saat_store_dan_update(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tryout.packages.store'), $this->payload('PKT-TU1', 'AKM'))
            ->assertRedirect();

        $package = Package::where('kode_paket', 'PKT-TU1')->firstOrFail();
        $this->assertSame('AKM', $package->tipe_ujian);

        $this->actingAs($this->admin)
            ->put(route('admin.tryout.packages.update', $package), $this->payload('PKT-TU1', 'UNBK'))
            ->assertRedirect();

        $this->assertSame('UNBK', $package->fresh()->tipe_ujian);
    }

    public function test_filter_tipe_ujian_index_berjalan_tanpa_error(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tryout.packages.store'), $this->payload('PKT-AKM', 'AKM'))
            ->assertRedirect();
        $this->actingAs($this->admin)
            ->post(route('admin.tryout.packages.store'), $this->payload('PKT-USBN', 'USBN'))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.tryout.packages.index', ['tipe_ujian' => 'AKM']))
            ->assertOk()
            ->assertSee('Paket PKT-AKM')
            ->assertDontSee('Paket PKT-USBN');
    }

    public function test_filter_mata_pelajaran_memakai_subjek_paket(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.tryout.packages.store'), $this->payload('PKT-MAP', 'AKM'))
            ->assertRedirect();
        $package = Package::where('kode_paket', 'PKT-MAP')->firstOrFail();

        Subject::create([
            'uuid' => (string) Str::uuid(),
            'package_id' => $package->id,
            'mata_pelajaran_id' => $this->mapel->id,
            'urutan' => 1,
            'bobot' => 1,
            'jumlah_soal' => 1,
            'durasi_menit' => 30,
            'passing_grade_mapel' => 60,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.tryout.packages.store'), $this->payload('PKT-NO-MAP', 'USBN'))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.tryout.packages.index', ['mata_pelajaran_id' => $this->mapel->id]))
            ->assertOk()
            ->assertSee('Paket PKT-MAP')
            ->assertDontSee('Paket PKT-NO-MAP');
    }
}
