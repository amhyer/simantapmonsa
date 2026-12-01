<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\PembelajaranMendalam\Evaluation\GeminiEvaluationSuite;
use App\Services\PembelajaranMendalam\Evaluation\GeminiStatisticalEvaluator;
use App\Services\PembelajaranMendalam\Evaluation\GeminiStochasticSimulator;
use App\Services\PembelajaranMendalam\GeminiPembelajaranService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EvaluateGeminiAiCommand extends Command
{
    protected $signature = 'pm:evaluate-ai
        {--runs=10 : Jumlah pengulangan per fitur untuk analisis statistik}
        {--mode=auto : Mode eksekusi (auto|live|simulate)}
        {--fitur=all : Fitur yang diuji (all|susun_cp|susun_tp|susun_atp|susun_buku|susun_prota|susun_rpm|susun_jurnal|susun_kokurikuler)}
        {--tenant= : ID tenant untuk mode live}
        {--seed=20261201 : Seed simulator untuk mode simulate}
        {--min-pass-rate=0.80 : Ambang minimum pass rate keseluruhan untuk exit code 0}
        {--json : Keluarkan laporan lengkap dalam format JSON}';

    protected $description = 'Evaluasi statistik multi-run (pass rate, 95% CI, konsistensi, flakiness, latensi) untuk GeminiPembelajaranService';

    public function handle(
        GeminiPembelajaranService $service,
        GeminiStatisticalEvaluator $evaluator,
        GeminiEvaluationSuite $suite
    ): int {
        $runs = max(1, (int) $this->option('runs'));
        $modeOption = strtolower((string) $this->option('mode'));
        $fitur = (string) $this->option('fitur');
        $minPassRate = (float) $this->option('min-pass-rate');
        $tenantId = $this->option('tenant') !== null ? (int) $this->option('tenant') : null;

        $mode = $this->resolveMode($modeOption, $service, $tenantId);
        if ($mode === null) {
            $this->error('Mode live dipilih, tetapi API Key Gemini belum dikonfigurasi untuk tenant/environment ini.');

            return self::FAILURE;
        }

        if ($mode === 'live') {
            $report = $this->runLive($service, $evaluator, $suite, $tenantId, $fitur, $runs);
            if ($report === null) {
                return self::FAILURE;
            }
        } else {
            $report = $this->runSimulated($service, $evaluator, $suite, $fitur, $runs, (int) $this->option('seed'));
        }

        $report['mode'] = $mode;
        $report['model'] = $service->resolveConfig($tenantId)['model'];

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->renderReport($report);
        }

        $overallPassRate = (float) ($report['overall']['passRate'] ?? 0.0);

        return $overallPassRate >= $minPassRate ? self::SUCCESS : self::FAILURE;
    }

    private function resolveMode(string $modeOption, GeminiPembelajaranService $service, ?int $tenantId): ?string
    {
        if ($modeOption === 'simulate') {
            return 'simulate';
        }

        $configured = $service->quotaStatus($tenantId)['configured'];
        if ($modeOption === 'live') {
            return $configured ? 'live' : null;
        }

        return $configured ? 'live' : 'simulate';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function runLive(
        GeminiPembelajaranService $service,
        GeminiStatisticalEvaluator $evaluator,
        GeminiEvaluationSuite $suite,
        ?int $tenantId,
        string $fitur,
        int $runs
    ): ?array {
        $cases = $suite->build($service, $tenantId, $this->resolveLiveUserId($tenantId), $fitur);
        $requiredCalls = count($cases) * $runs;
        $quota = $service->quotaStatus($tenantId);

        if ($quota['remaining'] < $requiredCalls) {
            $this->error("Kuota tersisa ({$quota['remaining']}) tidak cukup untuk {$requiredCalls} permintaan evaluasi live.");

            return null;
        }

        $previousTenant = TenantContext::check() ? TenantContext::id() : null;
        if ($tenantId !== null) {
            TenantContext::set($tenantId);
        }

        try {
            return $evaluator->evaluate($cases, $runs);
        } finally {
            if ($previousTenant !== null) {
                TenantContext::set($previousTenant);
            } else {
                TenantContext::clear();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function runSimulated(
        GeminiPembelajaranService $service,
        GeminiStatisticalEvaluator $evaluator,
        GeminiEvaluationSuite $suite,
        string $fitur,
        int $runs,
        int $seed
    ): array {
        $previousKey = config('services.gemini.api_key');
        $previousQuota = config('services.gemini.daily_quota');
        $previousTenant = TenantContext::check() ? TenantContext::id() : null;

        config([
            'services.gemini.api_key' => 'SIMULATED-EVALUATION-KEY',
            'services.gemini.daily_quota' => 10000,
        ]);

        DB::beginTransaction();
        try {
            $tenant = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'nama_sekolah' => 'SDN Evaluasi AI Simulasi',
                'subdomain' => 'eval-ai-'.Str::lower(Str::random(6)),
                'aktif' => true,
                'meta' => ['jenjang' => 'SD', 'kuota_ai_harian' => 10000],
            ]);
            TenantContext::set($tenant->id);

            $user = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
            GeminiStochasticSimulator::register($seed);

            $cases = $suite->build($service, $tenant->id, $user->id, $fitur);

            return $evaluator->evaluate($cases, $runs);
        } finally {
            DB::rollBack();
            config([
                'services.gemini.api_key' => $previousKey,
                'services.gemini.daily_quota' => $previousQuota,
            ]);
            if ($previousTenant !== null) {
                TenantContext::set($previousTenant);
            } else {
                TenantContext::clear();
            }
        }
    }

    private function resolveLiveUserId(?int $tenantId): int
    {
        $userId = User::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->value('id');

        return (int) ($userId ?? 1);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function renderReport(array $report): void
    {
        $this->info("=== Evaluasi Statistik GeminiPembelajaranService (mode: {$report['mode']}, model: {$report['model']}, runs/fitur: {$report['runsPerTest']}) ===");

        $rows = [];
        foreach ($report['byTest'] as $testId => $stats) {
            $ci = $stats['confidence95'];
            $rows[] = [
                $testId,
                "{$stats['passes']}/{$stats['totalRuns']} (".number_format($stats['passRate'] * 100, 1).'%)',
                '['.number_format($ci[0] * 100, 1).'%, '.number_format($ci[1] * 100, 1).'%]',
                number_format($stats['meanScore'], 3).' ± '.number_format($stats['stdDevScore'], 3),
                number_format($stats['behaviorConsistency'] * 100, 1).'%',
                number_format($stats['flakiness'] * 100, 1).'%',
                number_format($stats['meanLatencyMs'], 1).' / '.number_format($stats['p95LatencyMs'], 1).' ms',
            ];
        }

        $this->table(
            ['Fitur', 'Pass Rate', '95% Wilson CI', 'Score (Mean ± SD)', 'Consistency', 'Flakiness', 'Latency (Mean/P95)'],
            $rows
        );

        $overall = $report['overall'];
        $overallCi = $overall['confidence95'];
        $this->line(sprintf(
            'Overall: %d/%d passed (%.1f%%, 95%% CI [%.1f%%, %.1f%%]) | Mean Score: %.3f (SD %.3f) | Consistency: %.1f%% | Flakiness: %.1f%%',
            $overall['passes'],
            $overall['totalRuns'],
            $overall['passRate'] * 100,
            $overallCi[0] * 100,
            $overallCi[1] * 100,
            $overall['meanScore'],
            $overall['stdDevScore'],
            $overall['behaviorConsistency'] * 100,
            $overall['flakiness'] * 100
        ));

        if ($report['concerns'] !== []) {
            $this->warn('Concerns terdeteksi:');
            foreach ($report['concerns'] as $concern) {
                $this->warn("  [{$concern['severity']}] {$concern['testId']}: {$concern['message']}");
            }
        }

        $this->info('Rekomendasi:');
        foreach ($report['recommendations'] as $rec) {
            $this->line("  - {$rec}");
        }
    }
}
