<?php

namespace Tests\Feature;

use App\Models\Nilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Services\SemesterGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi audit 19 Des 2026:
 *  1. semester_id palsu tidak boleh membuat kunci semester terlewat.
 *  2. tabel `nilai` terpisah per semester dan kuncinya dicek terhadap semester
 *     tempat nilai itu berada (bukan semester aktif saat ini).
 */
class SemesterGuardNilaiTest extends TestCase
{
    use RefreshDatabase;

    private Semester $lama;   // 2025/2026 ganjil — terkunci

    private Semester $aktif;  // 2025/2026 genap  — terbuka, semester terbaru/aktif

    protected function setUp(): void
    {
        parent::setUp();

        $this->lama = Semester::forceCreate([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
            'dikunci_at' => now(),
        ]);
        $this->aktif = Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]);
    }

    private function siswaUntuk(User $guru): Siswa
    {
        return Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'S'.random_int(1000, 9999),
            'nisn' => (string) random_int(1000000000, 9999999999),
            'nama_peserta_didik' => 'Siswa Uji',
            'kelas' => '6.A',
            'jenis_kelamin' => 'L',
        ]);
    }

    private function payloadNilai(Siswa $siswa, string $tanggal): array
    {
        return [
            'siswa_id' => $siswa->id,
            'tanggal' => $tanggal,
            'jenis' => 'Tugas',
            'judul_penilaian' => 'Tugas Uji',
            'mata_pelajaran' => 'IPAS',
            'nilai' => 80,
        ];
    }

    // ---------------------------------------------------------------- temuan #1

    public function test_resolve_semester_dengan_id_palsu_jatuh_ke_semester_aktif_bukan_null(): void
    {
        $resolved = app(SemesterGuard::class)->resolveSemester(null, null, 99999999);

        $this->assertNotNull($resolved);
        $this->assertSame($this->aktif->id, $resolved->id);
    }

    public function test_id_palsu_tidak_melewati_kunci_semester_aktif_yang_terkunci(): void
    {
        $this->aktif->forceFill(['dikunci_at' => now()])->save();

        Route::post('/_uji/semester-open', fn () => response('ok'))->middleware('semester.open');

        $this->postJson('/_uji/semester-open', ['semester_id' => 99999999])->assertStatus(423);
        $this->postJson('/_uji/semester-open', ['semester_id' => $this->lama->id])->assertStatus(423);
        $this->postJson('/_uji/semester-open', [])->assertStatus(423);
    }

    public function test_id_palsu_lolos_bila_semester_aktif_terbuka(): void
    {
        Route::post('/_uji/semester-open', fn () => response('ok'))->middleware('semester.open');

        $this->postJson('/_uji/semester-open', ['semester_id' => 99999999])->assertOk();
    }

    public function test_tahun_ajaran_dan_semester_valid_tetap_didahulukan_atas_id_palsu(): void
    {
        $resolved = app(SemesterGuard::class)->resolveSemester('2025/2026', 'ganjil', 99999999);

        $this->assertSame($this->lama->id, $resolved->id);
    }

    // ---------------------------------------------------------------- temuan #2

    public function test_tanggal_diterjemahkan_ke_semester_yang_benar(): void
    {
        $guard = app(SemesterGuard::class);

        $this->assertSame($this->lama->id, $guard->resolveByTanggal('2025-10-10')->id);
        $this->assertSame($this->lama->id, $guard->resolveByTanggal('2025-07-01')->id);
        $this->assertSame($this->aktif->id, $guard->resolveByTanggal('2026-01-05')->id);
        $this->assertSame($this->aktif->id, $guard->resolveByTanggal('2026-06-30')->id);
        // Semester padanan belum ada (2026/2027 ganjil) -> semester aktif.
        $this->assertSame($this->aktif->id, $guard->resolveByTanggal('2026-09-01')->id);
    }

    public function test_nilai_bertanggal_mundur_ke_semester_terkunci_ditolak_walau_semester_aktif_terbuka(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);

        $this->actingAs($guru)
            ->post(route('guru.nilai.store'), $this->payloadNilai($siswa, '2025-10-10'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('nilai', 0);
    }

    public function test_nilai_di_semester_terbuka_tersimpan_dengan_semester_id(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);

        $this->actingAs($guru)
            ->post(route('guru.nilai.store'), $this->payloadNilai($siswa, '2026-02-10'))
            ->assertRedirect(route('guru.nilai.index'));

        $this->assertDatabaseHas('nilai', [
            'siswa_id' => $siswa->id,
            'semester_id' => $this->aktif->id,
        ]);
    }

    public function test_nilai_lama_di_semester_terkunci_tidak_bisa_diubah_atau_dihapus(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);
        $nilai = Nilai::create([
            'guru_id' => $guru->id, 'siswa_id' => $siswa->id,
            'nama_guru' => $guru->nama_lengkap, 'nama_siswa' => 'Siswa Uji',
            'tanggal' => '2025-10-10', 'jenis' => 'Tugas', 'judul_penilaian' => 'Lama',
            'mata_pelajaran' => 'IPAS', 'nilai' => 70,
        ]);
        // Hook creating mengisi semester_id dari tanggal.
        $this->assertSame($this->lama->id, (int) $nilai->fresh()->semester_id);

        $this->actingAs($guru)
            ->put(route('guru.nilai.update', $nilai), $this->payloadNilai($siswa, '2026-02-10') + ['nilai' => 99])
            ->assertSessionHas('error');
        $this->assertSame('70.00', (string) $nilai->fresh()->nilai);

        $this->actingAs($guru)
            ->delete(route('guru.nilai.destroy', $nilai))
            ->assertSessionHas('error');
        $this->assertNotNull(Nilai::find($nilai->id));
    }

    public function test_memindahkan_nilai_terbuka_ke_tanggal_semester_terkunci_ditolak(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);
        $nilai = Nilai::create([
            'guru_id' => $guru->id, 'siswa_id' => $siswa->id,
            'nama_guru' => $guru->nama_lengkap, 'nama_siswa' => 'Siswa Uji',
            'tanggal' => '2026-02-10', 'jenis' => 'Tugas', 'judul_penilaian' => 'Baru',
            'mata_pelajaran' => 'IPAS', 'nilai' => 70,
        ]);

        $this->actingAs($guru)
            ->put(route('guru.nilai.update', $nilai), $this->payloadNilai($siswa, '2025-10-10') + ['nilai' => 99])
            ->assertSessionHas('error');

        $this->assertSame($this->aktif->id, (int) $nilai->fresh()->semester_id);
        $this->assertSame('70.00', (string) $nilai->fresh()->nilai);
    }

    public function test_input_nilai_cepat_tersimpan_ke_semester_aktif_dan_tidak_menimpa_semester_lain(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);
        $lama = Nilai::create([
            'guru_id' => $guru->id, 'siswa_id' => $siswa->id,
            'nama_guru' => $guru->nama_lengkap, 'nama_siswa' => 'Siswa Uji',
            'tanggal' => '2025-10-10', 'jenis' => 'Ulangan Harian', 'judul_penilaian' => 'UH 1',
            'mata_pelajaran' => 'IPAS', 'nilai' => 55,
        ]);

        $this->actingAs($guru)->postJson(route('guru.input-nilai.simpan'), [
            'jenis' => 'UH', 'judul_penilaian' => 'UH 1',
            'nilai' => [['siswa_id' => $siswa->id, 'nilai' => 90]],
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame('55.00', (string) $lama->fresh()->nilai, 'Nilai semester lama tidak boleh tertimpa.');
        $this->assertDatabaseHas('nilai', [
            'siswa_id' => $siswa->id, 'judul_penilaian' => 'UH 1', 'semester_id' => $this->aktif->id,
        ]);
        $this->assertSame(2, Nilai::where('siswa_id', $siswa->id)->count());
    }

    public function test_input_nilai_cepat_ditolak_423_bila_semester_aktif_terkunci(): void
    {
        $this->aktif->forceFill(['dikunci_at' => now()])->save();
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);

        $this->actingAs($guru)->postJson(route('guru.input-nilai.simpan'), [
            'jenis' => 'UH', 'judul_penilaian' => 'UH 2',
            'nilai' => [['siswa_id' => $siswa->id, 'nilai' => 90]],
        ])->assertStatus(423);

        $this->assertDatabaseCount('nilai', 0);
    }

    public function test_backfill_command_dry_run_lalu_apply(): void
    {
        $guru = User::factory()->guru()->create();
        $siswa = $this->siswaUntuk($guru);
        $baris = [];
        foreach (['2025-10-10', '2026-02-10', '2026-09-01'] as $i => $tgl) {
            $baris[] = Nilai::create([
                'guru_id' => $guru->id, 'siswa_id' => $siswa->id,
                'nama_guru' => $guru->nama_lengkap, 'nama_siswa' => 'Siswa Uji',
                'tanggal' => $tgl, 'jenis' => 'Tugas', 'judul_penilaian' => "T{$i}",
                'mata_pelajaran' => 'IPAS', 'nilai' => 70,
            ]);
        }
        // Simulasikan data lama (sebelum migrasi): semester_id kosong.
        Nilai::withoutGlobalScopes()->update(['semester_id' => null]);

        Artisan::call('simantap:backfill-nilai-semester');
        $this->assertSame(3, Nilai::whereNull('semester_id')->count(), 'dry-run tidak boleh menulis');

        Artisan::call('simantap:backfill-nilai-semester', ['--apply' => true]);
        $this->assertSame($this->lama->id, (int) $baris[0]->fresh()->semester_id);
        $this->assertSame($this->aktif->id, (int) $baris[1]->fresh()->semester_id);
        // 2026-09-01 = ganjil 2026/2027 yang belum ada -> dibiarkan NULL dan dilaporkan.
        $this->assertNull($baris[2]->fresh()->semester_id);
    }
}
