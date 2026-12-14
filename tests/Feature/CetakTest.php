<?php

namespace Tests\Feature;

use App\Models\Catatan;
use App\Models\Kehadiran;
use App\Models\NilaiErapot;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CetakTest extends TestCase
{
    use RefreshDatabase;

    private function buatSiswa(): Siswa
    {
        $guru = User::factory()->guru()->create();

        return Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'C001',
            'nisn' => '1111111111',
            'nama_peserta_didik' => 'Citra Cetak',
            'kelas' => '6.A',
            'jenis_kelamin' => 'P',
            'tinggi_badan' => '130',
            'berat_badan' => '28',
        ]);
    }

    private function seedNilai(Siswa $siswa): void
    {
        foreach ([['Matematika', 85, 'B'], ['Bahasa Indonesia', 92, 'A']] as [$mapel, $nilai, $predikat]) {
            NilaiErapot::create([
                'siswa_id' => $siswa->id,
                'guru_id' => $siswa->guru_id,
                'mata_pelajaran' => $mapel,
                'kelas' => '6.A',
                'semester' => 'Ganjil',
                'tahun_ajaran' => '2025/2026',
                'nilai_akhir' => $nilai,
                'predikat' => $predikat,
                'deskripsi_capaian' => "Baik dalam {$mapel}.",
            ]);
        }
        Kehadiran::create(['guru_id' => $siswa->guru_id, 'siswa_id' => $siswa->id, 'tanggal' => '2025-08-01', 'status' => 'S']);
        Kehadiran::create(['guru_id' => $siswa->guru_id, 'siswa_id' => $siswa->id, 'tanggal' => '2025-08-02', 'status' => 'I']);
        Kehadiran::create(['guru_id' => $siswa->guru_id, 'siswa_id' => $siswa->id, 'tanggal' => '2025-08-03', 'status' => 'A']);
        Catatan::create([
            'guru_id' => $siswa->guru_id, 'siswa_id' => $siswa->id,
            'nama_guru' => 'Guru', 'nama_siswa' => 'Citra',
            'tanggal' => '2025-12-01', 'jenis' => 'apresiasi', 'catatan' => 'Rajin belajar.',
        ]);
    }

    public function test_guest_dialihkan_ke_login(): void
    {
        $this->get(route('admin.cetak.leger'))->assertRedirect(route('login'));
    }

    public function test_guru_ditolak_akses_cetak(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)->get(route('admin.cetak.leger'))->assertForbidden();
        $this->actingAs($guru)->get(route('admin.cetak.pelengkap'))->assertForbidden();
        $this->actingAs($guru)->get(route('admin.cetak.nilai'))->assertForbidden();
    }

    public function test_admin_dapat_membuka_halaman_kosong(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['admin.cetak.leger', 'admin.cetak.pelengkap', 'admin.cetak.nilai'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
    }

    public function test_leger_menampilkan_matriks_nilai(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->buatSiswa();
        $this->seedNilai($siswa);

        $res = $this->actingAs($admin)->get(route('admin.cetak.leger', [
            'kelas' => '6.A', 'semester' => 'Ganjil', 'tahun_ajaran' => '2025/2026',
        ]))->assertOk();
        $res->assertSee('table-wrapper', false);
        $res->assertSee('Citra Cetak');
        $res->assertSee('Matematika');
        $res->assertSee('88,50'); // rata-rata (85+92)/2
    }

    public function test_pelengkap_menampilkan_rekap_hadir_dan_fisik(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->buatSiswa();
        $this->seedNilai($siswa);

        $res = $this->actingAs($admin)->get(route('admin.cetak.pelengkap', [
            'kelas' => '6.A',
        ]))->assertOk();
        $res->assertSee('Citra Cetak');
        $res->assertSee('130 cm');
        $res->assertSee('Rajin belajar.');
    }

    public function test_nilai_show_menampilkan_deskripsi_dan_ketidakhadiran(): void
    {
        $admin = User::factory()->admin()->create();
        $siswa = $this->buatSiswa();
        $this->seedNilai($siswa);

        $res = $this->actingAs($admin)->get(route('admin.cetak.nilai.show', [
            'siswa' => $siswa->id, 'semester' => 'Ganjil', 'tahun_ajaran' => '2025/2026',
        ]))->assertOk();
        $res->assertSee('Citra Cetak');
        $res->assertSee('Bahasa Indonesia');
        $res->assertSee('Rajin belajar.');
    }

    public function test_dropdown_tahun_ajaran_menyaring_ekskul_dan_memperluas_tingkat_kelas_1(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $sem24 = Semester::create(['semester_id' => '20242', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'genap']);
        $sem25 = Semester::create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap']);

        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $sem25->id, 'nama_rombel' => '1.A', 'tingkat' => '1', 'jenis_rombel' => '1']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $sem25->id, 'nama_rombel' => 'FUTSAL', 'tingkat' => '0', 'jenis_rombel' => '51']);

        // Siswa yang kolom kelas aktifnya sempat tertimpa ekskul FUTSAL, tetapi memiliki nilai e-Rapor di 1.A
        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'K101',
            'nisn' => '2222222222',
            'nama_peserta_didik' => 'Ananda Kelas Satu',
            'kelas' => 'FUTSAL',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '1.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2025/2026',
            'nilai_akhir' => 88,
            'predikat' => 'B',
        ]);

        // Buka ?kelas=1&semester=Genap&tahun_ajaran=2025/2026 -> otomatis menemukan siswa 1.A, dropdown Tahun Ajaran berisi 2024/2025 & 2025/2026, dan FUTSAL tersaring keluar
        $res = $this->actingAs($admin)->get(route('admin.cetak.nilai', [
            'kelas' => '1',
            'semester' => 'Genap',
            'tahun_ajaran' => '2025/2026',
        ]))->assertOk();

        $res->assertSee('<select id="fld-cetak-nilai-tahun-ajaran"', false);
        $res->assertSee('2024/2025');
        $res->assertSee('2025/2026');
        $res->assertDontSee('<option value="FUTSAL"', false);
        $res->assertSee('Ananda Kelas Satu');
        $res->assertSee('1 mapel');
    }

    public function test_ganti_tahun_ajaran_tidak_membawa_kelas_periode_lama_dan_varian_jenis_rombel_dinormalisasi(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $semOld = Semester::create(['semester_id' => '20242', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'genap']);
        $semNew = Semester::create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap']);

        // Label berkapitalisasi ("Reguler"/"Ekskul") harus tetap dikenali seperti kode Dapodik "1"/"51".
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semOld->id, 'nama_rombel' => '4.A', 'tingkat' => '4', 'jenis_rombel' => 'Reguler']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semOld->id, 'nama_rombel' => '6.A', 'tingkat' => '6', 'jenis_rombel' => 'Reguler']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semOld->id, 'nama_rombel' => 'FUTSAL', 'tingkat' => '0', 'jenis_rombel' => 'Ekskul']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semNew->id, 'nama_rombel' => '5.A', 'tingkat' => '5', 'jenis_rombel' => '1']);

        $siswaLama = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'K401',
            'nisn' => '3333333333',
            'nama_peserta_didik' => 'Siswa Periode Lama',
            'kelas' => '4.A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $siswaBaru = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'K501',
            'nisn' => '4444444444',
            'nama_peserta_didik' => 'Siswa Periode Baru',
            'kelas' => '5.A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswaLama->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2024/2025',
            'nilai_akhir' => 80,
            'predikat' => 'B',
        ]);
        NilaiErapot::create([
            'siswa_id' => $siswaBaru->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '5.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2025/2026',
            'nilai_akhir' => 90,
            'predikat' => 'A',
        ]);

        // Simulasi auto-submit ganti Tahun Ajaran: query string masih membawa kelas 5.A dari periode berikutnya.
        $res = $this->actingAs($admin)->get(route('admin.cetak.nilai', [
            'kelas' => '5.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2024/2025',
        ]))->assertOk();

        $res->assertSee('Siswa Periode Lama');
        $res->assertDontSee('Siswa Periode Baru');
        $res->assertDontSee('<option value="5.A"', false);
        $res->assertSee('<option value="4.A"', false);
        // Rombel berlabel "Reguler" tetap muncul, rombel berlabel "Ekskul" tetap tersaring keluar.
        $res->assertSee('<option value="6.A"', false);
        $res->assertDontSee('<option value="FUTSAL"', false);
    }

    public function test_kohort_periode_lama_tidak_mencampur_siswa_yang_kini_berada_di_kelas_lain(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $semLama = Semester::create(['semester_id' => '20242', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'genap']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semLama->id, 'nama_rombel' => '4.A', 'tingkat' => '4', 'jenis_rombel' => '1']);
        Rombel::create(['dapodik_id' => (string) Str::uuid(), 'semester_id' => $semLama->id, 'nama_rombel' => '5.A', 'tingkat' => '5', 'jenis_rombel' => '1']);

        // Keduanya kini tercatat aktif di 5.A, tetapi pada 2024/2025 siswa pertama masih di 4.A.
        $naikKelas = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'K503',
            'nisn' => '5555555555',
            'nama_peserta_didik' => 'Siswa Naik Kelas',
            'kelas' => '5.A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $tetap = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'K502',
            'nisn' => '6666666666',
            'nama_peserta_didik' => 'Siswa Tetap Lima',
            'kelas' => '5.A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $naikKelas->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2024/2025',
            'nilai_akhir' => 80,
            'predikat' => 'B',
        ]);
        NilaiErapot::create([
            'siswa_id' => $tetap->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '5.A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2024/2025',
            'nilai_akhir' => 90,
            'predikat' => 'A',
        ]);

        $params = ['kelas' => '5.A', 'semester' => 'Genap', 'tahun_ajaran' => '2024/2025'];

        $nilai = $this->actingAs($admin)->get(route('admin.cetak.nilai', $params))->assertOk();
        $nilai->assertSee('Siswa Tetap Lima');
        $nilai->assertDontSee('Siswa Naik Kelas');

        $kelengkapan = $this->actingAs($admin)->get(route('admin.cetak.kelengkapan', $params))->assertOk();
        $kelengkapan->assertSee('Siswa Terdata (5.A)');
        $kelengkapan->assertSee('Siswa Tetap Lima');
        $kelengkapan->assertDontSee('Siswa Naik Kelas');
    }

    public function test_halaman_kelengkapan_dan_leger_tetap_tampil_saat_tidak_ada_kelas(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.cetak.kelengkapan'))->assertOk()
            ->assertSee('Belum ada kelas/rombel untuk periode ini');
        $this->actingAs($admin)->get(route('admin.cetak.leger'))->assertOk()
            ->assertSee('Belum ada kelas/rombel untuk periode ini');
    }

    public function test_tanda_tangan_rapor_hanya_menampilkan_wali_kelas_bukan_guru_mapel(): void
    {
        $admin = User::factory()->admin()->create();
        $waliKelas = User::factory()->guru()->create(['nama_lengkap' => 'Budi Wali Kelas']);
        $guruMapel = User::factory()->guru()->create(['nama_lengkap' => 'Siti Guru Mapel']);

        $sem = \App\Models\Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $rombel = Rombel::create([
            'dapodik_id' => (string) \Illuminate\Support\Str::uuid(),
            'semester_id' => $sem->id,
            'nama_rombel' => 'Kelas 4.A',
            'tingkat' => '4',
            'guru_id' => $waliKelas->id,
        ]);

        $siswa = Siswa::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'semester_id' => $sem->id,
            'rombel_id' => $rombel->id,
            'guru_id' => $guruMapel->id,
            'nama_guru' => 'Siti Guru Mapel',
            'nis' => 'WK01',
            'nama_peserta_didik' => 'Siswa Uji Wali',
            'kelas' => 'Kelas 4.A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        // 1. Pengaturan tanda tangan wali kelas hanya memuat guru yang ditugaskan sebagai wali kelas.
        $this->actingAs($admin)->get(route('admin.cetak.pengaturan-rapor'))
            ->assertOk()
            ->assertSee('Budi Wali Kelas')
            ->assertDontSee('Siti Guru Mapel');

        // 2. Cetakan rapor siswa menampilkan nama wali kelas rombel, bukan guru mapel.
        $this->actingAs($admin)->get(route('admin.cetak.nilai.show', [
            'siswa' => $siswa->id,
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
        ]))
            ->assertOk()
            ->assertSee('Budi Wali Kelas')
            ->assertDontSee('Siti Guru Mapel');
    }
}
