<?php

namespace Tests\Feature;

use App\Models\DapodikConfig;
use App\Models\JadwalPelajaran;
use App\Models\Kehadiran;
use App\Models\NilaiErapot;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Dapodik\DapodikPushService;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DapodikPushTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_mengakses_status_dapodik_push_tanpa_server_error(): void
    {
        // Rute push memakai middleware EnsureDapodikPushEnabled (default nonaktif).
        config(['dapodik.push_enabled' => true]);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/admin/dapodik/push/status');

        // Regresi bug: DapodikPushController::status() memakai $this->config
        // yang tidak ada sehingga melempar Error (HTTP 500).
        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure([
            'success',
            'data' => ['npsn', 'host', 'port', 'protocol', 'configured'],
        ]);
    }

    public function test_guest_dialihkan_ke_login_saat_akses_push_status(): void
    {
        $this->get('/admin/dapodik/push/status')->assertRedirect(route('login'));
    }

    public function test_non_admin_ditolak_akses_push_status(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)->get('/admin/dapodik/push/status')->assertForbidden();
    }

    public function test_telescope_gate_mengizinkan_admin_terdaftar(): void
    {
        $admin = User::factory()->admin()->create(['nama_pengguna' => 'admin']);

        $this->assertTrue(Gate::forUser($admin)->allows('viewTelescope'));
    }

    public function test_telescope_gate_menolak_admin_tak_terdaftar(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertFalse(Gate::forUser($admin)->allows('viewTelescope'));
    }

    public function test_telescope_gate_menolak_non_admin(): void
    {
        $guru = User::factory()->guru()->create();

        $this->assertFalse(Gate::forUser($guru)->allows('viewTelescope'));
    }

    public function test_push_nilai_rapor_menolak_semester_non_aktif(): void
    {
        $ganjil = Semester::create(['semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil']);
        $genap = Semester::create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap']);
        app(SemesterAktifService::class)->activate($genap);

        $result = app(DapodikPushService::class)->pushNilaiRapor($ganjil->semester_id);

        $this->assertSame(0, $result['berhasil']);
        $this->assertSame(1, $result['gagal']);
        $this->assertStringContainsString('semester aktif', $result['errors'][0]);
    }

    public function test_push_nilai_rapor_hanya_mengirim_semester_aktif_dan_filter_rombel(): void
    {
        DapodikConfig::create([
            'npsn' => '40313912',
            'token' => 'test-token',
            'host' => 'localhost',
            'port' => 5774,
            'protocol' => 'http',
            'aktif' => true,
        ]);

        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response(['success' => true], 200);
        });

        $guru = User::factory()->guru()->create();
        $ganjil = Semester::create(['semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil']);
        $genap = Semester::create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap']);
        app(SemesterAktifService::class)->activate($genap);

        $rombelA = Rombel::create(['dapodik_id' => 'rombel-a-uuid', 'semester_id' => $genap->id, 'nama_rombel' => '4A', 'tingkat' => '4', 'guru_id' => $guru->id]);
        $rombelB = Rombel::create(['dapodik_id' => 'rombel-b-uuid', 'semester_id' => $genap->id, 'nama_rombel' => '4B', 'tingkat' => '4', 'guru_id' => $guru->id]);
        $jadwalA = JadwalPelajaran::create(['dapodik_id' => 'jad-a', 'semester_id' => $genap->id, 'rombel_id' => $rombelA->id, 'guru_id' => $guru->id, 'mata_pelajaran' => 'Matematika', 'kelas' => '4A', 'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '08:00:00']);
        $jadwalB = JadwalPelajaran::create(['dapodik_id' => 'jad-b', 'semester_id' => $genap->id, 'rombel_id' => $rombelB->id, 'guru_id' => $guru->id, 'mata_pelajaran' => 'Matematika', 'kelas' => '4B', 'hari' => 'Senin', 'jam_mulai' => '07:00:00', 'jam_selesai' => '08:00:00']);
        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'dapodik_id' => 'pd-uuid-1',
            'guru_id' => $guru->id,
            'semester_id' => $genap->id,
            'nama_peserta_didik' => 'Siswa Satu',
            'nis' => '1001',
            'nisn' => '0010010011',
            'jenis_kelamin' => 'L',
            'kelas' => '4A',
            'aktif' => true,
        ]);

        // Nilai semester ganjil (tidak boleh ikut terkirim saat push 20252)
        NilaiErapot::create([
            'siswa_id' => $siswa->id, 'guru_id' => $guru->id, 'semester_id' => $ganjil->id,
            'mata_pelajaran' => 'Matematika', 'tahun_ajaran' => '2025/2026', 'semester' => 'Ganjil',
            'kelas' => '4A', 'nilai_akhir' => 70, 'predikat' => 'C',
        ]);
        // Nilai semester genap rombel A & B
        NilaiErapot::create([
            'siswa_id' => $siswa->id, 'guru_id' => $guru->id, 'semester_id' => $genap->id,
            'jadwal_pelajaran_id' => $jadwalA->id, 'mata_pelajaran' => 'Matematika',
            'tahun_ajaran' => '2025/2026', 'semester' => 'Genap', 'kelas' => '4A', 'nilai_akhir' => 90, 'predikat' => 'A',
        ]);
        NilaiErapot::create([
            'siswa_id' => $siswa->id, 'guru_id' => $guru->id, 'semester_id' => $genap->id,
            'jadwal_pelajaran_id' => $jadwalB->id, 'mata_pelajaran' => 'IPAS',
            'tahun_ajaran' => '2025/2026', 'semester' => 'Genap', 'kelas' => '4B', 'nilai_akhir' => 85, 'predikat' => 'B',
        ]);

        $res = app(DapodikPushService::class)->pushNilaiRapor('20252', $rombelA->id);

        $this->assertSame(1, $res['berhasil']);
        $this->assertSame(0, $res['gagal']);
        $this->assertCount(1, $sent);
        $this->assertSame('20252', $sent[0]['semester_id']);
        $this->assertSame('rombel-a-uuid', $sent[0]['rombongan_belajar_id']);
        $this->assertSame('Matematika', $sent[0]['mata_pelajaran']);
    }

    public function test_push_kehadiran_hanya_mengirim_rentang_tanggal_semester_aktif(): void
    {
        DapodikConfig::create([
            'npsn' => '40313912',
            'token' => 'test-token',
            'host' => 'localhost',
            'port' => 5774,
            'protocol' => 'http',
            'aktif' => true,
        ]);

        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response(['success' => true], 200);
        });

        $guru = User::factory()->guru()->create();
        $genap = Semester::create(['semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap']);
        app(SemesterAktifService::class)->activate($genap);

        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'dapodik_id' => 'pd-uuid-2',
            'guru_id' => $guru->id,
            'semester_id' => $genap->id,
            'nama_peserta_didik' => 'Siswa Dua',
            'nis' => '1002',
            'nisn' => '0010010012',
            'jenis_kelamin' => 'P',
            'kelas' => '4A',
            'aktif' => true,
        ]);

        Kehadiran::create(['guru_id' => $guru->id, 'siswa_id' => $siswa->id, 'tanggal' => '2025-10-10', 'status' => 'S']);
        Kehadiran::create(['guru_id' => $guru->id, 'siswa_id' => $siswa->id, 'tanggal' => '2026-02-10', 'status' => 'I']);

        $res = app(DapodikPushService::class)->pushKehadiran('20252');

        $this->assertSame(1, $res['berhasil']);
        $this->assertCount(1, $sent);
        $this->assertSame('2026-02-10', $sent[0]['tanggal']);
    }
}
