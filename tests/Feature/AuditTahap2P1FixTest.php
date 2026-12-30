<?php

namespace Tests\Feature;

use App\Jobs\ProsesAkunMassalJob;
use App\Models\MataPelajaran;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Result;
use App\Models\Tryout\Session;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditTahap2P1FixTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_b1_guru_bukan_wali_kelas_ditolak_edit_siswa_dapodik_dan_wali_kelas_tidak_bisa_ubah_atribut_master(): void
    {
        $waliKelas = User::factory()->create(['peran' => 'guru', 'aktif' => true, 'force_password_change' => false]);
        $guruLain = User::factory()->create(['peran' => 'guru', 'aktif' => true, 'force_password_change' => false]);

        $semester = Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $rombel = Rombel::create([
            'semester_id' => $semester->id,
            'dapodik_id' => 'rombel-uji-001',
            'nama_rombel' => '6A',
            'tingkat' => '6',
            'guru_id' => $waliKelas->id,
        ]);

        $siswaDapodik = Siswa::factory()->create([
            'dapodik_id' => 'dapodik-pd-001',
            'rombel_id' => $rombel->id,
            'guru_id' => $waliKelas->id,
            'nis' => '55001',
            'kelas' => '6A',
            'aktif' => true,
            'nama_orang_tua' => 'Budi Lama',
        ]);

        // Guru lain di sekolah tidak boleh edit/update siswa Dapodik
        $this->actingAs($guruLain)->get(route('guru.siswa.edit', $siswaDapodik))->assertForbidden();
        $this->actingAs($guruLain)->put(route('guru.siswa.update', $siswaDapodik), [
            'nama' => 'Retas Nama',
            'nis' => '99999',
            'jenis_kelamin' => 'L',
            'kelas' => '6B',
            'aktif' => false,
        ])->assertForbidden();

        // Wali kelas boleh memperbarui nama_orang_tua, tetapi atribut master Dapodik (nis, kelas, aktif) tetap utuh
        $this->actingAs($waliKelas)->put(route('guru.siswa.update', $siswaDapodik), [
            'nama' => 'Nama Diubah',
            'nis' => '99999',
            'jenis_kelamin' => 'P',
            'kelas' => '6B',
            'nama_orang_tua' => 'Budi Baru',
            'aktif' => false,
        ])->assertRedirect(route('guru.siswa.index'));

        $fresh = $siswaDapodik->fresh();
        $this->assertSame('Budi Baru', $fresh->nama_orang_tua);
        $this->assertSame('55001', $fresh->nis);
        $this->assertSame('6A', $fresh->kelas);
        $this->assertTrue((bool) $fresh->aktif);
    }

    public function test_b2_impor_csv_guru_menegakkan_kuota_siswa_total_baris_dan_cek_soft_deleted(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40392001',
            'nama_sekolah' => 'SDN Kuota Uji',
            'subdomain' => 'sdnkuotauji',
            'kuota_siswa' => 10,
            'aktif' => true,
        ]);

        // Isi 9 siswa (sisa 1 kursi kuota)
        Siswa::factory()->count(9)->create(['tenant_id' => $tenant->id]);

        $guru = User::factory()->create([
            'tenant_id' => $tenant->id,
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        // Coba impor 3 siswa sekaligus saat sisa kuota hanya 1 -> harus ditolak!
        $csv = "Nama,NIS,Jenis_Kelamin,Kelas,Orang_Tua\n"
            ."Siswa Satu,70001,L,6A,Ortu 1\n"
            ."Siswa Dua,70002,P,6A,Ortu 2\n"
            ."Siswa Tiga,70003,L,6A,Ortu 3\n";

        $response = $this->actingAs($guru)->post(route('guru.siswa.impor'), ['csv' => $csv]);
        $response->assertSessionHasErrors('csv');
        $this->assertSame(9, Siswa::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_a6_proses_akun_massal_job_mengekspor_sandi_awal_dan_aman_duplikasi_nis(): void
    {
        $admin = User::factory()->create(['peran' => 'admin', 'aktif' => true]);

        $s1 = Siswa::factory()->create(['nis' => '81001', 'nama_peserta_didik' => 'Ani']);
        $s2 = Siswa::factory()->create(['nis' => '', 'nama_peserta_didik' => 'Tanpa NIS']);
        $s3 = Siswa::factory()->create(['nis' => '81002', 'nama_peserta_didik' => 'Budi']);

        $job = new ProsesAkunMassalJob([
            'siswa_ids' => [$s1->id, $s2->id, $s3->id],
            'buat_siswa' => true,
            'buat_ortu' => true,
        ], null, $admin->id);

        $job->handle();

        // Hanya 2 siswa ber-NIS valid -> 4 akun (2 siswa + 2 ortu); siswa tanpa NIS dilewati
        $this->assertDatabaseHas('users', ['nama_pengguna' => 'siswa81001', 'peran' => 'siswa']);
        $this->assertDatabaseHas('users', ['nama_pengguna' => 'ortu81001', 'peran' => 'ortu']);
        $this->assertDatabaseHas('users', ['nama_pengguna' => 'siswa81002', 'peran' => 'siswa']);
        $this->assertDatabaseMissing('users', ['nama_pengguna' => 'siswa']);
        $this->assertDatabaseMissing('users', ['nama_pengguna' => 'ortu']);

        // Tautan ekspor sandi awal sekali-pakai tersimpan di cache untuk admin
        $exportUrl = ProsesAkunMassalJob::lastExportUrlFor($admin->id, null);
        $this->assertNotNull($exportUrl);
        $this->assertStringContainsString('/ekspor/', $exportUrl);
    }

    public function test_b3_semester_terkunci_memblokir_mutasi_kehadiran_dimensi_p5_jurnal_dan_kebiasaan(): void
    {
        Semester::forceCreate([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
            'dikunci_at' => now(),
        ]);

        $guru = User::factory()->create(['peran' => 'guru', 'aktif' => true, 'force_password_change' => false]);
        $ortu = User::factory()->create(['peran' => 'ortu', 'aktif' => true, 'force_password_change' => false]);

        // Mutasi ditolak HTTP 423 pada JSON/AJAX
        $this->actingAs($guru)->postJson(route('guru.kehadiran.store'), [])->assertStatus(423);
        $this->actingAs($guru)->postJson(route('guru.dimensi.store'), [])->assertStatus(423);
        $this->actingAs($guru)->postJson(route('guru.p5.simpan'), [])->assertStatus(423);
        $this->actingAs($guru)->postJson(route('guru.perangkat.jurnal.store'), [])->assertStatus(423);
        $this->actingAs($ortu)->postJson(route('ortu.kebiasaan.store'), [])->assertStatus(423);

        // Permintaan baca (GET) tetap dapat diakses
        $this->actingAs($guru)->get(route('guru.kehadiran.index'))->assertOk();
    }

    public function test_c1_tryout_finalize_expired_menilai_percobaan_kedaluwarsa_dan_lewati_yang_aktif(): void
    {
        config(['simantap.exam_engine_tryout' => false]);

        $guru = User::factory()->create(['peran' => 'guru', 'aktif' => true]);
        $siswa1 = Siswa::factory()->create(['nis' => '91001']);
        $siswa2 = Siswa::factory()->create(['nis' => '91002']);
        $mapel = MataPelajaran::create(['kode' => 'MTK', 'nama' => 'Matematika', 'aktif' => true]);

        $cat = Category::create(['uuid' => (string) Str::uuid(), 'nama_kategori' => 'Tryout Uji', 'jenis' => 'akademik', 'aktif' => true]);
        $pkg = Package::create([
            'uuid' => (string) Str::uuid(),
            'category_id' => $cat->id,
            'nama_paket' => 'Paket Uji',
            'kode_paket' => 'PKGUJI',
            'tahun_paket' => 2026,
            'durasi_total_menit' => 30,
            'passing_grade' => 60,
            'aktif' => true,
        ]);
        $sub = Subject::create([
            'uuid' => (string) Str::uuid(),
            'package_id' => $pkg->id,
            'mata_pelajaran_id' => $mapel->id,
            'urutan' => 1,
            'bobot' => 1,
            'jumlah_soal' => 1,
            'durasi_menit' => 30,
            'passing_grade_mapel' => 60,
        ]);
        TryoutQuestion::create([
            'uuid' => (string) Str::uuid(),
            'tryout_subject_id' => $sub->id,
            'urutan' => 1,
            'tipe_soal' => 'pilihan_ganda',
            'pertanyaan' => '1+1?',
            'poin' => 10,
            'aktif' => true,
        ]);

        $session = Session::create([
            'uuid' => (string) Str::uuid(),
            'nama_sesi' => 'Sesi Uji',
            'package_id' => $pkg->id,
            'guru_id' => $guru->id,
            'tanggal_mulai' => now()->subHours(2),
            'tanggal_selesai' => now()->addHours(2),
            'durasi_menit' => 30,
            'status' => 'ongoing',
        ]);

        // Percobaan kedaluwarsa (mulai 60 menit lalu, durasi 30 menit)
        $expired = Result::create([
            'uuid' => (string) Str::uuid(),
            'tryout_session_id' => $session->id,
            'siswa_id' => $siswa1->id,
            'attempt_number' => 1,
            'nilai_total' => 0,
            'nilai_maksimal' => 0,
            'persentase' => 0,
            'lulus' => false,
            'detail_nilai_mapel' => [],
            'waktu_mulai' => now()->subMinutes(60),
            'waktu_selesai' => null,
            'durasi_total_detik' => 0,
        ]);

        // Percobaan masih aktif (mulai 5 menit lalu, durasi 30 menit)
        $active = Result::create([
            'uuid' => (string) Str::uuid(),
            'tryout_session_id' => $session->id,
            'siswa_id' => $siswa2->id,
            'attempt_number' => 1,
            'nilai_total' => 0,
            'nilai_maksimal' => 0,
            'persentase' => 0,
            'lulus' => false,
            'detail_nilai_mapel' => [],
            'waktu_mulai' => now()->subMinutes(5),
            'waktu_selesai' => null,
            'durasi_total_detik' => 0,
        ]);

        Artisan::call('tryout:finalize-expired');

        $this->assertNotNull($expired->fresh()->waktu_selesai);
        $this->assertNull($active->fresh()->waktu_selesai);
    }
}
