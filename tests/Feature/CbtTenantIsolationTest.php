<?php

namespace Tests\Feature;

use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\CbtExamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class CbtTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    private array $previousCbtFlag = [];

    private CbtQuestionBank $bankA;

    private CbtQuestionBank $bankB;

    private CbtTestSession $sessionA;

    private CbtTestSession $sessionB;

    private CbtResult $resultB;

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

        [$this->bankA, $this->sessionA] = $this->createCbtForTenant($this->tenantA, 'A');
        [$this->bankB, $this->sessionB, $this->resultB] = $this->createCbtForTenant($this->tenantB, 'B', true);
        TenantContext::clear();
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
     * @param  array<string, mixed>  $fixture
     * @return array{0: CbtQuestionBank, 1: CbtTestSession, 2: ?CbtResult}
     */
    private function createCbtForTenant(array $fixture, string $label, bool $startAttempt = false): array
    {
        TenantContext::set($fixture['tenant']->id);

        $bank = CbtQuestionBank::create([
            'tenant_id' => $fixture['tenant']->id,
            'guru_id' => $fixture['guru']->id,
            'title' => "Bank CBT Rahasia {$label}",
            'subject' => "Matematika {$label}",
        ]);

        $bank->questions()->create([
            'prompt' => "Soal CBT {$label}: 2 + 2 = ?",
            'options' => ['A' => '4', 'B' => '5', 'C' => '6', 'D' => '7'],
            'correct_answer' => 'A',
        ]);

        $session = CbtTestSession::create([
            'tenant_id' => $fixture['tenant']->id,
            'guru_id' => $fixture['guru']->id,
            'bank_id' => $bank->id,
            'title' => "Ujian CBT Rahasia {$label}",
            'kelas' => '6A',
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHours(2),
            'duration_minutes' => 60,
        ]);

        $service = app(CbtExamService::class);
        $service->publish($session);
        $service->open($session);

        $result = null;
        if ($startAttempt) {
            $result = $service->begin($session->fresh(), $fixture['siswa'], $fixture['siswaAccount']->id);
        }

        return [$bank, $session->fresh(), $result];
    }

    public function test_guru_tenant_a_tidak_melihat_atau_mengubah_bank_dan_sesi_cbt_tenant_b(): void
    {
        $guruA = $this->tenantA['guru'];

        $this->actingAs($guruA)
            ->get(route('cbt.question-banks.index'))
            ->assertOk()
            ->assertSee('Bank CBT Rahasia A')
            ->assertDontSee('Bank CBT Rahasia B');

        $this->actingAs($guruA)
            ->get(route('cbt.sessions.index'))
            ->assertOk()
            ->assertSee('Ujian CBT Rahasia A')
            ->assertDontSee('Ujian CBT Rahasia B');

        $this->actingAs($guruA)
            ->get(route('cbt.question-banks.show', $this->bankB->id))
            ->assertNotFound();

        $this->actingAs($guruA)
            ->put(route('cbt.question-banks.update', $this->bankB->id), [
                'title' => 'Bank Dibajak A',
                'subject' => 'Hacked',
            ])
            ->assertNotFound();

        $this->actingAs($guruA)
            ->get(route('cbt.sessions.show', $this->sessionB->id))
            ->assertNotFound();

        $this->actingAs($guruA)
            ->get(route('cbt.sessions.monitoring', $this->sessionB->id))
            ->assertNotFound();

        $this->actingAs($guruA)
            ->post(route('cbt.sessions.complete', $this->sessionB->id))
            ->assertNotFound();

        $bankBFresh = CbtQuestionBank::withoutGlobalScopes()->find($this->bankB->id);
        $sessionBFresh = CbtTestSession::withoutGlobalScopes()->find($this->sessionB->id);
        $this->assertSame('Bank CBT Rahasia B', $bankBFresh->title);
        $this->assertSame('running', $sessionBFresh->status);
    }

    public function test_siswa_tenant_a_tidak_melihat_atau_mengakses_sesi_jawaban_dan_hasil_cbt_tenant_b(): void
    {
        $siswaA = $this->tenantA['siswaAccount'];

        $this->actingAs($siswaA)
            ->get(route('cbt.student.index'))
            ->assertOk()
            ->assertSee('Ujian CBT Rahasia A')
            ->assertDontSee('Ujian CBT Rahasia B');

        $this->actingAs($siswaA)
            ->get(route('cbt.student.start', $this->sessionB->id))
            ->assertNotFound();

        $this->actingAs($siswaA)
            ->post(route('cbt.student.begin', $this->sessionB->id))
            ->assertNotFound();

        $questionIdB = $this->sessionB->snapshot_questions[0]['id'] ?? 1;

        $this->actingAs($siswaA)
            ->postJson(route('cbt.student.answer', $this->resultB->id), [
                'question_id' => $questionIdB,
                'answer' => 'A',
            ])
            ->assertNotFound();

        $this->actingAs($siswaA)
            ->post(route('cbt.student.submit', $this->resultB->id))
            ->assertNotFound();

        $this->actingAs($siswaA)
            ->get(route('cbt.student.result', $this->resultB->id))
            ->assertNotFound();

        $resultBFresh = CbtResult::withoutGlobalScopes()->find($this->resultB->id);
        $this->assertNull($resultBFresh->submitted_at);
        $this->assertEmpty($resultBFresh->answers ?? []);
    }
}
