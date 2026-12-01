<?php

namespace App\Services\PembelajaranMendalam\Evaluation;

use App\Services\PembelajaranMendalam\GeminiPembelajaranService;
use App\Support\SchoolLevel;

/**
 * Definisi test suite dan validator kontrak perilaku untuk seluruh 8 fitur
 * pada GeminiPembelajaranService.
 */
class GeminiEvaluationSuite
{
    /**
     * Bangun daftar kasus uji untuk seluruh fitur atau satu fitur spesifik.
     *
     * @return array<int, array{
     *     testId: string,
     *     description: string,
     *     runner: callable(int): mixed,
     *     validator: callable(mixed): array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     * }>
     */
    public function build(
        GeminiPembelajaranService $service,
        ?int $tenantId,
        int $userId,
        string $fitur = 'all'
    ): array {
        $atpInput = [
            ['id' => 101, 'kode_tp' => 'TP.1', 'deskripsi' => 'Murid memahami konsep bilangan bulat dan garis bilangan.'],
            ['id' => 102, 'kode_tp' => 'TP.2', 'deskripsi' => 'Murid mengaplikasikan operasi bilangan bulat dalam konteks sehari-hari.'],
            ['id' => 103, 'kode_tp' => 'TP.3', 'deskripsi' => 'Murid merefleksikan strategi pemecahan masalah aljabar sederhana.'],
        ];

        $allCases = [
            'susun_cp' => [
                'testId' => 'susun_cp',
                'description' => 'Menyusun Capaian Pembelajaran (CP) terstruktur sesuai fase',
                'runner' => fn (int $run): array => $service->susunCp(
                    'Matematika',
                    'B',
                    $run % 2 === 0 ? 'Fokus penalaran numerasi kontekstual' : null,
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateCp($output),
            ],
            'susun_tp' => [
                'testId' => 'susun_tp',
                'description' => 'Menyusun 4 Tujuan Pembelajaran (TP) operasional Pembelajaran Mendalam',
                'runner' => fn (int $run): array => $service->susunTp(
                    'IPAS',
                    'C',
                    'Pemahaman IPAS',
                    4,
                    null,
                    'Murid memahami sistem organ tubuh dan ekosistem.',
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateTp($output, 4),
            ],
            'susun_atp' => [
                'testId' => 'susun_atp',
                'description' => 'Mengurutkan TP menjadi Alur Tujuan Pembelajaran (ATP) sesuai rentang kelas Fase D',
                'runner' => fn (int $run): array => $service->susunAtp(
                    'Matematika',
                    'D',
                    $atpInput,
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateAtp($output, 'D', [101, 102, 103]),
            ],
            'susun_buku' => [
                'testId' => 'susun_buku',
                'description' => 'Menyusun daftar isi bab buku paket SIBI (6-10 bab)',
                'runner' => fn (int $run): array => $service->susunDaftarIsiBuku(
                    'Matematika',
                    4,
                    'Matematika untuk SD/MI Kelas IV',
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateBuku($output),
            ],
            'susun_prota' => [
                'testId' => 'susun_prota',
                'description' => 'Menyusun Program Tahunan (Prota) lintas semester 1 & 2',
                'runner' => fn (int $run): array => $service->susunProta(
                    'Bahasa Indonesia',
                    5,
                    54,
                    54,
                    $atpInput,
                    "Bab 1: Aku yang Unik\nBab 2: Buku Jendela Dunia",
                    null,
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateProta($output),
            ],
            'susun_rpm' => [
                'testId' => 'susun_rpm',
                'description' => 'Menyusun Modul Ajar / RPM lengkap dengan triad PM, LKPD, dan rubrik',
                'runner' => fn (int $run): array => $service->susunModulAjarRpm(
                    'Matematika',
                    5,
                    'Pecahan Senilai',
                    'Murid mampu membandingkan dan mengurutkan pecahan senilai.',
                    'Problem Based Learning',
                    true,
                    null,
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateRpm($output, true),
            ],
            'susun_jurnal' => [
                'testId' => 'susun_jurnal',
                'description' => 'Menyusun Jurnal Mengajar Harian berbasis Pembelajaran Mendalam',
                'runner' => fn (int $run): array => $service->susunJurnalMengajar(
                    'Matematika',
                    '5A',
                    'Perkalian Pecahan',
                    'Sebagian murid masih kesulitan menyederhanakan hasil perkalian.',
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateJurnal($output),
            ],
            'susun_kokurikuler' => [
                'testId' => 'susun_kokurikuler',
                'description' => 'Merancang kegiatan Kokurikuler berbasis 8 Dimensi Profil Lulusan',
                'runner' => fn (int $run): array => $service->susunKokurikuler(
                    5,
                    'Pengelolaan Sampah Organik Sekolah',
                    'kolaboratif_lintas_disiplin',
                    $tenantId,
                    $userId
                ),
                'validator' => fn (mixed $output): array => $this->validateKokurikuler($output),
            ],
        ];

        if ($fitur !== 'all' && isset($allCases[$fitur])) {
            return [$allCases[$fitur]];
        }

        return array_values($allCases);
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateCp(mixed $output): array
    {
        if (! is_array($output) || $output === []) {
            return $this->verdict(['empty_or_invalid_output'], 0, 3, 'Keluaran CP kosong.');
        }

        $behaviors = ['non_empty_result'];
        $validItems = 0;
        $meaningfulItems = 0;

        foreach ($output as $row) {
            if (is_array($row) && trim((string) ($row['elemen'] ?? '')) !== '' && trim((string) ($row['deskripsi'] ?? '')) !== '') {
                $validItems++;
                if (mb_strlen(trim((string) $row['deskripsi'])) >= 25) {
                    $meaningfulItems++;
                }
            }
        }

        if ($validItems === count($output)) {
            $behaviors[] = 'valid_item_schema';
        }
        if ($meaningfulItems === count($output)) {
            $behaviors[] = 'meaningful_description';
        }

        $checksPassed = count($behaviors);

        return $this->verdict($behaviors, $checksPassed, 3, $checksPassed === 3 ? null : 'Sebagian item CP tidak lengkap.');
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateTp(mixed $output, int $expectedCount): array
    {
        if (! is_array($output) || $output === []) {
            return $this->verdict(['empty_or_invalid_output'], 0, 4, 'Keluaran TP kosong.');
        }

        $behaviors = ['non_empty_result'];
        if (count($output) === $expectedCount) {
            $behaviors[] = 'exact_count_match';
        }

        $validSchema = 0;
        $operational = 0;
        foreach ($output as $row) {
            $desk = trim((string) ($row['deskripsi'] ?? ''));
            if (trim((string) ($row['elemen'] ?? '')) !== '' && trim((string) ($row['kode_tp'] ?? '')) !== '' && $desk !== '') {
                $validSchema++;
            }
            if (preg_match('/\b(murid|peserta didik|memahami|mengaplikasi|merefleksi|menganalisis|menyelesaikan)\b/i', $desk) === 1) {
                $operational++;
            }
        }

        if ($validSchema === count($output)) {
            $behaviors[] = 'valid_item_schema';
        }
        if ($operational === count($output)) {
            $behaviors[] = 'deep_learning_aligned';
        }

        return $this->verdict($behaviors, count($behaviors), 4, count($behaviors) === 4 ? null : 'Jumlah atau kata kerja operasional TP belum sesuai.');
    }

    /**
     * @param  array<int, int>  $expectedIds
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateAtp(mixed $output, string $fase, array $expectedIds): array
    {
        if (! is_array($output) || $output === []) {
            return $this->verdict(['empty_or_invalid_output'], 0, 4, 'Keluaran ATP kosong.');
        }

        $behaviors = [];
        $returnedIds = array_map(fn ($r): int => (int) ($r['id'] ?? 0), $output);
        $missing = array_diff($expectedIds, $returnedIds);
        if ($missing === []) {
            $behaviors[] = 'all_input_ids_preserved';
        }

        $validKelasList = SchoolLevel::kelasUntukFase($fase);
        $kelasValid = true;
        $semValid = true;
        $jpValid = true;

        foreach ($output as $row) {
            if (! in_array((int) ($row['kelas_target'] ?? 0), $validKelasList, true)) {
                $kelasValid = false;
            }
            if (! in_array((int) ($row['semester_target'] ?? 0), [1, 2], true)) {
                $semValid = false;
            }
            if ((int) ($row['alokasi_jp'] ?? 0) <= 0 || trim((string) ($row['materi_pokok'] ?? '')) === '') {
                $jpValid = false;
            }
        }

        if ($kelasValid) {
            $behaviors[] = 'valid_fase_kelas_target';
        }
        if ($semValid) {
            $behaviors[] = 'valid_semester_target';
        }
        if ($jpValid) {
            $behaviors[] = 'valid_alokasi_jp';
        }

        return $this->verdict(
            $behaviors === [] ? ['schema_mismatch'] : $behaviors,
            count($behaviors),
            4,
            count($behaviors) === 4 ? null : 'ATP memiliki ID hilang atau kelas_target di luar rentang fase.'
        );
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateBuku(mixed $output): array
    {
        if (! is_array($output) || $output === []) {
            return $this->verdict(['empty_or_invalid_output'], 0, 3, 'Daftar isi buku kosong.');
        }

        $behaviors = ['non_empty_result'];
        $count = count($output);
        if ($count >= 6 && $count <= 10) {
            $behaviors[] = 'expected_chapter_count';
        }

        $allStrings = count(array_filter($output, fn ($s): bool => is_string($s) && trim($s) !== '')) === $count;
        if ($allStrings) {
            $behaviors[] = 'all_strings_non_empty';
        }

        return $this->verdict($behaviors, count($behaviors), 3, count($behaviors) === 3 ? null : "Jumlah bab ({$count}) di luar rentang 6-10.");
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateProta(mixed $output): array
    {
        if (! is_array($output) || $output === []) {
            return $this->verdict(['empty_or_invalid_output'], 0, 4, 'Keluaran Prota kosong.');
        }

        $behaviors = ['non_empty_result'];
        $semesters = array_unique(array_map(fn ($r): int => (int) ($r['semester'] ?? 0), $output));
        if (in_array(1, $semesters, true) && in_array(2, $semesters, true)) {
            $behaviors[] = 'covers_both_semesters';
        }

        $validItems = 0;
        $totalJp = 0;
        foreach ($output as $row) {
            $jp = (int) ($row['alokasi_jp'] ?? 0);
            if (trim((string) ($row['materi'] ?? '')) !== '' && $jp > 0) {
                $validItems++;
                $totalJp += $jp;
            }
        }

        if ($validItems === count($output)) {
            $behaviors[] = 'valid_item_schema';
        }
        if ($totalJp >= 20) {
            $behaviors[] = 'jp_allocation_present';
        }

        return $this->verdict($behaviors, count($behaviors), 4, count($behaviors) === 4 ? null : 'Prota belum mencakup dua semester atau alokasi JP tidak lengkap.');
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateRpm(mixed $output, bool $expectLkpd): array
    {
        if (! is_array($output) || array_is_list($output)) {
            return $this->verdict(['invalid_object_shape'], 0, 5, 'RPM harus berupa JSON object.');
        }

        $behaviors = ['valid_object_schema'];
        if (
            trim((string) data_get($output, 'pengalaman.memahami', '')) !== ''
            && trim((string) data_get($output, 'pengalaman.mengaplikasi', '')) !== ''
            && trim((string) data_get($output, 'pengalaman.merefleksi', '')) !== ''
        ) {
            $behaviors[] = 'has_deep_learning_triad';
        }

        if (
            trim((string) ($output['pendahuluan'] ?? '')) !== ''
            && trim((string) ($output['kegiatan_inti'] ?? '')) !== ''
            && trim((string) ($output['penutup'] ?? '')) !== ''
        ) {
            $behaviors[] = 'has_lesson_phases';
        }

        if (trim((string) ($output['asesmen'] ?? '')) !== '' && is_array($output['dimensi'] ?? null) && $output['dimensi'] !== []) {
            $behaviors[] = 'has_assessment';
        }

        if (! $expectLkpd || (trim((string) ($output['lkpd'] ?? '')) !== '' && trim((string) ($output['rubrik'] ?? '')) !== '')) {
            $behaviors[] = 'has_lkpd_and_rubrik';
        }

        return $this->verdict($behaviors, count($behaviors), 5, count($behaviors) === 5 ? null : 'Struktur RPM/LKPD/Rubrik belum lengkap.');
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateJurnal(mixed $output): array
    {
        if (! is_array($output) || array_is_list($output)) {
            return $this->verdict(['invalid_object_shape'], 0, 3, 'Jurnal harus berupa JSON object.');
        }

        $behaviors = ['valid_object_schema'];
        if (
            is_array($output['prinsip_pm'] ?? null) && $output['prinsip_pm'] !== []
            && is_array($output['pengalaman_belajar'] ?? null) && $output['pengalaman_belajar'] !== []
        ) {
            $behaviors[] = 'has_pm_principles';
        }

        if (
            trim((string) ($output['kegiatan'] ?? '')) !== ''
            && trim((string) ($output['asesmen'] ?? '')) !== ''
            && trim((string) ($output['tindak_lanjut'] ?? '')) !== ''
        ) {
            $behaviors[] = 'has_reflection_and_followup';
        }

        return $this->verdict($behaviors, count($behaviors), 3, count($behaviors) === 3 ? null : 'Field prinsip PM atau tindak lanjut jurnal belum lengkap.');
    }

    /**
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function validateKokurikuler(mixed $output): array
    {
        if (! is_array($output) || array_is_list($output)) {
            return $this->verdict(['invalid_object_shape'], 0, 3, 'Kokurikuler harus berupa JSON object.');
        }

        $behaviors = ['valid_object_schema'];
        if (is_array($output['dimensi_profil'] ?? null) && $output['dimensi_profil'] !== []) {
            $behaviors[] = 'has_dimensi_profil';
        }

        if (
            trim((string) ($output['tema_judul'] ?? '')) !== ''
            && trim((string) ($output['tujuan'] ?? '')) !== ''
            && trim((string) ($output['rangkaian_kegiatan'] ?? '')) !== ''
        ) {
            $behaviors[] = 'has_activity_stages';
        }

        return $this->verdict($behaviors, count($behaviors), 3, count($behaviors) === 3 ? null : 'Field dimensi profil atau rangkaian kegiatan kokurikuler belum lengkap.');
    }

    /**
     * @param  array<int, string>  $behaviors
     * @return array{passed: bool, score: float, actualBehaviors: array<int, string>, notes?: string}
     */
    private function verdict(array $behaviors, int $passedCount, int $totalChecks, ?string $notes = null): array
    {
        $score = $totalChecks > 0 ? round($passedCount / $totalChecks, 4) : 0.0;
        $result = [
            'passed' => $passedCount === $totalChecks && $totalChecks > 0,
            'score' => $score,
            'actualBehaviors' => $behaviors,
        ];

        if ($notes !== null) {
            $result['notes'] = $notes;
        }

        return $result;
    }
}
