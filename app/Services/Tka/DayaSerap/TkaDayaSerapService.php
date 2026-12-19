<?php

namespace App\Services\Tka\DayaSerap;

use App\Models\Nilai;
use App\Models\NilaiErapot;
use App\Models\Siswa;
use App\Models\Tka\AdaptiveSimulation;
use App\Models\Tka\StudentAssessment;
use App\Services\Platform\PlatformSettingService;
use App\Services\SemesterAktifService;
use App\Support\SchoolLevel;
use Illuminate\Support\Collection;

/**
 * Mesin analitik Capaian Kompetensi (Daya Serap 4 Batang) & Statistik Nilai
 * 4 Kategori Resmi TKA Kemendikdasmen 2025/2026 untuk jenjang SD/MI & SMP/MTs.
 *
 * Seluruh kueri terisolasi ketat pada siswa sekolah aktif (BelongsToTenant).
 */
class TkaDayaSerapService
{
    /**
     * Resolusi jenjang TKA ('SD' atau 'SMP') dari profil sekolah atau parameter eksplisit.
     */
    public function resolveJenjang(?string $requestedJenjang = null, ?int $tenantId = null): string
    {
        if ($requestedJenjang !== null && in_array(strtoupper(trim($requestedJenjang)), ['SD', 'SMP'], true)) {
            return strtoupper(trim($requestedJenjang));
        }

        $schoolLevel = SchoolLevel::current($tenantId);

        return in_array($schoolLevel, ['SMP', 'MTs'], true) ? 'SMP' : 'SD';
    }

