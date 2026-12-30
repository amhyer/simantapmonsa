<?php

namespace Tests\Feature;

use App\Jobs\DapodikAutoSyncJob;
use App\Jobs\ExportBackupJob;
use App\Jobs\ImportDapodikJob;
use App\Jobs\ProsesAkunMassalJob;
use App\Jobs\TarikKaryawanMesinJob;
use App\Jobs\TarikPresensiRentangJob;
use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\MataPelajaran;
use App\Models\PresensiPegawai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tryout\Category;
use App\Models\Tryout\Package;
use App\Models\Tryout\Subject;
use App\Models\Tryout\TryoutQuestion;
use App\Models\Tryout\TryoutQuestionOption;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\BackupStreamWriter;
use App\Services\BackupRestoreService;
use App\Services\Elearning\SiswaMateriVisibilityService;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\PembelajaranMendalam\PembelajaranContextService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditTahap1P0FixTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_a2_export_backup_job_mengimplementasikan_should_queue_dan_should_be_unique(): void
    {
        $job = new ExportBackupJob;

        $this->assertInstanceOf(ShouldQueue::class, $job);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame(1, $job->tries);
    }

    public function test_a3_konfigurasi_queue_produksi_dan_tries_job_valid(): void
    {
        $envProd = (string) file_get_contents(base_path('.env.production.example'));

        $this->assertMatchesRegularExpression('/^QUEUE_FAILED_DRIVER=database-uuids$/m', $envProd);
        $this->assertMatchesRegularExpression('/^DB_QUEUE_RETRY_AFTER=(\d+)$/m', $envProd);

        preg_match('/^DB_QUEUE_RETRY_AFTER=(\d+)$/m', $envProd, $matches);
        $retryAfter = (int) ($matches[1] ?? 0);
        $this->assertGreaterThan((new DapodikAutoSyncJob)->timeout, $retryAfter);

        $this->assertSame(1, (new ImportDapodikJob([]))->tries);
        $this->assertSame(1, (new ProsesAkunMassalJob([]))->tries);
        $this->assertSame(3, (new TarikKaryawanMesinJob(null))->tries);
        $this->assertSame(3, (new TarikPresensiRentangJob(null, '2026-01-01', '2026-01-02'))->tries);
    }

    public function test_a4_semester_aktif_dan_resolve_siswa_for_user_dan_ringkasan_mesin_pull_bekerja(): void
    {
        Semester::create([
            'semester_id' => '20262',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'genap',
            'aktif' => true,
        ]);

        $ctx = app(PembelajaranContextService::class);
        $this->assertSame(2, $ctx->semesterAktif());

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40390001',
            'nama_sekolah' => 'SDN Uji A',
            'subdomain' => 'sdnujia',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40390002',
            'nama_sekolah' => 'SDN Uji B',
            'subdomain' => 'sdnujib',
            'aktif' => true,
        ]);

        $siswaA = Siswa::factory()->create([
            'tenant_id' => $tenantA->id,
            'nis' => '10001',
            'aktif' => true,
        ]);
        $userSiswaA = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'peran' => 'siswa',
            'nama_pengguna' => 'siswa10001',
            'terhubung_dengan' => [$siswaA->id],
            'aktif' => true,
        ]);

        $visibility = app(SiswaMateriVisibilityService::class);
        $this->assertSame($siswaA->id, $visibility->resolveSiswaForUser($userSiswaA, $tenantA->id)?->id);
        $this->assertNull($visibility->resolveSiswaForUser($userSiswaA, $tenantB->id));

        // Pastikan ringkasanMesin?pull=1 tidak memicu undefined method saveNoLog()
        $admin = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
        $guru = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'peran' => 'guru',
            'aktif' => true,
        ]);

        $record = PresensiPegawai::forceCreate([
            'tenant_id' => $tenantA->id,
            'user_id' => $guru->id,
            'tanggal' => '2026-12-10',
            'status' => 'alpa',
            'metode' => 'mesin',
            'waktu_masuk' => '2026-12-10 07:10:00',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.presensi.mesin.ringkasan'), [
            'tanggal' => '2026-12-10',
            'pull' => 1,
        ]);

        $response->assertOk();
        $this->assertSame('hadir', $record->fresh()->status);
    }

    public function test_b4_dapodik_push_nonaktif_secara_default(): void
    {
        $this->assertFalse((bool) config('dapodik.push_enabled'));
        $this->assertFalse(SchoolDataAvailabilityService::canShowAdminRoute('admin.dapodik.push.index'));

        $admin = User::factory()->create([
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $this->actingAs($admin)->get(route('admin.dapodik.push.index'))->assertNotFound();
        $this->actingAs($admin)->post(route('admin.dapodik.push.sekolah'))->assertNotFound();

        config(['dapodik.push_enabled' => true]);
        $this->assertTrue(SchoolDataAvailabilityService::canShowAdminRoute('admin.dapodik.push.index'));
    }

    public function test_a5_restore_tidak_crash_saat_baris_soft_deleted_sudah_ada(): void
    {
        $siswa = Siswa::factory()->create([
            'nama_peserta_didik' => 'Siswa Terhapus',
            'nis' => '88801',
        ]);
        $id = $siswa->id;
        $uuid = $siswa->uuid;
        $siswa->delete();

        $this->assertSoftDeleted('siswa', ['id' => $id]);

        $service = app(BackupRestoreService::class);
        $restored = $service->restoreRecord('siswa', [
            'id' => $id,
            'uuid' => $uuid,
            'nama_peserta_didik' => 'Siswa Dipulihkan',
            'nis' => '88801',
            'deleted_at' => null,
        ]);

        $this->assertTrue($restored);
        $this->assertDatabaseHas('siswa', [
            'id' => $id,
            'nama_peserta_didik' => 'Siswa Dipulihkan',
            'deleted_at' => null,
        ]);
    }

    public function test_a1_backup_dan_restore_per_tenant_mencakup_tabel_anak_dan_isolasi_lintas_sekolah(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40391001',
            'nama_sekolah' => 'SDN Backup A',
            'subdomain' => 'sdnbackupa',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40391002',
            'nama_sekolah' => 'SDN Backup B',
            'subdomain' => 'sdnbackupb',
            'aktif' => true,
        ]);

        $guruA = User::factory()->create(['tenant_id' => $tenantA->id, 'peran' => 'guru']);
        $guruB = User::factory()->create(['tenant_id' => $tenantB->id, 'peran' => 'guru']);

        // CBT bank + question
        $bankA = TenantContext::run($tenantA->id, fn () => CbtQuestionBank::create(['title' => 'Bank A', 'subject' => 'Matematika', 'guru_id' => $guruA->id]));
        $bankB = TenantContext::run($tenantB->id, fn () => CbtQuestionBank::create(['title' => 'Bank B', 'subject' => 'Matematika', 'guru_id' => $guruB->id]));
        $qA = CbtQuestion::create(['bank_id' => $bankA->id, 'prompt' => 'Soal A', 'options' => ['A', 'B'], 'correct_answer' => 'A']);
        $qB = CbtQuestion::create(['bank_id' => $bankB->id, 'prompt' => 'Soal B', 'options' => ['A', 'B'], 'correct_answer' => 'B']);

        // Tryout category + package + subject + question + option
        $mapelA = MataPelajaran::create(['tenant_id' => $tenantA->id, 'kode' => 'MTKA', 'nama' => 'Matematika A', 'aktif' => true]);
        $mapelB = MataPelajaran::create(['tenant_id' => $tenantB->id, 'kode' => 'MTKB', 'nama' => 'Matematika B', 'aktif' => true]);
        $catA = Category::create(['uuid' => (string) Str::uuid(), 'nama_kategori' => 'Kat A', 'jenis' => 'akademik', 'aktif' => true]);
        $catB = Category::create(['uuid' => (string) Str::uuid(), 'nama_kategori' => 'Kat B', 'jenis' => 'akademik', 'aktif' => true]);
        $pkgA = Package::create(['tenant_id' => $tenantA->id, 'category_id' => $catA->id, 'uuid' => (string) Str::uuid(), 'nama_paket' => 'Pkg A', 'kode_paket' => 'PKGA', 'tahun_paket' => 2026, 'durasi_total_menit' => 60, 'aktif' => true]);
        $pkgB = Package::create(['tenant_id' => $tenantB->id, 'category_id' => $catB->id, 'uuid' => (string) Str::uuid(), 'nama_paket' => 'Pkg B', 'kode_paket' => 'PKGB', 'tahun_paket' => 2026, 'durasi_total_menit' => 60, 'aktif' => true]);
        $subA = Subject::create(['uuid' => (string) Str::uuid(), 'package_id' => $pkgA->id, 'mata_pelajaran_id' => $mapelA->id, 'urutan' => 1, 'bobot' => 1, 'jumlah_soal' => 1, 'durasi_menit' => 30]);
        $subB = Subject::create(['uuid' => (string) Str::uuid(), 'package_id' => $pkgB->id, 'mata_pelajaran_id' => $mapelB->id, 'urutan' => 1, 'bobot' => 1, 'jumlah_soal' => 1, 'durasi_menit' => 30]);
        $tqA = TryoutQuestion::create(['uuid' => (string) Str::uuid(), 'tryout_subject_id' => $subA->id, 'urutan' => 1, 'tipe_soal' => 'pilihan_ganda', 'pertanyaan' => 'TQ A', 'poin' => 1, 'aktif' => true]);
        $tqB = TryoutQuestion::create(['uuid' => (string) Str::uuid(), 'tryout_subject_id' => $subB->id, 'urutan' => 1, 'tipe_soal' => 'pilihan_ganda', 'pertanyaan' => 'TQ B', 'poin' => 1, 'aktif' => true]);
        $optA = TryoutQuestionOption::create(['question_id' => $tqA->id, 'huruf' => 'A', 'isi_opsi' => 'Opsi A', 'adalah_benar' => true, 'urutan' => 1]);
        $optB = TryoutQuestionOption::create(['question_id' => $tqB->id, 'huruf' => 'A', 'isi_opsi' => 'Opsi B', 'adalah_benar' => true, 'urutan' => 1]);

        // P5 projek (koordinator_id)
        $p5AId = DB::table('p5_projek')->insertGetId([
            'nama' => 'Projek A',
            'tema' => 'Gaya Hidup Berkelanjutan',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-10-01',
            'kelas' => '6A',
            'koordinator_id' => $guruA->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $p5BId = DB::table('p5_projek')->insertGetId([
            'nama' => 'Projek B',
            'tema' => 'Kearifan Lokal',
            'tanggal_mulai' => '2026-08-01',
            'tanggal_selesai' => '2026-10-01',
            'kelas' => '6B',
            'koordinator_id' => $guruB->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stream = fopen('php://temp', 'w+b');
        $this->assertNotFalse($stream);

        $writer = app(BackupStreamWriter::class);
        $writer->writeTo($stream, $tenantA->id);
        rewind($stream);
        $decoded = json_decode((string) stream_get_contents($stream), true, 512, JSON_THROW_ON_ERROR);
        fclose($stream);

        // Semua tabel anak milik Tenant A terekspor, dan 0 milik Tenant B
        $this->assertSame([$qA->id], array_column($decoded['cbt_questions'], 'id'));
        $this->assertSame([$catA->id], array_column($decoded['tryout_categories'], 'id'));
        $this->assertSame([$subA->id], array_column($decoded['tryout_subjects'], 'id'));
        $this->assertSame([$tqA->id], array_column($decoded['tryout_questions'], 'id'));
        $this->assertSame([$optA->id], array_column($decoded['tryout_question_options'], 'id'));
        $this->assertSame([$p5AId], array_column($decoded['p5_projek'], 'id'));

        // Pastikan restore tabel anak milik Tenant B ke Tenant A ditolak
        $restore = app(BackupRestoreService::class);
        $this->expectException(\UnexpectedValueException::class);
        $restore->restoreRecord('cbt_questions', [
            'id' => $qB->id,
            'bank_id' => $bankB->id,
            'prompt' => 'Cross Tenant',
            'options' => json_encode(['A', 'B']),
            'correct_answer' => 'A',
        ], $tenantA->id);
    }
}
