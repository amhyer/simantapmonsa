<?php

namespace Tests\Feature;

use App\Models\CbtQuestion;
use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use App\Models\CbtViolation;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class CbtChildTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{0: string|false, 1: mixed, 2: mixed} */
    private array $cbtFlagSebelumnya;

    protected function setUp(): void
    {
        $this->cbtFlagSebelumnya = [
            getenv('SIMANTAP_CBT_ENABLED'),
            $_ENV['SIMANTAP_CBT_ENABLED'] ?? null,
            $_SERVER['SIMANTAP_CBT_ENABLED'] ?? null,
        ];
        putenv('SIMANTAP_CBT_ENABLED=true');
        $_ENV['SIMANTAP_CBT_ENABLED'] = $_SERVER['SIMANTAP_CBT_ENABLED'] = 'true';
        Env::enablePutenv();

        parent::setUp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();

        [$env, $arrayEnv, $server] = $this->cbtFlagSebelumnya;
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

    private function createTenant(string $code): Tenant
    {
        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '5100'.$code,
            'nama_sekolah' => 'Sekolah CBT '.$code,
            'subdomain' => 'cbt-iso-'.$code,
            'aktif' => true,
        ]);
    }

    /**
     * @return array{guru: User, bank: CbtQuestionBank, question: CbtQuestion, result: CbtResult, violation: CbtViolation}
     */
    private function seedTenantCbtFixture(?Tenant $tenant, string $tag): array
    {
        $runner = function () use ($tenant, $tag): array {
            $tenantId = $tenant?->id;

            $guru = User::factory()->guru()->create([
                'tenant_id' => $tenantId,
                'nama_pengguna' => 'guru.cbt.'.$tag,
            ]);

            $bank = CbtQuestionBank::create([
                'tenant_id' => $tenantId,
                'guru_id' => $guru->id,
                'title' => 'Bank '.$tag,
                'subject' => 'Matematika',
            ]);

            $question = $bank->questions()->create([
                'prompt' => 'Soal '.$tag,
                'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
                'correct_answer' => 'A',
            ]);

            $siswa = Siswa::create([
                'tenant_id' => $tenantId,
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'nis' => 'CBTISO-'.$tag,
                'nama_peserta_didik' => 'Siswa '.$tag,
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            $akunSiswa = User::factory()->siswa()->create([
                'tenant_id' => $tenantId,
                'nama_pengguna' => 'siswa.cbt.'.$tag,
            ]);

            $session = CbtTestSession::create([
                'tenant_id' => $tenantId,
                'guru_id' => $guru->id,
                'bank_id' => $bank->id,
                'title' => 'Sesi '.$tag,
                'kelas' => '6A',
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addHour(),
                'duration_minutes' => 60,
                'status' => 'active',
                'question_snapshot' => [['id' => $question->id, 'prompt' => $question->prompt, 'correct_answer' => 'A']],
                'participant_ids' => [$siswa->id],
            ]);

            $result = CbtResult::create([
                'session_id' => $session->id,
                'siswa_id' => $siswa->id,
                'user_id' => $akunSiswa->id,
                'started_at' => now(),
                'deadline_at' => now()->addHour(),
                'answers' => [],
            ]);

            $violation = $result->violations()->create([
                'type' => 'tab_hidden',
            ]);

            return compact('guru', 'bank', 'question', 'result', 'violation');
        };

        return $tenant !== null
            ? TenantContext::run((int) $tenant->id, $runner)
            : $runner();
    }

    public function test_cbt_question_dan_cbt_violation_terisolasi_lintas_tenant_untuk_baca_dan_tulis(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('0001');
        $tenantB = $this->createTenant('0002');

        $dataA = $this->seedTenantCbtFixture($tenantA, 'A');
        $dataB = $this->seedTenantCbtFixture($tenantB, 'B');

        TenantContext::run((int) $tenantA->id, function () use ($dataA, $dataB): void {
            // Baca hanya mengembalikan baris milik Tenant A.
            $this->assertSame([$dataA['question']->id], CbtQuestion::query()->pluck('id')->all());
            $this->assertNull(CbtQuestion::query()->find($dataB['question']->id));

            $this->assertSame([$dataA['violation']->id], CbtViolation::query()->pluck('id')->all());
            $this->assertNull(CbtViolation::query()->find($dataB['violation']->id));

            // Tulis soal baru yang menunjuk bank milik Tenant B harus ditolak 404.
            try {
                CbtQuestion::create([
                    'bank_id' => $dataB['bank']->id,
                    'prompt' => 'Injeksi lintas tenant',
                    'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
                    'correct_answer' => 'A',
                ]);
                $this->fail('CbtQuestion lintas tenant seharusnya ditolak 404.');
            } catch (NotFoundHttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }

            // Tulis pelanggaran baru yang menunjuk result milik Tenant B harus ditolak 404.
            try {
                CbtViolation::create([
                    'result_id' => $dataB['result']->id,
                    'type' => 'window_blur',
                ]);
                $this->fail('CbtViolation lintas tenant seharusnya ditolak 404.');
            } catch (NotFoundHttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }

            // Reparent soal Tenant A ke bank Tenant B harus ditolak 404.
            try {
                $dataA['question']->update(['bank_id' => $dataB['bank']->id]);
                $this->fail('Reparent CbtQuestion lintas tenant seharusnya ditolak 404.');
            } catch (NotFoundHttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        });

        // Pastikan data Tenant B tidak berubah.
        TenantContext::run((int) $tenantB->id, function () use ($dataB): void {
            $this->assertSame(1, CbtQuestion::query()->count());
            $this->assertSame(1, CbtViolation::query()->count());
            $this->assertSame('Soal B', $dataB['question']->fresh()->prompt);
        });
    }

    public function test_route_model_binding_soal_cbt_lintas_tenant_mengembalikan_404(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('0003');
        $tenantB = $this->createTenant('0004');

        $dataA = $this->seedTenantCbtFixture($tenantA, 'RA');
        $dataB = $this->seedTenantCbtFixture($tenantB, 'RB');

        $payload = [
            'prompt' => 'Diubah lintas tenant',
            'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
            'correct_answer' => 'B',
        ];

        $this->actingAs($dataA['guru'])
            ->put(route('cbt.questions.update', $dataB['question']), $payload)
            ->assertNotFound();

        $this->actingAs($dataA['guru'])
            ->delete(route('cbt.questions.destroy', $dataB['question']))
            ->assertNotFound();

        TenantContext::run((int) $tenantB->id, function () use ($dataB): void {
            $this->assertSame('Soal RB', $dataB['question']->fresh()->prompt);
        });
    }

    public function test_mode_single_school_tanpa_tenant_context_tetap_lolos(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $data = $this->seedTenantCbtFixture(null, 'SINGLE');

        $this->assertSame([$data['question']->id], CbtQuestion::query()->pluck('id')->all());
        $this->assertSame([$data['violation']->id], CbtViolation::query()->pluck('id')->all());
        $this->assertSame('Soal SINGLE', CbtQuestion::query()->findOrFail($data['question']->id)->prompt);
    }

    public function test_migrasi_menambahkan_index_fk_pada_cbt_questions_dan_cbt_violations(): void
    {
        foreach ([
            ['cbt_questions', 'bank_id'],
            ['cbt_violations', 'result_id'],
        ] as [$table, $column]) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan.");

            $hasLeadingIndex = collect(Schema::getIndexes($table))
                ->contains(fn (array $index): bool => ($index['columns'][0] ?? null) === $column);

            $this->assertTrue($hasLeadingIndex, "Leading index untuk {$table}.{$column} tidak ditemukan.");
        }
    }
}
