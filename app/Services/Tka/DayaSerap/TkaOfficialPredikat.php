<?php

namespace App\Services\Tka\DayaSerap;

/**
 * Standar 4 Kategori Capaian Resmi TKA Kemendikdasmen 2025/2026
 * (Istimewa, Baik, Memadai, Kurang) beserta perhitungan statistik sebaran
 * (Rerata, Persentil 10, Median, Persentil 90, Standar Deviasi).
 */
final class TkaOfficialPredikat
{
    public const KATEGORI_URUTAN = ['istimewa', 'baik', 'memadai', 'kurang'];

    /**
     * Klasifikasi skor 0–100 ke dalam 4 predikat resmi TKA Kemendikdasmen.
     * Sesuai dokumen resmi Pusmendik 2026: Predikat tertinggi Istimewa eksklusif Nilai >= 95.
     *
     * @return array{key: string, label: string, badge_bg: string, badge_text: string, border: string}
     */
    public static function classify(float $score): array
    {
        return match (true) {
            $score >= 95.0 => [
                'key' => 'istimewa',
                'label' => 'Istimewa',
                'badge_bg' => '#DCFCE7',
                'badge_text' => '#166534',
                'border' => '#16A34A',
            ],
            $score >= 70.0 => [
                'key' => 'baik',
                'label' => 'Baik',
                'badge_bg' => '#DBEAFE',
                'badge_text' => '#1E40AF',
                'border' => '#2563EB',
            ],
            $score >= 45.0 => [
                'key' => 'memadai',
                'label' => 'Memadai',
                'badge_bg' => '#FEF3C7',
                'badge_text' => '#92400E',
                'border' => '#D97706',
            ],
            default => [
                'key' => 'kurang',
                'label' => 'Kurang',
                'badge_bg' => '#FEE2E2',
                'badge_text' => '#991B1B',
                'border' => '#DC2626',
            ],
        };
    }

    /**
     * Deskripsi naratif resmi Pusmendik Kemendikdasmen untuk Literasi & Numerasi (SD/MI & SMP/MTs).
     */
    public static function narasiCapaian(string $mapelKey, string $kategoriKey, string $jenjang = 'SD'): string
    {
        $isSmp = in_array(strtoupper($jenjang), ['SMP', 'MTS'], true);

        if ($mapelKey === 'bahasa_indonesia') {
            return match ($kategoriKey) {
                'istimewa' => $isSmp
                    ? 'Predikat Baik-Istimewa (Nilai >= 95): Murid menguasai secara unggul pemahaman tekstual, inferensial lintas teks, serta evaluasi kritis dan apresiasi sastra/nonfiksi.'
                    : 'Predikat Baik-Istimewa (Nilai >= 95): Murid menguasai secara sangat unggul seluruh kompetensi membaca, menyimpulkan makna tersirat, dan menilai relevansi serta unsur teks.',
                'baik' => $isSmp
                    ? 'Murid mampu menilai ketepatan bahasa, keakuratan pendukung visual, menyimpulkan hubungan logis sebab-akibat antarteks, serta merefleksikan isi teks dengan kehidupan nyata.'
                    : 'Murid mampu menjelaskan makna ungkapan, menilai relevansi teks dengan kehidupan sehari-hari berdasarkan pengalaman pribadi, menilai kesesuaian antarunsur teks, serta menyimpulkan respons emosional terhadap teks fiksi.',
                'memadai' => $isSmp
                    ? 'Murid mampu menyusun kerangka/bagan isi teks, menyimpulkan ide pokok, tujuan penulis, amanat, serta perubahan unsur intrinsik pada teks fiksi maupun nonfiksi.'
                    : 'Murid mampu mengidentifikasi objek melalui kosakata, menyusun ikhtisar/bagan, menyimpulkan perubahan karakter/latar, serta menyimpulkan ide pokok, amanat, tokoh, dan nilai-nilai dalam teks fiksi maupun nonfiksi.',
                default => 'Murid pada level ini baru mampu mengidentifikasi informasi yang tertulis secara jelas (tersurat) di dalam teks dan memerlukan pendampingan inferensi bacaan.',
            };
        }

        return match ($kategoriKey) {
            'istimewa' => $isSmp
                ? 'Predikat Baik-Istimewa (Nilai >= 95): Murid menguasai pemodelan aljabar, penalaran geometri-pengukuran, analisis data-peluang, dan pemecahan masalah non-rutin secara istimewa.'
                : 'Predikat Baik-Istimewa (Nilai >= 95): Murid menguasai secara sangat unggul penalaran bilangan rasional, geometri-pengukuran, serta analisis dan evaluasi penyajian data.',
            'baik' => $isSmp
                ? 'Murid mampu memodelkan persamaan/pertidaksamaan linear, menerapkan rasio & proporsi, menyelesaikan masalah bangun ruang/Pythagoras, serta menginterpretasi ukuran pemusatan dan peluang.'
                : 'Murid mampu menerapkan strategi penyelesaian untuk masalah rutin maupun non-rutin terstruktur, mengintegrasikan berbagai bentuk informasi (tabel, diagram, gambar), serta mengaitkan beberapa konsep matematika.',
            'memadai' => $isSmp
                ? 'Murid mampu menyelesaikan masalah kontekstual rutin yang melibatkan operasi bilangan rasional/bulat, bentuk aljabar sederhana, keliling-luas bangun datar, dan pembacaan diagram.'
                : 'Murid mampu menyelesaikan masalah kontekstual sederhana dengan prosedur rutin yang melibatkan bilangan bulat dan pecahan (termasuk persen dan desimal).',
            default => 'Murid baru mampu melakukan prosedur matematis sederhana dan menyelesaikan masalah kontekstual yang melibatkan satu konsep atau operasi hitung dasar.',
        };
    }

