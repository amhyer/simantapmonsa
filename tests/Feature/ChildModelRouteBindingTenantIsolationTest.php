<?php

namespace Tests\Feature;

use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\Tka\Dimension;
use App\Models\Tka\EarlyWarning;
use App\Models\Tka\ParentReport;
use App\Models\Tka\StudentAssessment;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class ChildModelRouteBindingTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    private array $previousCbtFlag = [];

    protected function setUp(): void
    {
        $this->previousCbtFlag = [
            getenv('SIMANTAP_CBT_ENABLED'),
            $_ENV['SIMANTAP_CBT_ENABLED'] ?? null,
            $_SERVER['SIMANTAP_CBT_ENABLED'] ?? null,
        ];
        putenv('SIMANTAP_CBT_ENABLED=true');
        $_ENV['SIMANTAP_CBT_ENABLED'] = $_SERVER['SIMANTAP_CBT_ENABLED'] = 'true';
        Env::enablePutenv();

        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();

        [$env, $arrayEnv, $server] = $this->previousCbtFlag;
        $env === false ? putenv('SIMANTAP_CBT_ENABLED') : putenv('SIMANTAP_CBT_ENABLED='.$env);
        if ($arrayEnv === null) {
            unset($_ENV['SIMANTAP_CBT_ENABLED']);
        } else {
            $_ENV['SIMANTAP_CBT_ENABLED'] = $arrayEnv;
        }
        if ($server === null) {
            unset($_SERVER['SIMANTAP_CBT_ENABLED']);
        } else {
            $_SERVER['SIMANTAP_CBT_ENABLED'] = $server;
        }
        Env::enablePutenv();
    }

    /**
     * 3a: Admin\Tka\TkaAdminController::showWarning & updateWarningStatus menolak warning milik Tenant B (404/403) dan status B tidak berubah.
     */
    public function test_3a_tka_admin_warning_route_binding_menolak_warning_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        $dimB = Dimension::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'uuid' => (string) Str::uuid(),
            'semester_id' => $this->tenantB['semester']->id,
            'kode_dimensi' => 'DIM-B-01',
            'nama_dimensi' => 'Dimensi Rahasia B',
            'kategori' => 'kognitif',
            'bobot' => 1.0,
            'rubrik_penilaian' => [],
            'threshold_siap' => 70,
            'aktif' => true,
        ]);
        $warningB = EarlyWarning::create([
            'uuid' => (string) Str::uuid(),
            'siswa_id' => $this->tenantB['siswa']->id,
            'semester_id' => $this->tenantB['semester']->id,
            'dimension_id' => $dimB->id,
            'tingkat_peringatan' => 'tinggi',
            'alasan_peringatan' => 'Alasan Rahasia Tenant B',
            'rekomendasi_tindakan' => 'Tindakan Rahasia Tenant B',
            'status' => 'pending',
        ]);
        TenantContext::clear();

        $showResp = $this->actingAs($this->tenantA['admin'])
            ->get(route('admin.tka.warnings.show', $warningB->id));
        $this->assertContains($showResp->status(), [403, 404], "showWarning mengembalikan {$showResp->status()}");
        $this->assertStringNotContainsString('Alasan Rahasia Tenant B', (string) $showResp->getContent());

        $updateResp = $this->actingAs($this->tenantA['admin'])
            ->post(route('admin.tka.warnings.update-status', $warningB->id), [
                'status' => 'selesai',
            ]);
        $this->assertContains($updateResp->status(), [403, 404], "updateWarningStatus mengembalikan {$updateResp->status()}");

        $warningBFresh = EarlyWarning::find($warningB->id);
        $this->assertSame('pending', $warningBFresh->status);
    }

    /**
     * 3b: Tka\TkaParentController::show menolak ParentReport milik Tenant B dan konten tidak bocor.
     */
    public function test_3b_tka_parent_report_route_binding_menolak_report_tenant_b(): void
    {
        TenantContext::set($this->tenantA['tenant']->id);
        $ortuA = User::factory()->ortu()->create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'nama_pengguna' => 'ortu_rb_a',
            'email' => 'ortu.rb.a@example.test',
            'terhubung_dengan' => [$this->tenantA['siswa']->id],
        ]);

        TenantContext::set($this->tenantB['tenant']->id);
        $ortuB = User::factory()->ortu()->create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'nama_pengguna' => 'ortu_rb_b',
            'email' => 'ortu.rb.b@example.test',
            'terhubung_dengan' => [$this->tenantB['siswa']->id],
        ]);
        $assessmentB = StudentAssessment::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'siswa_id' => $this->tenantB['siswa']->id,
            'semester_id' => $this->tenantB['semester']->id,
            'guru_id' => $this->tenantB['guru']->id,
            'tanggal_penilaian' => now()->toDateString(),
            'total_score' => 80,
            'max_score' => 100,
            'persentase' => 80,
            'status_kesiapan' => 'siap',
            'skor_per_dimensi' => [],
        ]);
        $reportB = ParentReport::create([
            'uuid' => (string) Str::uuid(),
            'assessment_id' => $assessmentB->id,
            'siswa_id' => $this->tenantB['siswa']->id,
            'ortu_user_id' => $ortuB->id,
            'dibaca_oleh_ortu' => false,
            'rekomendasi_rumah' => 'Rekomendasi Rumah Rahasia Tenant B',
            'aktivitas_suggested' => ['Latihan Rahasia B'],
        ]);
        TenantContext::clear();

        $resp = $this->actingAs($ortuA)
            ->get(route('tka.parent.show', $reportB->id));

        $this->assertContains($resp->status(), [403, 404], "TkaParentController::show mengembalikan {$resp->status()}");
        $this->assertStringNotContainsString('Rekomendasi Rumah Rahasia Tenant B', (string) $resp->getContent());
        $this->assertFalse((bool) ParentReport::find($reportB->id)->dibaca_oleh_ortu);
    }

    /**
     * 3c: Cbt\CbtQuestionController::update & destroy menolak pertanyaan milik Tenant B tanpa 500, tanpa mengubah/menghapus data B, dan tanpa membocorkan nama/data B.
     */
    public function test_3c_cbt_question_route_binding_menolak_update_dan_destroy_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        $bankB = CbtQuestionBank::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => $this->tenantB['guru']->id,
            'title' => 'Bank Soal Rahasia B',
            'subject' => 'Matematika',
        ]);
        $questionB = $bankB->questions()->create([
            'prompt' => 'Pertanyaan CBT Rahasia Tenant B',
            'options' => ['A' => 'Satu', 'B' => 'Dua', 'C' => 'Tiga', 'D' => 'Empat'],
            'correct_answer' => 'A',
        ]);
        TenantContext::clear();

        $updateResp = $this->actingAs($this->tenantA['guru'])
            ->put(route('cbt.questions.update', $questionB->id), [
                'prompt' => 'Pertanyaan Dibajak A',
                'options' => ['A' => 'X', 'B' => 'Y', 'C' => 'Z', 'D' => 'W'],
                'correct_answer' => 'B',
            ]);

        $this->assertContains(
            $updateResp->status(),
            [403, 404],
            "CbtQuestionController::update mengembalikan {$updateResp->status()} (bukan 403/404)."
        );
        $this->assertStringNotContainsString('Pertanyaan CBT Rahasia Tenant B', (string) $updateResp->getContent());
        $this->assertStringNotContainsString('Bank Soal Rahasia B', (string) $updateResp->getContent());

        $destroyResp = $this->actingAs($this->tenantA['guru'])
            ->delete(route('cbt.questions.destroy', $questionB->id));

        $this->assertContains(
            $destroyResp->status(),
            [403, 404],
            "CbtQuestionController::destroy mengembalikan {$destroyResp->status()} (bukan 403/404)."
        );
        $this->assertStringNotContainsString('Pertanyaan CBT Rahasia Tenant B', (string) $destroyResp->getContent());

        $freshQ = CbtQuestion::find($questionB->id);
        $this->assertNotNull($freshQ, 'Pertanyaan Tenant B terhapus oleh Guru Tenant A!');
        $this->assertSame('Pertanyaan CBT Rahasia Tenant B', $freshQ->prompt);
    }
}
