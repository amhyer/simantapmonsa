<?php

namespace App\Services\Tka\Analytics;

use App\Models\Siswa;
use App\Services\Tka\TkaCognitiveAnalyticsService;

class TkaClassHeatmapBuilder
{
    /**
     * Laporan Sekolah per Kelas/Jenjang lengkap dengan matriks distribusi indikator
     * dan Heatmap Kesenjangan terhadap target kesiapan sekolah.
     *
     * @param  array<int, string>  $indikatorStandar
     * @return array<string, mixed>
     */
    public function build(
        TkaCognitiveAnalyticsService $analytics,
        array $indikatorStandar,
        ?string $jenjangFilter = null,
        float $targetSkor = 70.0,
        ?int $guruId = null,
    ): array {
        $siswaQuery = Siswa::query()
            ->where('aktif', true)
            ->when($guruId !== null, fn ($q) => $q->where('guru_id', $guruId))
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik');

        $allSiswa = $siswaQuery->get();

        $jenjangOptions = $allSiswa
            ->map(fn (Siswa $s) => self::extractTingkat((string) $s->kelas))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($jenjangFilter !== null && $jenjangFilter !== '') {
            $allSiswa = $allSiswa->filter(
                fn (Siswa $s) => self::extractTingkat((string) $s->kelas) === $jenjangFilter
            )->values();
        }

        $cohort = $analytics->buildCohortProfiles($allSiswa);
        $profilesBySiswa = collect($cohort['profiles'])->keyBy(fn (array $p) => $p['siswa']->id);

        $indikatorColumns = $indikatorStandar;
        foreach ($cohort['profiles'] as $prof) {
            foreach (array_keys($prof['indikator_scores']) as $indName) {
                if (! in_array($indName, $indikatorColumns, true)) {
                    $indikatorColumns[] = $indName;
                }
            }
        }

        $groupedByKelas = $allSiswa->groupBy(fn (Siswa $s) => trim((string) $s->kelas) ?: 'Tanpa Kelas');

        $kelasRows = [];
        $priorityGaps = [];
        $jenjangRollup = [];

        foreach ($groupedByKelas as $namaKelas => $siswaKelas) {
            $tingkat = self::extractTingkat((string) $namaKelas);
            $indikatorCells = [];
            $kelasMeasuredScores = [];
            $terukurSiswaCount = 0;
            $zonaKelas = [
                'di_atas_rata_rata' => 0,
                'rata_rata' => 0,
                'di_bawah_rata_rata' => 0,
            ];

            foreach ($siswaKelas as $s) {
                $prof = $profilesBySiswa->get($s->id);
                if ($prof && $prof['jumlah_pengujian'] > 0) {
                    $terukurSiswaCount++;
                    $kelasMeasuredScores[] = $prof['skor_kognitif'];
                    $zonaKelas[$prof['zona_kemampuan']]++;
                }
            }

            foreach ($indikatorColumns as $ind) {
                $vals = [];
                foreach ($siswaKelas as $s) {
                    $prof = $profilesBySiswa->get($s->id);
                    if ($prof && ! empty($prof['indikator_scores'][$ind]['terukur'])) {
                        $vals[] = (float) $prof['indikator_scores'][$ind]['skor'];
                    }
                }

                if ($vals === []) {
                    $indikatorCells[$ind] = [
                        'terukur' => false,
                        'rata_skor' => null,
                        'kesenjangan' => null,
                        'level_heatmap' => 'kosong',
                        'jumlah_sampel' => 0,
                    ];

                    continue;
                }

                $avgInd = round(array_sum($vals) / count($vals), 1);
                $gap = round($avgInd - $targetSkor, 1);
                $heatLevel = self::heatmapSeverity($avgInd, $targetSkor);

                $indikatorCells[$ind] = [
                    'terukur' => true,
                    'rata_skor' => $avgInd,
                    'kesenjangan' => $gap,
                    'level_heatmap' => $heatLevel,
                    'jumlah_sampel' => count($vals),
                ];

                if ($gap < 0) {
                    $priorityGaps[] = [
                        'kelas' => $namaKelas,
                        'tingkat' => $tingkat,
                        'indikator' => $ind,
                        'rata_skor' => $avgInd,
                        'target_skor' => $targetSkor,
                        'kesenjangan' => $gap,
                        'level_heatmap' => $heatLevel,
                    ];
                }
            }

            $rataKelas = count($kelasMeasuredScores) > 0
                ? round(array_sum($kelasMeasuredScores) / count($kelasMeasuredScores), 1)
                : null;

            $kelasRows[] = [
                'kelas' => $namaKelas,
                'tingkat' => $tingkat,
                'jumlah_siswa' => $siswaKelas->count(),
                'siswa_terukur' => $terukurSiswaCount,
                'rata_skor' => $rataKelas,
                'kesenjangan_umum' => $rataKelas !== null ? round($rataKelas - $targetSkor, 1) : null,
                'zona' => $zonaKelas,
                'cells' => $indikatorCells,
            ];

            if (! isset($jenjangRollup[$tingkat])) {
                $jenjangRollup[$tingkat] = [
                    'tingkat' => $tingkat,
                    'jumlah_kelas' => 0,
                    'jumlah_siswa' => 0,
                    'siswa_terukur' => 0,
                    'scores' => [],
                ];
            }
            $jenjangRollup[$tingkat]['jumlah_kelas']++;
            $jenjangRollup[$tingkat]['jumlah_siswa'] += $siswaKelas->count();
            $jenjangRollup[$tingkat]['siswa_terukur'] += $terukurSiswaCount;
            if ($rataKelas !== null) {
                $jenjangRollup[$tingkat]['scores'][] = $rataKelas;
            }
        }

        usort($priorityGaps, fn (array $a, array $b) => $a['kesenjangan'] <=> $b['kesenjangan']);

        $jenjangSummary = [];
        ksort($jenjangRollup);
        foreach ($jenjangRollup as $t => $info) {
            $avgJenjang = count($info['scores']) > 0
                ? round(array_sum($info['scores']) / count($info['scores']), 1)
                : null;
            $jenjangSummary[] = [
                'tingkat' => $t,
                'jumlah_kelas' => $info['jumlah_kelas'],
                'jumlah_siswa' => $info['jumlah_siswa'],
                'siswa_terukur' => $info['siswa_terukur'],
                'rata_skor' => $avgJenjang,
                'kesenjangan' => $avgJenjang !== null ? round($avgJenjang - $targetSkor, 1) : null,
            ];
        }

        return [
            'target_skor' => $targetSkor,
            'jenjang_filter' => $jenjangFilter,
            'jenjang_options' => $jenjangOptions,
            'indikator_columns' => $indikatorColumns,
            'rata_rata_sekolah' => $cohort['rata_rata_kelompok'],
            'zona_sekolah' => $cohort['zona_counts'],
            'total_siswa' => $allSiswa->count(),
            'kelas_rows' => $kelasRows,
            'jenjang_summary' => $jenjangSummary,
            'priority_gaps' => array_slice($priorityGaps, 0, 10),
        ];
    }