    /**
     * Bangun paket data lengkap untuk halaman Daya Serap & Statistik Nilai TKA.
     *
     * @param  Collection<int, Siswa>|null  $explicitSiswaList
     * @return array<string, mixed>
     */
    public function buildReport(
        ?string $requestedJenjang = null,
        string $mapelKey = 'bahasa_indonesia',
        string $kelasFilter = '',
        ?Collection $explicitSiswaList = null,
        ?int $tenantId = null,
    ): array {
        $jenjang = $this->resolveJenjang($requestedJenjang, $tenantId);
        $normalizedMapel = $mapelKey === 'matematika' ? 'matematika' : 'bahasa_indonesia';

        $allSiswa = $explicitSiswaList ?? Siswa::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('aktif', true)
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'uuid', 'nama_peserta_didik', 'nis', 'kelas']);

        $daftarKelas = $allSiswa->pluck('kelas')->filter()->unique()->sort()->values()->all();
        $targetSiswa = $kelasFilter !== ''
            ? $allSiswa->where('kelas', $kelasFilter)->values()
            : $allSiswa;

        $framework = $jenjang === 'SMP'
            ? TkaSmpFrameworkCatalog::mapel($normalizedMapel)
            : TkaSdFrameworkCatalog::mapel($normalizedMapel);

        $statBenchmarkAll = $jenjang === 'SMP'
            ? TkaSmpFrameworkCatalog::statistikBenchmark()
            : TkaSdFrameworkCatalog::statistikBenchmark();

        $statBenchmarkAll = $this->applyPlatformOverrides($jenjang, $statBenchmarkAll);

        $evidenceBoth = [
            'bahasa_indonesia' => $this->collectSubjectEvidence($targetSiswa, 'bahasa_indonesia'),
            'matematika' => $this->collectSubjectEvidence($targetSiswa, 'matematika'),
        ];

        $statistikSekolah = [];
        foreach (['bahasa_indonesia', 'matematika'] as $mKey) {
            $summary = TkaOfficialPredikat::summarizeScores(array_values($evidenceBoth[$mKey]['student_scores']));
            $bench = $statBenchmarkAll[$mKey];
            $selisihKab = $summary['jumlah_siswa'] > 0
                ? round($summary['rerata'] - (float) $bench['rerata_kab'], 2)
                : null;

            $statistikSekolah[$mKey] = array_merge($summary, [
                'mapel_key' => $mKey,
                'nama_mapel' => $bench['nama'],
                'benchmark' => $bench,
                'selisih_makassar' => $selisihKab,
            ]);
        }

        $activeEvidence = $evidenceBoth[$normalizedMapel];
        $activeSummary = $statistikSekolah[$normalizedMapel];
        $hasSchoolScores = $activeSummary['jumlah_siswa'] > 0;
        $schoolMean = $activeSummary['rerata'];
        $kabMean = (float) ($statBenchmarkAll[$normalizedMapel]['rerata_kab'] ?: 50.0);

        // Hitung capaian per Kompetensi/Elemen, Subelemen, dan 30 Butir Indikator
        $enrichedGroups = [];
        $weakestItems = [];

        foreach ($framework['groups'] as $grp) {
            $kodeGrp = (string) $grp['kode'];
            $directGroupScores = $activeEvidence['group_scores'][$kodeGrp] ?? [];

            $sekolahGrpPersen = null;
            $sumberPengukuran = 'belum_terukur';
            if ($directGroupScores !== []) {
                $sekolahGrpPersen = round(array_sum($directGroupScores) / count($directGroupScores), 2);
                $sumberPengukuran = 'asesmen_dimensi';
            } elseif ($hasSchoolScores) {
                $ratio = $kabMean > 0 ? ($schoolMean / $kabMean) : 1.0;
                $sekolahGrpPersen = round(min(100.0, max(0.0, (float) $grp['kab'] * $ratio)), 2);
                $sumberPengukuran = 'komposit_nilai';
            }

            $enrichedSubgroups = [];
            foreach ($grp['subgroups'] as $sub) {
                $subItems = [];
                $subSekolahVals = [];

                foreach ($sub['items'] as $item) {
                    $butir = (int) $item['butir'];
                    $directItemScores = $activeEvidence['item_scores'][$kodeGrp.':'.$butir] ?? [];

                    $itemSekolah = null;
                    if ($directItemScores !== []) {
                        $itemSekolah = round(array_sum($directItemScores) / count($directItemScores), 2);
                    } elseif ($sekolahGrpPersen !== null && (float) $grp['kab'] > 0) {
                        $itemSekolah = round(min(100.0, max(0.0, (float) $item['kab'] * ($sekolahGrpPersen / (float) $grp['kab']))), 2);
                    }

                    if ($itemSekolah !== null) {
                        $subSekolahVals[] = $itemSekolah;
                    }

                    $gapKab = $itemSekolah !== null ? round($itemSekolah - (float) $item['kab'], 2) : null;
                    $enrichedItem = array_merge($item, [
                        'sekolah' => $itemSekolah,
                        'selisih_kab' => $gapKab,
                        'perlu_penguatan' => $gapKab !== null ? $gapKab < 0 : ((float) $item['kab'] < 45.0),
                        'kode_group' => $kodeGrp,
                        'nama_group' => $grp['nama'],
                    ]);

                    $subItems[] = $enrichedItem;
                    $weakestItems[] = $enrichedItem;
                }

                $subSekolahAvg = $subSekolahVals !== []
                    ? round(array_sum($subSekolahVals) / count($subSekolahVals), 2)
                    : $sekolahGrpPersen;

                $enrichedSubgroups[] = array_merge($sub, [
                    'sekolah' => $subSekolahAvg,
                    'items' => $subItems,
                ]);
            }

            $enrichedGroups[] = array_merge($grp, [
                'sekolah' => $sekolahGrpPersen,
                'selisih_kab' => $sekolahGrpPersen !== null ? round($sekolahGrpPersen - (float) $grp['kab'], 2) : null,
                'sumber_pengukuran' => $sumberPengukuran,
                'subgroups' => $enrichedSubgroups,
            ]);
        }

        usort($weakestItems, function (array $a, array $b): int {
            $valA = $a['sekolah'] ?? $a['kab'];
            $valB = $b['sekolah'] ?? $b['kab'];

            return $valA <=> $valB;
        });

        return [
            'tahun_ajaran' => '2025/2026',
            'wilayah_provinsi' => '19 - SULAWESI SELATAN',
            'wilayah_kabkota' => '1901 - KOTA MAKASSAR',
            'jenjang' => $jenjang,
            'mapel_key' => $normalizedMapel,
            'nama_mapel' => $framework['nama_mapel'],
            'group_label' => $framework['group_label'],
            'kelas_filter' => $kelasFilter,
            'daftar_kelas' => $daftarKelas,
            'total_siswa_populasi' => $targetSiswa->count(),
            'siswa_terukur' => $activeSummary['jumlah_siswa'],
            'peserta_benchmark' => $framework['peserta'],
            'groups' => $enrichedGroups,
            'prioritas_penguatan' => array_slice($weakestItems, 0, 5),
            'statistik_mapel' => $statistikSekolah,
        ];
    }

    /**
     * Hitung ringkasan 4 kategori resmi Kemendikdasmen untuk 1 siswa (dipakai di tampilan Siswa & Ortu).
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildStudentOfficialCategories(Siswa $siswa): array
    {
        $jenjang = $this->resolveJenjang(null, $siswa->tenant_id ? (int) $siswa->tenant_id : null);
        $bench = $jenjang === 'SMP'
            ? TkaSmpFrameworkCatalog::statistikBenchmark()
            : TkaSdFrameworkCatalog::statistikBenchmark();

        $col = collect([$siswa]);
        $result = [];

        foreach (['bahasa_indonesia', 'matematika'] as $mKey) {
            $ev = $this->collectSubjectEvidence($col, $mKey);
            $score = $ev['student_scores'][$siswa->id] ?? null;
            $predikat = $score !== null ? TkaOfficialPredikat::classify($score) : null;

            $result[$mKey] = [
                'nama_mapel' => $bench[$mKey]['nama'],
                'jenjang' => $jenjang,
                'terukur' => $score !== null,
                'skor' => $score !== null ? round($score, 2) : null,
                'predikat' => $predikat,
                'narasi' => $predikat ? TkaOfficialPredikat::narasiCapaian($mKey, $predikat['key'], $jenjang) : null,
                'rerata_makassar' => $bench[$mKey]['rerata_kab'],
                'rerata_sulsel' => $bench[$mKey]['rerata_prov'],
                'rerata_nasional' => $bench[$mKey]['rerata_nas'],
            ];
        }

        return $result;
    }

    /**
     * Kumpulkan bukti nilai per siswa (0–100) dari Simulasi Adaptif TKA, Asesmen Diagnostik TKA,
     * Nilai e-Rapor, dan Nilai Harian yang cocok dengan mata uji (Bahasa Indonesia / Matematika).
     *
     * @param  Collection<int, Siswa>  $siswaList
     * @return array{
     *   student_scores: array<int, float>,
     *   group_scores: array<string, array<int, float>>,
     *   item_scores: array<string, array<int, float>>
     * }
     */
    private function collectSubjectEvidence(Collection $siswaList, string $mapelKey): array
    {
        if ($siswaList->isEmpty()) {
            return ['student_scores' => [], 'group_scores' => [], 'item_scores' => []];
        }

        $siswaIds = $siswaList->pluck('id')->map(fn ($id) => (int) $id)->all();
        $buckets = [];
        $groupScores = [];
        $itemScores = [];

        $isLiterasi = $mapelKey === 'bahasa_indonesia';

        // 1. Simulasi Adaptif TKA
        $sims = AdaptiveSimulation::query()
            ->whereIn('siswa_id', $siswaIds)
            ->where('status', 'selesai')
            ->get(['siswa_id', 'paket_kode', 'paket_judul', 'skor_akhir']);

        foreach ($sims as $sim) {
            $haystack = mb_strtolower(($sim->paket_kode ?? '').' '.($sim->paket_judul ?? ''), 'UTF-8');
            $matched = $isLiterasi
                ? (str_contains($haystack, 'literasi') || str_contains($haystack, 'bahasa') || str_contains($haystack, 'bin'))
                : (str_contains($haystack, 'numerasi') || str_contains($haystack, 'matematika') || str_contains($haystack, 'mtk'));

            if ($matched && $sim->skor_akhir !== null) {
                $buckets[(int) $sim->siswa_id][] = max(0.0, min(100.0, (float) $sim->skor_akhir));
            }
        }

        // 2. Asesmen Diagnostik TKA (Dimension & AssessmentItem)
        $assessments = StudentAssessment::with(['responses.assessmentItem.dimension'])
            ->whereIn('siswa_id', $siswaIds)
            ->get();

        foreach ($assessments as $as) {
            foreach ($as->responses as $resp) {
                $item = $resp->assessmentItem;
                $dim = $item?->dimension;
                if (! $dim) {
                    continue;
                }

                $dimText = mb_strtolower(($dim->kode_dimensi ?? '').' '.($dim->nama_dimensi ?? '').' '.($dim->kategori ?? ''), 'UTF-8');
                $matched = $isLiterasi
                    ? (str_contains($dimText, 'bin') || str_contains($dimText, 'tekstual') || str_contains($dimText, 'inferensial') || str_contains($dimText, 'apresiasi') || str_contains($dimText, 'literasi') || str_contains($dimText, 'bahasa'))
                    : (str_contains($dimText, 'mat') || str_contains($dimText, 'bilangan') || str_contains($dimText, 'aljabar') || str_contains($dimText, 'geometri') || str_contains($dimText, 'data') || str_contains($dimText, 'numerasi'));

                if (! $matched) {
                    continue;
                }

                $rawSkor = (float) $resp->skor;
                $tipeJwb = (string) ($item->tipe_jawaban ?? '');
                $norm = match (true) {
                    $rawSkor <= 4.0 && in_array($tipeJwb, ['skala_1_4', 'skala_4'], true) => ($rawSkor / 4.0) * 100.0,
                    $rawSkor <= 5.0 && $tipeJwb === 'skala_1_5' => ($rawSkor / 5.0) * 100.0,
                    default => max(0.0, min(100.0, $rawSkor)),
                };

                $buckets[(int) $as->siswa_id][] = $norm;

                if (! empty($dim->kode_dimensi)) {
                    $kodeUp = (string) preg_replace('/^T\d+-/', '', strtoupper((string) $dim->kode_dimensi));
                    $groupScores[$kodeUp][] = $norm;
                    if (! empty($item->urutan)) {
                        $itemScores[$kodeUp.':'.(int) $item->urutan][] = $norm;
                    }
                }
            }
        }

        // 3. Nilai e-Rapor (Bahasa Indonesia / Matematika)
        $semesterService = app(SemesterAktifService::class);
        $eraporRows = $semesterService->scope(NilaiErapot::query(), 'nilai_erapor')
            ->whereIn('siswa_id', $siswaIds)
            ->whereNotNull('nilai_akhir')
            ->get(['siswa_id', 'mata_pelajaran', 'nilai_akhir']);

        foreach ($eraporRows as $er) {
            $mp = mb_strtolower((string) $er->mata_pelajaran, 'UTF-8');
            $matched = $isLiterasi
                ? (str_contains($mp, 'bahasa indonesia') || $mp === 'bin' || str_contains($mp, 'b. indonesia'))
                : (str_contains($mp, 'matematika') || $mp === 'mtk');

            if ($matched && (float) $er->nilai_akhir > 0) {
                $buckets[(int) $er->siswa_id][] = max(0.0, min(100.0, (float) $er->nilai_akhir));
            }
        }

        // 4. Nilai Harian / Sumatif Guru (fallback jika belum ada e-Rapor)
        $nilaiRows = $semesterService->scope(Nilai::query(), 'nilai')
            ->whereIn('siswa_id', $siswaIds)
            ->whereNotNull('nilai')
            ->get(['siswa_id', 'mata_pelajaran', 'nilai']);

        foreach ($nilaiRows as $nl) {
            $mp = mb_strtolower((string) $nl->mata_pelajaran, 'UTF-8');
            $matched = $isLiterasi
                ? (str_contains($mp, 'bahasa indonesia') || $mp === 'bin')
                : (str_contains($mp, 'matematika') || $mp === 'mtk');

            if ($matched && (float) $nl->nilai > 0) {
                $buckets[(int) $nl->siswa_id][] = max(0.0, min(100.0, (float) $nl->nilai));
            }
        }

        $studentScores = [];
        foreach ($buckets as $sid => $vals) {
            if ($vals !== []) {
                $studentScores[(int) $sid] = round(array_sum($vals) / count($vals), 2);
            }
        }

        return [
            'student_scores' => $studentScores,
            'group_scores' => $groupScores,
            'item_scores' => $itemScores,
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function applyPlatformOverrides(string $jenjang, array $base): array
    {
        $raw = PlatformSettingService::get('tka_benchmark_overrides_'.strtolower($jenjang));
        if ($raw === '') {
            return $base;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $base;
        }

        foreach (['bahasa_indonesia', 'matematika'] as $mKey) {
            if (isset($decoded[$mKey]) && is_array($decoded[$mKey])) {
                $base[$mKey] = array_merge($base[$mKey], $decoded[$mKey]);
            }
        }

        return $base;
    }
}
