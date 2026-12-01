<?php

namespace Tests\Feature;

use App\Models\PembelajaranMendalam\AiUsageLog;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\PembelajaranMendalam\Evaluation\GeminiEvaluationSuite;
use App\Services\PembelajaranMendalam\Evaluation\GeminiStatisticalEvaluator;
use App\Services\PembelajaranMendalam\Evaluation\GeminiStochasticSimulator;
use App\Services\PembelajaranMendalam\GeminiPembelajaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeminiPembelajaranEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Evaluasi AI',
            'subdomain' => 'sdn-evaluasi-ai',
            'aktif' => true,
            'meta' => ['jenjang' => 'SD', 'kuota_ai_harian' => 1000],
        ]);
        TenantContext::set($this->tenant->id);

        $this->guru = User::factory()->guru()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_evaluator_menghitung_metrik_statistik_konsistensi_flakiness_dan_concerns(): void
    {
        $evaluator = new GeminiStatisticalEvaluator;

        $call = 0;
        $suite = [
            [
                'testId' => 'stable_case',
                'description' => 'Kasus stabil 100%',
                'runner' => fn (int $run): string => "ok-{$run}",
                'validator' => fn (mixed $out): array => [
                    'passed' => true,
                    'score' => 1.0,
                    'actualBehaviors' => ['valid_json', 'complete_schema'],
                ],
            ],
            [
                'testId' => 'flaky_case',
                'description' => 'Kasus tidak stabil untuk deteksi concern',
                'runner' => function () use (&$call): bool {
                    $call++;

                    return $call % 2 === 1;
                },
                'validator' => fn (mixed $passed): array => [
                    'passed' => (bool) $passed,
                    'score' => $passed ? 1.0 : 0.0,
                    'actualBehaviors' => $passed ? ['valid_json', 'complete_schema'] : ['invalid_json'],
                    'notes' => $passed ? null : 'Simulasi JSON tidak valid',
                ],
            ],
        ];

        $report = $evaluator->evaluate($suite, 10);

        $this->assertSame(10, $report['runsPerTest']);
        $this->assertSame(1.0, $report['byTest']['stable_case']['passRate']);
        $this->assertSame(1.0, $report['byTest']['stable_case']['behaviorConsistency']);
        $this->assertSame(0.0, $report['byTest']['stable_case']['flakiness']);

        $flaky = $report['byTest']['flaky_case'];
        $this->assertSame(0.5, $flaky['passRate']);
        $this->assertSame(0.5, $flaky['stdDevScore']);
        $this->assertSame(1.0, $flaky['flakiness']);
        $this->assertLessThan(0.7, $flaky['behaviorConsistency']);
        $this->assertLessThan($flaky['confidence95'][1], $flaky['confidence95'][0]);

        $concernTypes = array_column($report['concerns'], 'type');
        $this->assertContains('low_pass_rate', $concernTypes);
        $this->assertContains('inconsistent_behavior', $concernTypes);
        $this->assertContains('high_variance', $concernTypes);
        $this->assertContains('high_flakiness', $concernTypes);
    }

    public function test_evaluasi_statistik_multi_run_seluruh_fitur_gemini_pembelajaran_service(): void
    {
        config([
            'services.gemini.api_key' => 'EVAL-TEST-KEY',
            'services.gemini.daily_quota' => 1000,
        ]);

        GeminiStochasticSimulator::register(20261201);

        $service = app(GeminiPembelajaranService::class);
        $suite = app(GeminiEvaluationSuite::class)->build($service, $this->tenant->id, $this->guru->id);
        $report = app(GeminiStatisticalEvaluator::class)->evaluate($suite, 10);

        $this->assertCount(8, $report['byTest']);
        $this->assertSame(80, $report['overall']['totalRuns']);
        $this->assertGreaterThanOrEqual(0.80, $report['overall']['passRate']);
        $this->assertGreaterThanOrEqual(0.70, $report['overall']['behaviorConsistency']);
        $this->assertSame(80, AiUsageLog::where('tenant_id', $this->tenant->id)->count());

        foreach ($report['byTest'] as $fitur => $stats) {
            $this->assertSame(10, $stats['totalRuns'], "Fitur {$fitur} harus berjalan 10 kali.");
            $this->assertGreaterThanOrEqual(0.0, $stats['confidence95'][0]);
            $this->assertLessThanOrEqual(1.0, $stats['confidence95'][1]);
            $this->assertGreaterThanOrEqual($stats['meanLatencyMs'] - 0.001, $stats['p95LatencyMs'] + 0.001);
        }
    }

    public function test_perbaikan_unwrap_json_koreksi_kelas_atp_dan_retry_transien(): void
    {
        config([
            'services.gemini.api_key' => 'EVAL-EDGE-KEY',
            'services.gemini.daily_quota' => 100,
        ]);

        // Simulasikan:
        // 1) CP: HTTP 429 transien lalu sukses dengan teks pengantar + wrapper {"items": [...]}
        // 2) ATP: kelas_target=1 (SD) untuk Fase D (SMP kelas 7-9) -> dikoreksi ke rentang valid Fase D
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'Rate limited']], 429)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => "Berikut hasil JSON:\n".json_encode([
                                'items' => [
                                    ['elemen' => 'Bilangan', 'deskripsi' => 'Murid memahami bilangan bulat positif dan negatif secara kontekstual.'],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                ['id' => 101, 'urutan' => 1, 'kelas_target' => 1, 'semester_target' => 1, 'materi_pokok' => 'Bilangan', 'alokasi_jp' => 6],
                                ['id' => 102, 'urutan' => 2, 'kelas_target' => 7, 'semester_target' => 1, 'materi_pokok' => 'Operasi', 'alokasi_jp' => 6],
                                ['id' => 103, 'urutan' => 3, 'kelas_target' => 8, 'semester_target' => 2, 'materi_pokok' => 'Aljabar', 'alokasi_jp' => 6],
                            ]),
                        ]]],
                    ]],
                ], 200),
        ]);

        $service = app(GeminiPembelajaranService::class);
        $cpSuite = app(GeminiEvaluationSuite::class)->build($service, $this->tenant->id, $this->guru->id, 'susun_cp');
        $atpSuite = app(GeminiEvaluationSuite::class)->build($service, $this->tenant->id, $this->guru->id, 'susun_atp');

        $evaluator = app(GeminiStatisticalEvaluator::class);
        $cpReport = $evaluator->evaluate($cpSuite, 1);
        $atpReport = $evaluator->evaluate($atpSuite, 1);

        $this->assertSame(1.0, $cpReport['byTest']['susun_cp']['passRate']);
        $this->assertSame(1.0, $atpReport['byTest']['susun_atp']['passRate']);
        // Retry 429 + 1 call ATP = hanya mencatat 2 baris log 'ok' (tidak menduplikasi log saat retry).
        $this->assertSame(2, AiUsageLog::where('tenant_id', $this->tenant->id)->where('status', 'ok')->count());
    }

    public function test_prompt_buku_prota_dan_rpm_menghormati_jenjang_sekolah_tenant(): void
    {
        config([
            'services.gemini.api_key' => 'EVAL-JENJANG-KEY',
            'services.gemini.daily_quota' => 100,
        ]);

        $smpTenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SMPN 1 Evaluasi',
            'subdomain' => 'smpn-1-evaluasi',
            'aktif' => true,
            'meta' => ['jenjang' => 'SMP', 'kuota_ai_harian' => 100],
        ]);
        SekolahSettings::create([
            'tenant_id' => $smpTenant->id,
            'nama_sekolah' => 'SMPN 1 Evaluasi',
            'jenjang' => 'SMP',
        ]);
        $guruSmp = User::factory()->guru()->create(['tenant_id' => $smpTenant->id]);

        $geminiOk = fn (mixed $payload): array => [
            'candidates' => [[
                'content' => ['parts' => [['text' => json_encode($payload)]]],
            ]],
        ];

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($geminiOk(['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5', 'Bab 6']))
                ->push($geminiOk([['semester' => 1, 'tp_id' => null, 'materi' => 'Aljabar', 'alokasi_jp' => 24, 'keterangan' => 'Sem 1']]))
                ->push($geminiOk([
                    'tujuan_pembelajaran' => 'TP SMP',
                    'dimensi' => ['Penalaran Kritis'],
                    'pengalaman' => ['memahami' => 'A', 'mengaplikasi' => 'B', 'merefleksi' => 'C'],
                    'pendahuluan' => 'P',
                    'kegiatan_inti' => 'K',
                    'penutup' => 'T',
                    'asesmen' => 'Asesmen',
                ])),
        ]);

        $service = app(GeminiPembelajaranService::class);
        TenantContext::run($smpTenant->id, function () use ($service, $smpTenant, $guruSmp): void {
            $service->susunDaftarIsiBuku('Matematika', 7, 'Matematika SMP Kelas VII', $smpTenant->id, $guruSmp->id);
            $service->susunProta('Matematika', 7, 60, 60, [], null, null, $smpTenant->id, $guruSmp->id);
            $service->susunModulAjarRpm('Matematika', 7, 'Persamaan Linear', null, null, false, null, $smpTenant->id, $guruSmp->id);
        });

        $recorded = Http::recorded();
        $this->assertCount(3, $recorded);
        foreach ($recorded as [$request, $response]) {
            /** @var HttpClientRequest $request */
            $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text', '');
            $this->assertStringContainsString('SMP', $prompt);
            $this->assertStringNotContainsString('SD Kelas', $prompt);
            $this->assertStringNotContainsString('guru SD profesional', $prompt);
        }
    }

    public function test_artisan_command_pm_evaluate_ai_menghasilkan_laporan_json_valid(): void
    {
        $exitCode = Artisan::call('pm:evaluate-ai', [
            '--mode' => 'simulate',
            '--runs' => 10,
            '--json' => true,
        ]);

        $this->assertSame(0, $exitCode);

        $decoded = json_decode(Artisan::output(), true);
        $this->assertIsArray($decoded);
        $this->assertSame('simulate', $decoded['mode']);
        $this->assertSame(10, $decoded['runsPerTest']);
        $this->assertSame(80, $decoded['overall']['totalRuns']);
        $this->assertArrayHasKey('susun_cp', $decoded['byTest']);
        $this->assertArrayHasKey('susun_kokurikuler', $decoded['byTest']);
    }
}
