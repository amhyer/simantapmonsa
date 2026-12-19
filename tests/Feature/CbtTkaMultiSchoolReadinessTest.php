<?php

namespace Tests\Feature;

use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\CbtTestSession;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\Tka\AssessmentItem;
use App\Models\Tka\Dimension;
use App\Models\Tka\EarlyWarning;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CbtTkaMultiSchoolReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $npsn, string $slug, array $features = []): Tenant
    {
        return Tenant::create([
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$slug,
            'slug' => $slug,
            'subdomain' => $slug,
            'aktif' => true,
            'status' => 'active',
            'meta' => $features !== [] ? ['features' => $features] : null,
        ]);
    }

    private function createUser(int $tenantId, string $peran, string $username): User
    {
        return User::create([
            'tenant_id' => $tenantId,
            'nama_lengkap' => ucfirst($peran).' '.$username,
            'nama_pengguna' => $username,
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => $peran,
            'aktif' => true,
            'force_password_change' => false,
            'kelas_mata_pelajaran' => $peran === 'guru' ? '4A' : null,
        ]);
    }

    public function test_statistik_bank_cbt_mengisolasi_tabel_anak_cbt_questions_antar_sekolah(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenantA = $this->createTenant('40340001', 'sdn-cbt-a');
        $tenantB = $this->createTenant('40340002', 'sdn-cbt-b');
        $adminA = $this->createUser($tenantA->id, 'admin', 'admin_cbt_a');

        TenantContext::run($tenantA->id, function () use ($adminA) {
            $bankA = CbtQuestionBank::create([
                'guru_id' => $adminA->id,
                'title' => 'Bank A',
                'subject' => 'Matematika',
            ]);
            CbtQuestion::create([
                'bank_id' => $bankA->id,
                'prompt' => 'Soal A1',
                'options' => ['A' => '1', 'B' => '2'],
                'correct_answer' => 'A',
            ]);
        });

        TenantContext::run($tenantB->id, function () use ($adminA) {
            $bankB = CbtQuestionBank::create([
                'guru_id' => $adminA->id,
                'title' => 'Bank B',
                'subject' => 'Matematika',
            ]);
            for ($i = 1; $i <= 3; $i++) {
                CbtQuestion::create([
                    'bank_id' => $bankB->id,
                    'prompt' => "Soal B{$i}",
                    'options' => ['A' => '1', 'B' => '2'],
                    'correct_answer' => 'A',
                ]);
            }
        });

        $this->actingAs($adminA)
            ->getJson(route('admin.cbt.banks.statistics'))
            ->assertOk()
            ->assertJson([
                'total_banks' => 1,
                'total_questions' => 1,
            ]);
    }

    public function test_dashboard_admin_cbt_hanya_menampilkan_data_sekolah_aktif(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenantA = $this->createTenant('40340008', 'sdn-dashboard-cbt-a');
        $tenantB = $this->createTenant('40340009', 'sdn-dashboard-cbt-b');
        $adminA = $this->createUser($tenantA->id, 'admin', 'admin_dashboard_cbt_a');

        $bankA = TenantContext::run($tenantA->id, fn () => CbtQuestionBank::create([
            'guru_id' => $adminA->id,
            'title' => 'Bank Soal Sekolah A',
            'subject' => 'Matematika',
        ]));
        TenantContext::run($tenantA->id, function () use ($bankA) {
            CbtQuestion::create([
                'bank_id' => $bankA->id,
                'prompt' => 'Soal milik Sekolah A',
                'options' => ['A' => '1', 'B' => '2'],
                'correct_answer' => 'A',
            ]);
            CbtTestSession::create([
                'guru_id' => $bankA->guru_id,
                'bank_id' => $bankA->id,
                'title' => 'Ujian Sekolah A',
                'kelas' => '4A',
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addHour(),
                'duration_minutes' => 30,
                'status' => 'running',
            ]);
        });

        $bankB = TenantContext::run($tenantB->id, fn () => CbtQuestionBank::create([
            'guru_id' => $adminA->id,
            'title' => 'Bank Rahasia Sekolah B',
            'subject' => 'IPA',
        ]));
        TenantContext::run($tenantB->id, function () use ($bankB, $adminA) {
            CbtQuestion::create([
                'bank_id' => $bankB->id,
                'prompt' => 'Soal milik Sekolah B',
                'options' => ['A' => '3', 'B' => '4'],
                'correct_answer' => 'A',
            ]);
            CbtTestSession::create([
                'guru_id' => $adminA->id,
                'bank_id' => $bankB->id,
                'title' => 'Ujian Rahasia Sekolah B',
                'kelas' => '6B',
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addHour(),
                'duration_minutes' => 30,
                'status' => 'running',
            ]);
        });

        $this->actingAs($adminA)
            ->get(route('admin.cbt.dashboard'))
            ->assertOk()
            ->assertSee('Bank Soal Sekolah A')
            ->assertSee('Ujian Sekolah A')
            ->assertSee('1 soal tersusun')
            ->assertDontSee('Bank Rahasia Sekolah B')
            ->assertDontSee('Ujian Rahasia Sekolah B');
    }

    public function test_early_warning_tka_terisolasi_antar_dua_sekolah(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenantA = $this->createTenant('40340003', 'sdn-tka-a');
        $tenantB = $this->createTenant('40340004', 'sdn-tka-b');
        $adminA = $this->createUser($tenantA->id, 'admin', 'admin_tka_a');

        $warningB = TenantContext::run($tenantB->id, function () {
            $semB = Semester::create([
                'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
            ]);
            $siswaB = Siswa::create([
                'semester_id' => $semB->id,
                'nama_peserta_didik' => 'Siswa Rahasia B',
                'nis' => '4001',
                'nisn' => '0044004401',
                'jenis_kelamin' => 'P',
                'kelas' => '4A',
                'aktif' => true,
            ]);
            $dimB = Dimension::create([
                'semester_id' => $semB->id,
                'kode_dimensi' => 'DIM-B1',
                'nama_dimensi' => 'Dimensi B',
                'kategori' => 'mandiri',
                'rubrik_penilaian' => [1 => 'belum', 2 => 'berkembang', 3 => 'baik', 4 => 'sangat baik'],
                'threshold_siap' => 3,
                'aktif' => true,
            ]);

            return EarlyWarning::create([
                'siswa_id' => $siswaB->id,
                'semester_id' => $semB->id,
                'dimension_id' => $dimB->id,
                'tingkat_peringatan' => 'kritis',
                'alasan_peringatan' => 'Perlu pendampingan intensif',
                'rekomendasi_tindakan' => 'Pendampingan intensif',
                'status' => 'pending',
            ]);
        });

        // Admin Sekolah A tidak boleh melihat atau mengubah warning milik Sekolah B
        $this->actingAs($adminA)
            ->get(route('admin.tka.warnings.show', $warningB))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->post(route('admin.tka.warnings.update-status', $warningB), ['status' => 'selesai'])
            ->assertNotFound();
    }

    public function test_flag_fitur_cbt_berlaku_per_sekolah_dengan_env_sebagai_kill_switch(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenantOff = $this->createTenant('40340005', 'sdn-flag-off', ['cbt' => false]);
        $tenantOn = $this->createTenant('40340006', 'sdn-flag-on', ['cbt' => true]);
        $adminOff = $this->createUser($tenantOff->id, 'admin', 'admin_flag_off');
        $adminOn = $this->createUser($tenantOn->id, 'admin', 'admin_flag_on');

        // Sekolah dengan cbt=false ditolak 403, sementara sekolah cbt=true tetap 200
        $this->actingAs($adminOff)
            ->getJson(route('admin.cbt.banks.statistics'))
            ->assertForbidden();

        $this->actingAs($adminOn)
            ->getJson(route('admin.cbt.banks.statistics'))
            ->assertOk();

        // Kill switch global dimatikan -> sesi CBT diblokir 404 untuk semua sekolah
        config(['simantap.cbt_enabled' => false]);
        $this->actingAs($adminOn)
            ->get(route('admin.cbt.sessions.index'))
            ->assertNotFound();
    }

    public function test_tka_assessment_store_ditolak_saat_semester_ditutup(): void
    {
        config(['simantap.cbt_enabled' => true]);

        $tenant = $this->createTenant('40340007', 'sdn-tka-lock');
        $admin = $this->createUser($tenant->id, 'admin', 'admin_tka_lock');
        $guru = $this->createUser($tenant->id, 'guru', 'guru_tka_lock');

        [$semester, $siswa, $item] = TenantContext::run($tenant->id, function () use ($guru) {
            $sem = Semester::create([
                'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
            ]);
            $s = Siswa::create([
                'guru_id' => $guru->id,
                'semester_id' => $sem->id,
                'nama_peserta_didik' => 'Siswa TKA Lock',
                'nis' => '4002',
                'nisn' => '0044004402',
                'jenis_kelamin' => 'L',
                'kelas' => '4A',
                'aktif' => true,
            ]);
            $dim = Dimension::create([
                'semester_id' => $sem->id,
                'kode_dimensi' => 'DIM-L1',
                'nama_dimensi' => 'Bernalar Kritis',
                'kategori' => 'mandiri',
                'rubrik_penilaian' => [1 => 'belum', 2 => 'berkembang', 3 => 'baik', 4 => 'sangat baik'],
                'threshold_siap' => 3,
                'aktif' => true,
            ]);
            $it = AssessmentItem::create([
                'dimension_id' => $dim->id,
                'urutan' => 1,
                'indikator' => 'Analisis masalah sederhana',
                'pertanyaan_penilaian' => 'Mampu menganalisis masalah sederhana?',
                'tipe_jawaban' => 'skala_1_4',
                'bobot_item' => 1,
            ]);

            return [$sem, $s, $it];
        });

        app(SemesterAktifService::class)->close($semester, $admin);

        $this->actingAs($guru)
            ->post(route('tka.assessments.store'), [
                'siswa_id' => $siswa->id,
                'semester_id' => $semester->id,
                'tanggal_penilaian' => '2026-05-01',
                'responses' => [
                    ['assessment_item_id' => $item->id, 'skor' => 3],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseCount('tka_student_assessments', 0);
    }
}
