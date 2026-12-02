<?php

namespace Tests\Feature;

use App\Jobs\GenerateKartuMassalPdfJob;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Presensi\CetakKartuMassalBatchStore;
use App\Services\Presensi\IdentityCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CetakKartuMassalQueueTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(string $username = 'admin_kartu'): User
    {
        return User::factory()->create([
            'nama_pengguna' => $username,
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
    }

    public function test_get_cetak_massal_is_read_only_without_side_effects(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = $this->createAdmin();
        $siswa = Siswa::create([
            'nis' => '9911001',
            'nama_peserta_didik' => 'Siswa Tanpa QR',
            'jenis_kelamin' => 'L',
            'kelas' => '5A',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.presensi.kartu.siswa.cetak-massal'))
            ->assertOk()
            ->assertSee('Siswa Tanpa QR');

        $siswa->refresh();
        $this->assertNull($siswa->qr_token_hash, 'GET pratinjau tidak boleh menerbitkan QR secara lazy.');
        $this->assertNull($siswa->printed_at, 'GET pratinjau tidak boleh mengubah printed_at.');
    }

    public function test_post_antre_generates_pdf_marks_printed_and_allows_download(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = $this->createAdmin();
        $semester = Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);
        $rombel = Rombel::create([
            'dapodik_id' => 'rombel-6a-test',
            'semester_id' => $semester->id,
            'nama_rombel' => '6A',
            'tingkat' => '6',
        ]);

        $siswaA = Siswa::create([
            'nis' => '9922001',
            'nama_peserta_didik' => 'Ayu Lestari',
            'jenis_kelamin' => 'P',
            'kelas' => '6A',
            'rombel_id' => $rombel->id,
            'aktif' => true,
        ]);
        $siswaB = Siswa::create([
            'nis' => '9922002',
            'nama_peserta_didik' => 'Budi Santoso',
            'jenis_kelamin' => 'L',
            'kelas' => '6B',
            'aktif' => true,
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('admin.presensi.kartu.cetak-massal.antre'), [
                'jenis' => 'siswa',
                'rombel_id' => $rombel->id,
                'sisi' => 'depan',
            ])
            ->assertStatus(202)
            ->assertJsonPath('success', true);

        $batchId = (string) $res->json('batch.batch_id');
        $this->assertNotEmpty($batchId);

        $statusRes = $this->actingAs($admin)
            ->getJson(route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]))
            ->assertOk()
            ->assertJsonPath('batch.status', 'selesai')
            ->assertJsonPath('batch.total', 1)
            ->assertJsonPath('batch.diproses', 1)
            ->assertJsonPath('batch.persen', 100);

        $downloadUrl = (string) $statusRes->json('batch.download_url');
        $this->assertNotEmpty($downloadUrl);

        // Hanya siswa di rombel terpilih yang ditandai tercetak setelah PDF selesai.
        $siswaA->refresh();
        $siswaB->refresh();
        $this->assertNotNull($siswaA->qr_token_hash);
        $this->assertNotNull($siswaA->printed_at);
        $this->assertSame(1, (int) $siswaA->printed_version);
        $this->assertNull($siswaB->printed_at);

        $downloadRes = $this->actingAs($admin)->get($downloadUrl)->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $downloadRes->headers->get('content-type'));

        $store = app(CetakKartuMassalBatchStore::class);
        $savedState = $store->get($batchId, null);
        $this->assertNotNull($savedState);
        $this->assertTrue(Storage::disk('local')->exists((string) $savedState['file_path']));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('local')->get((string) $savedState['file_path']));
    }

    public function test_cancelled_batch_does_not_generate_pdf_or_mark_printed(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Queue::fake();

        $admin = $this->createAdmin();
        $siswa = Siswa::create([
            'nis' => '9933001',
            'nama_peserta_didik' => 'Citra Kirana',
            'jenis_kelamin' => 'P',
            'kelas' => '4A',
            'aktif' => true,
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('admin.presensi.kartu.cetak-massal.antre'), [
                'jenis' => 'siswa',
                'sisi' => 'depan',
            ])
            ->assertStatus(202);

        $batchId = (string) $res->json('batch.batch_id');

        Queue::assertPushed(GenerateKartuMassalPdfJob::class, function (GenerateKartuMassalPdfJob $job) use ($batchId) {
            return $job->batchId === $batchId;
        });

        // Batalkan sebelum worker mengeksekusi job
        $this->actingAs($admin)
            ->postJson(route('admin.presensi.kartu.cetak-massal.batal', ['batchId' => $batchId]))
            ->assertOk()
            ->assertJsonPath('batch.status', 'dibatalkan');

        // Jalankan job secara manual — harus berhenti bersih tanpa mengubah printed_at
        $job = new GenerateKartuMassalPdfJob($batchId, null, (int) $admin->id, 'siswa', null, null, 'depan', true);
        $job->handle(app(IdentityCardService::class), app(CetakKartuMassalBatchStore::class));

        $siswa->refresh();
        $this->assertNull($siswa->printed_at);

        $this->actingAs($admin)
            ->get(route('admin.presensi.kartu.cetak-massal.unduh', ['batchId' => $batchId]))
            ->assertStatus(409);
    }

    public function test_other_admin_cannot_access_another_admins_batch(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $adminA = $this->createAdmin('admin_a');
        $adminB = $this->createAdmin('admin_b');

        Siswa::create([
            'nis' => '9944001',
            'nama_peserta_didik' => 'Dodi Pratama',
            'jenis_kelamin' => 'L',
            'kelas' => '3A',
            'aktif' => true,
        ]);

        $res = $this->actingAs($adminA)
            ->postJson(route('admin.presensi.kartu.cetak-massal.antre'), [
                'jenis' => 'siswa',
            ])
            ->assertStatus(202);

        $batchId = (string) $res->json('batch.batch_id');

        $this->actingAs($adminB)
            ->getJson(route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]))
            ->assertForbidden();

        $this->actingAs($adminB)
            ->postJson(route('admin.presensi.kartu.cetak-massal.batal', ['batchId' => $batchId]))
            ->assertForbidden();

        $this->actingAs($adminB)
            ->get(route('admin.presensi.kartu.cetak-massal.unduh', ['batchId' => $batchId]))
            ->assertForbidden();
    }

    public function test_post_antre_works_for_pegawai_with_peran_filter(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = $this->createAdmin();
        $guru = User::factory()->create([
            'nama_pengguna' => 'guru_kartu_1',
            'nama_lengkap' => 'Ibu Sari',
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);
        $tendik = User::factory()->create([
            'nama_pengguna' => 'tendik_kartu_1',
            'nama_lengkap' => 'Pak Hendra',
            'peran' => 'tendik',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $res = $this->actingAs($admin)
            ->postJson(route('admin.presensi.kartu.cetak-massal.antre'), [
                'jenis' => 'pegawai',
                'peran' => 'guru',
                'sisi' => 'bolak-balik',
            ])
            ->assertStatus(202);

        $batchId = (string) $res->json('batch.batch_id');

        $this->actingAs($admin)
            ->getJson(route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]))
            ->assertOk()
            ->assertJsonPath('batch.status', 'selesai')
            ->assertJsonPath('batch.total', 1)
            ->assertJsonPath('batch.diproses', 1);

        $this->assertNotNull($guru->fresh()->printed_at);
        $this->assertNull($tendik->fresh()->printed_at);
    }
}
