<?php

namespace Tests\Feature;

use App\Models\CbtQuestionBank;
use App\Models\CbtTestSession;
use App\Models\Exam\Bank;
use App\Models\Exam\Engine;
use App\Models\Exam\Session as ExamSession;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsoleTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $code, bool $active = true): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '7010'.$code,
            'subdomain' => 'console-'.$code,
            'nama_sekolah' => 'Sekolah '.$code,
            'aktif' => $active,
        ]);
    }

    /** @return array{Rombel, Siswa} */
    private function classroom(Tenant $tenant, string $term): array
    {
        return TenantContext::run($tenant->id, function () use ($tenant, $term): array {
            $teacher = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
            $semester = Semester::create([
                'semester_id' => $term, 'tahun_ajaran' => '2026/2027', 'nama_semester' => 'ganjil',
            ]);
            $class = Rombel::create([
                'semester_id' => $semester->id, 'guru_id' => $teacher->id,
                'dapodik_id' => 'ROMBEL-SAMA', 'nama_rombel' => 'Kelas 1A',
            ]);
            $student = Siswa::factory()->forGuru($teacher)->create([
                'tenant_id' => $tenant->id, 'semester_id' => $semester->id, 'rombel_id' => null,
                'kelas' => 'Kelas 1A', 'rekaman' => ['rombongan_belajar_id' => 'ROMBEL-SAMA'],
            ]);

            return [$class, $student];
        });
    }

    public function test_reconciliation_limits_identical_classes_to_the_selected_school(): void
    {
        $a = $this->school('0001');
        $b = $this->school('0002');
        [$classA, $studentA] = $this->classroom($a, '20261');
        [$classB, $studentB] = $this->classroom($b, '20262');
        $legacy = Siswa::factory()->create([
            'tenant_id' => $a->id, 'guru_id' => $studentA->guru_id, 'semester_id' => $classB->semester_id,
            'rombel_id' => null, 'kelas' => 'Kelas 1A', 'rekaman' => ['rombongan_belajar_id' => 'ROMBEL-SAMA'],
        ]);

        $this->artisan('dapodik:reconcile-rombel')->assertFailed();
        $this->assertNull($studentA->refresh()->rombel_id);
        $this->assertNull($studentB->refresh()->rombel_id);

        $this->artisan('dapodik:reconcile-rombel', ['--tenant' => $a->id])->assertSuccessful();
        $this->assertEquals($classA->id, $studentA->refresh()->rombel_id);
        $this->assertNull($legacy->refresh()->rombel_id);
        $this->assertNull($studentB->refresh()->rombel_id);
        $this->assertNull(TenantContext::id());

        $this->artisan('dapodik:reconcile-rombel', ['--tenant' => $b->id])->assertSuccessful();
        $this->assertEquals($classB->id, $studentB->refresh()->rombel_id);
        $this->assertNull($legacy->refresh()->rombel_id);
    }

    public function test_analysis_hides_other_schools_in_listing_and_both_session_lookups(): void
    {
        $a = $this->school('0001');
        $b = $this->school('0002');
        $teacher = User::factory()->guru()->create(['tenant_id' => $b->id]);
        [$cbt, $exam] = TenantContext::run($b->id, function () use ($teacher): array {
            $bank = CbtQuestionBank::create(['guru_id' => $teacher->id, 'title' => 'Bank', 'subject' => 'IPA']);
            $cbt = CbtTestSession::create([
                'bank_id' => $bank->id, 'guru_id' => $teacher->id, 'title' => 'Ujian B', 'kelas' => '6A',
                'opens_at' => now(), 'closes_at' => now()->addHour(), 'duration_minutes' => 60, 'status' => 'active',
            ]);
            $engine = Engine::firstOrCreate(['kode' => 'cbt'], ['nama' => 'CBT', 'aktif' => true]);
            $examBank = Bank::create([
                'engine_id' => $engine->id, 'guru_id' => $teacher->id, 'nama' => 'Bank B', 'mata_pelajaran' => 'IPA',
            ]);
            $exam = ExamSession::create([
                'bank_id' => $examBank->id, 'guru_id' => $teacher->id, 'nama' => 'Engine B',
                'kelas' => '6A', 'durasi_menit' => 60, 'status' => 'aktif',
            ]);

            return [$cbt, $exam];
        });

        $this->artisan('exam:analisis-butir')->assertFailed();
        $this->artisan('exam:analisis-butir', ['--tenant' => $a->id])->doesntExpectOutputToContain('Ujian B')->assertSuccessful();
        $this->artisan('exam:analisis-butir', ['--tenant' => $b->id])->expectsOutputToContain('Ujian B')->assertSuccessful();
        foreach (['--cbt' => $cbt->id, '--engine' => $exam->id] as $option => $id) {
            $this->artisan('exam:analisis-butir', ['--tenant' => $a->id, $option => $id])
                ->expectsOutput('Sesi tidak ditemukan.')->assertFailed();
        }
        $this->assertNull(TenantContext::id());
    }

    public function test_commands_reject_missing_inactive_and_conflicting_contexts(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $inactive = $this->school('0001', false);
        foreach (['dapodik:reconcile-rombel', 'exam:analisis-butir'] as $command) {
            $this->artisan($command)->assertFailed();
            $this->artisan($command, ['--tenant' => $inactive->id])->assertFailed();
            $this->artisan($command, ['--tenant' => 'invalid'])->assertFailed();
        }

        $active = $this->school('0002');
        TenantContext::run($active->id, function () use ($inactive, $active): void {
            $this->artisan('exam:analisis-butir', ['--tenant' => $inactive->id])->assertFailed();
            $this->assertSame($active->id, TenantContext::id());
        });
    }

    public function test_single_school_without_tenants_still_works(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        $this->artisan('dapodik:reconcile-rombel')->assertSuccessful();
        $this->artisan('exam:analisis-butir')->assertSuccessful();
    }
}