    public static function extractTingkat(string $kelas): string
    {
        $normalized = strtoupper(trim($kelas));
        if ($normalized === '') {
            return 'Lainnya';
        }

        if (preg_match('/^(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $normalized, $m)) {
            $romanMap = [
                'I' => '1', 'II' => '2', 'III' => '3', 'IV' => '4', 'V' => '5', 'VI' => '6',
                'VII' => '7', 'VIII' => '8', 'IX' => '9', 'X' => '10', 'XI' => '11', 'XII' => '12',
            ];

            return 'Kelas '.($romanMap[$m[1]] ?? $m[1]);
        }

        if (preg_match('/(\d{1,2})/', $normalized, $m)) {
            return 'Kelas '.(int) $m[1];
        }

        return 'Kelas '.$normalized;
    }

    public static function inferFaseFromKelas(string $kelas): string
    {
        $tingkatLabel = self::extractTingkat($kelas);
        if (preg_match('/(\d{1,2})/', $tingkatLabel, $m)) {
            $num = (int) $m[1];

            return match (true) {
                $num <= 2 => 'A',
                $num <= 4 => 'B',
                $num <= 6 => 'C',
                $num <= 9 => 'D',
                $num === 10 => 'E',
                default => 'F',
            };
        }

        return 'C';
    }

    public static function heatmapSeverity(float $skor, float $target): string
    {
        if ($skor >= max(85.0, $target + 10.0)) {
            return 'unggul';
        }
        if ($skor >= $target) {
            return 'memadai';
        }
        if ($skor >= $target - 15.0) {
            return 'waspada';
        }

        return 'kritis';
    }
}
