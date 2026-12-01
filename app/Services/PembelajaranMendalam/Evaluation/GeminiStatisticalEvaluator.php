<?php

namespace App\Services\PembelajaranMendalam\Evaluation;

use Throwable;

/**
 * Evaluator statistik multi-run untuk menguji reliabilitas, konsistensi perilaku,
 * dan kualitas keluaran layanan AI (GeminiPembelajaranService).
 */
class GeminiStatisticalEvaluator
{
    public const DEFAULT_MIN_RUNS = 10;

    public const PASS_RATE_THRESHOLD = 0.80;

    public const CONSISTENCY_THRESHOLD = 0.70;

    public const STD_DEV_THRESHOLD = 0.30;

    public const FLAKINESS_THRESHOLD = 0.20;

    /**
     * Jalankan evaluasi statistik untuk setiap test case sebanyak $runs kali.
     *
     * @param  array<int, array{
     *     testId: string,
     *     description: string,
     *     runner: callable(int): mixed,
     *     validator: callable(mixed): array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     * }>  $testSuite
     * @return array{
     *     runsPerTest: int,
     *     overall: array<string, mixed>,
     *     byTest: array<string, array<string, mixed>>,
     *     concerns: array<int, array<string, mixed>>,
     *     recommendations: array<int, string>
     * }
     */
    public function evaluate(array $testSuite, int $runs = self::DEFAULT_MIN_RUNS): array
    {
        $runs = max(1, $runs);
        $allResults = [];
        $byTest = [];

        foreach ($testSuite as $test) {
            $testId = $test['testId'];
            $testResults = [];

            for ($run = 0; $run < $runs; $run++) {
                $result = $this->executeSingleRun($testId, $run, $test['runner'], $test['validator']);
                $testResults[] = $result;
                $allResults[] = $result;
            }

            $analysis = $this->analyzeResults($testResults);
            $analysis['description'] = $test['description'];
            $analysis['sampleFailures'] = array_values(array_slice(
                array_filter(array_map(
                    fn (array $r): ?string => $r['passed'] ? null : ($r['error'] ?? $r['notes'] ?? 'Validation failed'),
                    $testResults
                )),
                0,
                3
            ));
            $byTest[$testId] = $analysis;
        }

        $overall = $this->analyzeResults($allResults);
        if ($byTest !== []) {
            $overall['behaviorConsistency'] = round($this->mean(array_column($byTest, 'behaviorConsistency')), 4);
            $overall['flakiness'] = round($this->mean(array_column($byTest, 'flakiness')), 4);
        }
        $concerns = $this->identifyConcerns($byTest);

        return [
            'runsPerTest' => $runs,
            'overall' => $overall,
            'byTest' => $byTest,
            'concerns' => $concerns,
            'recommendations' => $this->generateRecommendations($concerns),
        ];
    }