    /**
     * Hitung metrik tabel Statistik Nilai ala portal /hasiltka:
     * Rerata, Persentil 10, Median, Persentil 90, Standar Deviasi, & % 4 Kategori.
     *
     * @param  array<int, float>  $scores
     * @return array{
     *   jumlah_siswa: int,
     *   rerata: float,
     *   persentil_10: float,
     *   median: float,
     *   persentil_90: float,
     *   standar_deviasi: float,
     *   kategori_counts: array<string, int>,
     *   kategori_persen: array<string, float>
     * }
     */
    public static function summarizeScores(array $scores): array
    {
        $clean = array_values(array_map('floatval', $scores));
        sort($clean);
        $n = count($clean);

        $counts = ['istimewa' => 0, 'baik' => 0, 'memadai' => 0, 'kurang' => 0];
        if ($n === 0) {
            return [
                'jumlah_siswa' => 0,
                'rerata' => 0.0,
                'persentil_10' => 0.0,
                'median' => 0.0,
                'persentil_90' => 0.0,
                'standar_deviasi' => 0.0,
                'kategori_counts' => $counts,
                'kategori_persen' => ['istimewa' => 0.0, 'baik' => 0.0, 'memadai' => 0.0, 'kurang' => 0.0],
            ];
        }

        $sum = array_sum($clean);
        $mean = $sum / $n;

        $varianceSum = 0.0;
        foreach ($clean as $val) {
            $varianceSum += ($val - $mean) ** 2;
            $cat = self::classify($val)['key'];
            $counts[$cat]++;
        }

        $stdDev = sqrt($varianceSum / $n);

        $persen = [];
        foreach ($counts as $k => $c) {
            $persen[$k] = round(($c / $n) * 100, 2);
        }

        return [
            'jumlah_siswa' => $n,
            'rerata' => round($mean, 2),
            'persentil_10' => round(self::percentile($clean, 10), 2),
            'median' => round(self::percentile($clean, 50), 2),
            'persentil_90' => round(self::percentile($clean, 90), 2),
            'standar_deviasi' => round($stdDev, 2),
            'kategori_counts' => $counts,
            'kategori_persen' => $persen,
        ];
    }

    /**
     * @param  array<int, float>  $sorted
     */
    private static function percentile(array $sorted, float $p): float
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        if ($n === 1) {
            return $sorted[0];
        }

        $pos = ($p / 100.0) * ($n - 1);
        $lower = (int) floor($pos);
        $upper = (int) ceil($pos);
        if ($lower === $upper) {
            return $sorted[$lower];
        }

        $weight = $pos - $lower;

        return $sorted[$lower] * (1.0 - $weight) + $sorted[$upper] * $weight;
    }
}
