<?php

namespace Tests\Feature;

use App\Models\Dimensi;
use App\Models\MataPelajaran;
use App\Models\PembelajaranMendalam\ProsemItem;
use App\Models\Perangkat\PerangkatPembelajaran;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Subject;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Verifikasi PR 1 Audit Pass 2:
 * - #1 (P1): Tryout package filter tipe_ujian/mata_pelajaran_id & persistensi field edit.
 * - #2 (P2): Generator RPM menyimpan semester title-case ('Ganjil'/'Genap').
 * - #4 (P2): Guru/TKAController::index bebas N+1 (O(1) query pada tabel dimensi).
 */
class AuditPass2Pr1Test extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Audit Pass 2',
            'subdomain' => 'sdn-audit-pass2',
            'aktif' => true,
        ]);
        TenantContext::set($this->tenant->id);

        $this->admin = User::factory()->admin()->create(['tenant_id' => $this->tenant->id]);
        $this->guru = User::factory()->guru()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_tryout_package_admin_store_update_dan_filter_tipe_ujian_serta_mapel(): void
    {
        $mapelMtk = MataPelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'jenjang' => 'SD', 'aktif' => true]);
        $mapelIpa = MataPelajaran::create(['nama' => 'IPA', 'kode' => 'IPA', 'jenjang' => 'SD', 'aktif' => true]);
        $kategori = Category::create(['nama_kategori' => 'Tryout SD', 'aktif' => true]);

        // 1. Store menyimpan tipe_ujian, mata_pelajaran_id, dan total_soal
        $createResp = $this->actingAs($this->admin)->post(route('admin.tryout.packages.store'), [
            'category_id' => $kategori->id,
            'kode_paket' => 'PKT-AKM-01',
            'nama_paket' => 'Paket AKM Literasi',
            'jenjang' => 'SD',
            'tipe_ujian' => 'AKM',
            'tahun_paket' => 2026,
            'mata_pelajaran_id' => $mapelMtk->id,
            'total_soal' => 35,
            'waktu_menit' => 90,
            'kkm' => 75,
            'deskripsi' => 'Deskripsi awal',
        ]);
        $createResp->assertRedirect(route('admin.tryout.packages.index'));

        $package = Package::where('kode_paket', 'PKT-AKM-01')->firstOrFail();
        $this->assertSame('AKM', $package->tipe_ujian);
        $this->assertSame($mapelMtk->id, $package->mata_pelajaran_id);
        $this->assertSame(35, $package->total_soal);
        $this->assertSame(90, $package->durasi_total_menit);
        $this->assertSame(75.0, $package->passing_grade);

        // 2. Update menyimpan perubahan tipe_ujian, mata_pelajaran_id, dan total_soal
        $updateResp = $this->actingAs($this->admin)->put(route('admin.tryout.packages.update', $package), [
            'category_id' => $kategori->id,
            'kode_paket' => 'PKT-AKM-01',
            'nama_paket' => 'Paket UNBK Matematika',
            'jenjang' => 'SD',
            'tipe_ujian' => 'UNBK',
            'tahun_paket' => 2026,
            'mata_pelajaran_id' => $mapelIpa->id,
            'total_soal' => 50,
            'waktu_menit' => 120,
            'kkm' => 80,
            'deskripsi' => 'Deskripsi baru',
        ]);
        $updateResp->assertRedirect(route('admin.tryout.packages.index'));

        $package->refresh();
        $this->assertSame('UNBK', $package->tipe_ujian);
        $this->assertSame($mapelIpa->id, $package->mata_pelajaran_id);
        $this->assertSame(50, $package->total_soal);
        $this->assertSame(120, $package->durasi_total_menit);

        // 3. Paket kedua yang mapelnya hanya lewat relasi subjects (bukan kolom langsung)
        $packageViaSubject = Package::create([
            'category_id' => $kategori->id,
            'kode_paket' => 'PKT-USBN-02',
            'nama_paket' => 'Paket USBN Gabungan',
            'jenjang' => 'SD',
            'tipe_ujian' => 'USBN',
            'tahun_paket' => 2026,
            'mata_pelajaran_id' => null,
            'total_soal' => 40,
            'durasi_total_menit' => 60,
            'passing_grade' => 70,
            'aktif' => true,
        ]);
        Subject::create([
            'package_id' => $packageViaSubject->id,
            'mata_pelajaran_id' => $mapelMtk->id,
            'urutan' => 1,
            'bobot' => 1.0,
            'jumlah_soal' => 20,
            'durasi_menit' => 30,
            'passing_grade_mapel' => 70,
        ]);

        // 4. Filter by tipe_ujian tidak 500 & mengembalikan paket yang sesuai
        $this->actingAs($this->admin)
            ->get(route('admin.tryout.packages.index', ['tipe_ujian' => 'UNBK']))
            ->assertOk()
            ->assertSee('Paket UNBK Matematika')
            ->assertDontSee('Paket USBN Gabungan');

        // 5. Filter by mata_pelajaran_id cocok baik dari kolom langsung maupun relasi subjects
        $this->actingAs($this->admin)
            ->get(route('admin.tryout.packages.index', ['mata_pelajaran_id' => $mapelIpa->id]))
            ->assertOk()
            ->assertSee('Paket UNBK Matematika')
            ->assertDontSee('Paket USBN Gabungan');

        $this->actingAs($this->admin)
            ->get(route('admin.tryout.packages.index', ['mata_pelajaran_id' => $mapelMtk->id]))
            ->assertOk()
            ->assertSee('Paket USBN Gabungan')
            ->assertDontSee('Paket UNBK Matematika');
    }

    public function test_generator_rpm_menyimpan_semester_title_case(): void
    {
        MataPelajaran::create(['nama' => 'Matematika', 'kode' => 'MTK', 'aktif' => true, 'urutan' => 1]);
        Semester::create([
            'tenant_id' => $this->tenant->id,
            'semester_id' => '2026-2',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'genap',
        ]);
        SekolahSettings::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $this->guru->id,
            'nama_sekolah' => 'SDN Uji Audit Pass 2',
            'pengaturan' => [
                'gemini_api_key' => 'test-gemini-key',
                'gemini_model' => 'gemini-2.5-flash',
                'gemini_daily_quota' => 60,
            ],
        ]);

        // 1. generateBatch semester 1 -> 'Ganjil'
        ProsemItem::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $this->guru->id,
            'tahun_ajaran' => '2026/2027',
            'tingkat' => 1,
            'nama_mapel' => 'Matematika',
            'semester' => 1,
            'bab' => 'Bab 1',
            'materi' => 'Bilangan Cacah',
            'alokasi_jp' => 2,
            'bulan' => 7,
            'minggu_ke' => 2,
            'urutan' => 1,
        ]);

        $this->actingAs($this->guru)->post(route('guru.pm.generate.batch'), [
            'tahun_ajaran' => '2026/2027',
            'semester' => 1,
            'tingkat' => 1,
            'kelas' => '1A',
            'mapel' => ['Matematika'],
            'dari_tanggal' => '2026-07-13',
            'sampai_tanggal' => '2026-07-17',
            'mode' => 'cepat',
            'buat_modul' => 1,
            'buat_jurnal' => 0,
        ])->assertRedirect();

        $batchRpm = PerangkatPembelajaran::where('guru_id', $this->guru->id)->latest('id')->firstOrFail();
        $this->assertSame('Ganjil', $batchRpm->semester);

        // 2. generateRpmAi mengikuti semester aktif DB dalam Title Case ('Genap')
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'tujuan_pembelajaran' => 'Memahami pecahan sederhana',
                            'dimensi' => ['Penalaran Kritis', 'Kolaborasi'],
                            'pengalaman' => ['memahami' => 'Diskusi konsep', 'mengaplikasi' => 'Latihan kelompok', 'merefleksi' => 'Refleksi diri'],
                            'pendahuluan' => 'Salam & apersepsi',
                            'kegiatan_inti' => 'Eksplorasi pecahan',
                            'penutup' => 'Refleksi',
                            'asesmen' => 'Formatif observasi',
                            'lkpd' => 'LKPD Pecahan',
                            'rubrik' => 'Rubrik 4 level',
                            'media_sumber' => 'Kertas lipat',
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($this->guru)->post(route('guru.pm.generate.rpm-ai'), [
            'nama_mapel' => 'Matematika',
            'tingkat' => 1,
            'materi' => 'Pecahan Sederhana',
        ])->assertRedirect();

        $aiRpm = PerangkatPembelajaran::where('guru_id', $this->guru->id)
            ->where('judul', 'like', '%Pecahan Sederhana%')
            ->firstOrFail();
        $this->assertSame('Genap', $aiRpm->semester);
    }

    public function test_tka_guru_index_bebas_n_plus_1_dan_agregasi_akurat(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $siswa = Siswa::create([
                'tenant_id' => $this->tenant->id,
                'guru_id' => $this->guru->id,
                'nis' => sprintf('2026%04d', $i),
                'nama_peserta_didik' => "Siswa Uji {$i}",
                'jenis_kelamin' => 'L',
                'kelas' => '1A',
                'aktif' => true,
            ]);

            // 15 siswa skor 3 (>= 2.5 = Siap), 10 siswa skor 2 (< 2.5 = Perlu Bimbingan)
            $skor = $i <= 15 ? 3 : 2;
            Dimensi::create([
                'tenant_id' => $this->tenant->id,
                'guru_id' => $this->guru->id,
                'nama_guru' => $this->guru->nama_lengkap,
                'siswa_id' => $siswa->id,
                'nama_siswa' => $siswa->nama_peserta_didik,
                'no_dimensi' => 1,
                'dimensi' => 'Keimanan dan Ketakwaan',
                'skor' => $skor,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->guru)->get(route('guru.tka.index'));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertViewHas('jumlahSiap', 15);
        $response->assertViewHas('jumlahPerluBimbingan', 10);

        $dimensiQueries = array_filter(
            $queries,
            static fn (array $q): bool => str_contains(strtolower($q['query']), '"dimensi"')
                || str_contains(strtolower($q['query']), '`dimensi`')
                || str_contains(strtolower($q['query']), 'from dimensi')
        );

        // Sebelumnya: 6 query loop dimensi + 25 query per siswa = 31 query.
        // Setelah fix: maksimal 2 query O(1) ke tabel dimensi.
        $this->assertLessThanOrEqual(2, count($dimensiQueries), 'Tabel dimensi tidak boleh di-query N+1 per siswa.');
    }
}