    /**
     * @param  callable(int): mixed  $runner
     * @param  callable(mixed): array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}  $validator
     * @return array{
     *     testId: string,
     *     runIndex: int,
     *     passed: bool,
     *     score: float,
     *     latencyMs: float,
     *     actualBehaviors: array<int, string>,
     *     error: string|null,
     *     notes: string|null
     * }
     */
    private function executeSingleRun(string $testId, int $runIndex, callable $runner, callable $validator): array
    {
        $startedAt = hrtime(true);

        try {
            $output = $runner($runIndex);
            $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;
            $verdict = $validator($output);

            return [
                'testId' => $testId,
                'runIndex' => $runIndex,
                'passed' => (bool) ($verdict['passed'] ?? false),
                'score' => max(0.0, min(1.0, (float) ($verdict['score'] ?? 0.0))),
                'latencyMs' => round($latencyMs, 3),
                'actualBehaviors' => array_values(array_unique(array_map('strval', $verdict['actualBehaviors'] ?? []))),
                'error' => null,
                'notes' => isset($verdict['notes']) ? (string) $verdict['notes'] : null,
            ];
        } catch (Throwable $e) {
            $latencyMs = (hrtime(true) - $startedAt) / 1_000_000;

            return [
                'testId' => $testId,
                'runIndex' => $runIndex,
                'passed' => false,
                'score' => 0.0,
                'latencyMs' => round($latencyMs, 3),
                'actualBehaviors' => ['exception_thrown'],
                'error' => $e->getMessage(),
                'notes' => null,
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $results
     * @return array{
     *     totalRuns: int,
     *     passes: int,
     *     passRate: float,
     *     confidence95: array{0: float, 1: float},
     *     meanScore: float,
     *     stdDevScore: float,
     *     meanLatencyMs: float,
     *     p95LatencyMs: float,
     *     behaviorConsistency: float,
     *     flakiness: float
     * }
     */
    public function analyzeResults(array $results): array
    {
        $total = count($results);
        if ($total === 0) {
            return [
                'totalRuns' => 0,
                'passes' => 0,
                'passRate' => 0.0,
                'confidence95' => [0.0, 0.0],
                'meanScore' => 0.0,
                'stdDevScore' => 0.0,
                'meanLatencyMs' => 0.0,
                'p95LatencyMs' => 0.0,
                'behaviorConsistency' => 1.0,
                'flakiness' => 0.0,
            ];
        }

        $passes = count(array_filter($results, fn (array $r): bool => (bool) $r['passed']));
        $passRate = $passes / $total;
        $scores = array_map(fn (array $r): float => (float) $r['score'], $results);
        $latencies = array_map(fn (array $r): float => (float) $r['latencyMs'], $results);

        return [
            'totalRuns' => $total,
            'passes' => $passes,
            'passRate' => round($passRate, 4),
            'confidence95' => $this->wilsonConfidenceInterval($passes, $total),
            'meanScore' => round($this->mean($scores), 4),
            'stdDevScore' => round($this->stdDev($scores), 4),
            'meanLatencyMs' => round($this->mean($latencies), 3),
            'p95LatencyMs' => round($this->percentile($latencies, 95), 3),
            'behaviorConsistency' => round($this->calculateConsistency($results), 4),
            'flakiness' => round($this->calculateFlakiness($results), 4),
        ];
    }

    /**
     * Hitung Wilson score 95% confidence interval agar tetap akurat di pass rate 0% atau 100%.
     *
     * @return array{0: float, 1: float}
     */
    private function wilsonConfidenceInterval(int $passes, int $total): array
    {
        if ($total <= 0) {
            return [0.0, 0.0];
        }

        $z = 1.96;
        $p = $passes / $total;
        $z2 = $z * $z;
        $denominator = 1 + ($z2 / $total);
        $center = ($p + ($z2 / (2 * $total))) / $denominator;
        $margin = ($z * sqrt((($p * (1 - $p)) + ($z2 / (4 * $total))) / $total)) / $denominator;

        return [
            round(max(0.0, $center - $margin), 4),
            round(min(1.0, $center + $margin), 4),
        ];
    }

    /**
     * Rata-rata kemiripan Jaccard antar-run berdasarkan himpunan perilaku terdeteksi.
     *
     * @param  array<int, array<string, mixed>>  $results
     */
    private function calculateConsistency(array $results): float
    {
        $count = count($results);
        if ($count < 2) {
            return 1.0;
        }

        $sum = 0.0;
        $comparisons = 0;

        for ($i = 0; $i < $count; $i++) {
            $setA = $results[$i]['actualBehaviors'] ?? [];
            for ($j = $i + 1; $j < $count; $j++) {
                $setB = $results[$j]['actualBehaviors'] ?? [];
                $union = array_unique(array_merge($setA, $setB));
                if ($union === []) {
                    $sum += 1.0;
                } else {
                    $intersection = array_intersect($setA, $setB);
                    $sum += count($intersection) / count($union);
                }
                $comparisons++;
            }
        }

        return $comparisons > 0 ? $sum / $comparisons : 1.0;
    }

    /**
     * Laju transisi pass/fail antar-run berurutan.
     *
     * @param  array<int, array<string, mixed>>  $results
     */
    private function calculateFlakiness(array $results): float
    {
        $count = count($results);
        if ($count < 2) {
            return 0.0;
        }

        $transitions = 0;
        for ($i = 1; $i < $count; $i++) {
            if ((bool) $results[$i]['passed'] !== (bool) $results[$i - 1]['passed']) {
                $transitions++;
            }
        }

        return $transitions / ($count - 1);
    }

    /**
     * @param  array<string, array<string, mixed>>  $byTest
     * @return array<int, array{testId: string, type: string, severity: string, message: string}>
     */
    private function identifyConcerns(array $byTest): array
    {
        $concerns = [];

        foreach ($byTest as $testId => $analysis) {
            if ($analysis['passRate'] < self::PASS_RATE_THRESHOLD) {
                $pct = number_format($analysis['passRate'] * 100, 1);
                $concerns[] = [
                    'testId' => $testId,
                    'type' => 'low_pass_rate',
                    'severity' => $analysis['passRate'] < 0.50 ? 'critical' : 'high',
                    'message' => "Pass rate {$pct}% berada di bawah ambang batas 80.0%.",
                ];
            }

            if ($analysis['behaviorConsistency'] < self::CONSISTENCY_THRESHOLD) {
                $pct = number_format($analysis['behaviorConsistency'] * 100, 1);
                $concerns[] = [
                    'testId' => $testId,
                    'type' => 'inconsistent_behavior',
                    'severity' => 'high',
                    'message' => "Konsistensi perilaku {$pct}% menandakan respons model tidak stabil antar-run.",
                ];
            }

            if ($analysis['stdDevScore'] > self::STD_DEV_THRESHOLD) {
                $concerns[] = [
                    'testId' => $testId,
                    'type' => 'high_variance',
                    'severity' => 'medium',
                    'message' => "Simpangan baku skor ({$analysis['stdDevScore']}) > 0.30 menandakan variasi kualitas tinggi.",
                ];
            }

            if ($analysis['flakiness'] > self::FLAKINESS_THRESHOLD) {
                $pct = number_format($analysis['flakiness'] * 100, 1);
                $concerns[] = [
                    'testId' => $testId,
                    'type' => 'high_flakiness',
                    'severity' => 'medium',
                    'message' => "Flakiness {$pct}% menandakan hasil sering berubah antara lolos dan gagal.",
                ];
            }
        }

        return $concerns;
    }

    /**
     * @param  array<int, array{testId: string, type: string, severity: string, message: string}>  $concerns
     * @return array<int, string>
     */
    private function generateRecommendations(array $concerns): array
    {
        if ($concerns === []) {
            return ['Seluruh metrik reliabilitas dan konsistensi memenuhi ambang batas evaluasi.'];
        }

        $recommendations = [];
        $types = array_unique(array_column($concerns, 'type'));

        if (in_array('low_pass_rate', $types, true)) {
            $recommendations[] = 'Perketat parsing JSON (ekstraksi blok JSON / unwrap wrapper object) dan validasi skema keluaran sebelum mengembalikan hasil ke controller.';
        }
        if (in_array('inconsistent_behavior', $types, true)) {
            $recommendations[] = 'Gunakan responseSchema Gemini API atau turunkan temperature serta tambahkan normalisasi field wajib pada service.';
        }
        if (in_array('high_variance', $types, true) || in_array('high_flakiness', $types, true)) {
            $recommendations[] = 'Tambahkan retry terbatas untuk HTTP 429/5xx sementara atau fallback terstruktur saat respons JSON parsial.';
        }

        return $recommendations;
    }

    /**
     * @param  array<int, float>  $values
     */
    private function mean(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        return array_sum($values) / count($values);
    }

    /**
     * @param  array<int, float>  $values
     */
    private function stdDev(array $values): float
    {
        $count = count($values);
        if ($count < 2) {
            return 0.0;
        }

        $avg = $this->mean($values);
        $variance = array_sum(array_map(fn (float $v): float => ($v - $avg) ** 2, $values)) / $count;

        return sqrt($variance);
    }

    /**
     * @param  array<int, float>  $values
     */
    private function percentile(array $values, float $percentile): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $index = (int) ceil(($percentile / 100) * count($values)) - 1;
        $clamped = max(0, min(count($values) - 1, $index));

        return $values[$clamped];
    }
}
