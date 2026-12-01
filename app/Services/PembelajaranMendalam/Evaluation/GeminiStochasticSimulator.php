<?php

namespace App\Services\PembelajaranMendalam\Evaluation;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Simulator HTTP stokastik (seeded) untuk menguji jalur penuh GeminiPembelajaranService
 * terhadap variasi respons Gemini (JSON bersih, fenced markdown, wrapper object,
 * penyimpangan skema, dan galat transien) tanpa memanggil API eksternal.
 */
class GeminiStochasticSimulator
{
    public static function register(int $seed = 20261201): void
    {
        $callCounter = 0;

        Http::fake([
            'generativelanguage.googleapis.com/*' => function (Request $request) use ($seed, &$callCounter) {
                $callCounter++;
                $prompt = (string) data_get($request->data(), 'contents.0.parts.0.text', '');
                $roll = self::deterministicRoll($seed, $callCounter);

                if ($roll === 99) {
                    return Http::response(['error' => ['message' => 'Resource exhausted (429)']], 429);
                }

                $payload = self::buildPayloadForPrompt($prompt, $roll);
                if ($payload === '__INVALID_JSON__') {
                    return self::geminiResponse('Berikut hasilnya: {tidak_valid_json');
                }

                $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
                if ($roll % 7 === 0) {
                    $encoded = "```json\n{$encoded}\n```";
                }

                return self::geminiResponse((string) $encoded);
            },
        ]);
    }

    private static function deterministicRoll(int $seed, int $index): int
    {
        $hash = crc32("{$seed}:{$index}");

        return (int) ($hash % 100);
    }

    /**
     * @return array<mixed>|string
     */
    private static function buildPayloadForPrompt(string $prompt, int $roll): array|string
    {
        if (str_contains($prompt, 'Susun Capaian Pembelajaran (CP)')) {
            if ($roll === 95) {
                return '__INVALID_JSON__';
            }
            if ($roll >= 90 && $roll <= 92) {
                return ['items' => [['elemen' => 'Bilangan', 'deskripsi' => 'Murid menunjukkan pemahaman bilangan cacah sampai 10.000.']]];
            }

            return [
                ['elemen' => 'Bilangan', 'deskripsi' => 'Murid menunjukkan pemahaman dan intuisi bilangan pada bilangan cacah sampai 10.000 dalam konteks sehari-hari.'],
                ['elemen' => 'Pengukuran', 'deskripsi' => 'Murid dapat mengukur panjang dan berat benda menggunakan satuan baku serta memahami hubungan antarsatuan.'],
            ];
        }

        if (str_contains($prompt, 'Tujuan Pembelajaran (TP) yang operasional')) {
            if ($roll === 94) {
                return [
                    ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.1', 'deskripsi' => 'Murid memahami sistem organ pernapasan manusia.'],
                    ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.2', 'deskripsi' => 'Murid mengaplikasikan pola hidup sehat untuk menjaga organ tubuh.'],
                ];
            }

            return [
                ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.1', 'deskripsi' => 'Murid memahami fungsi organ pencernaan dan pernapasan manusia.'],
                ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.2', 'deskripsi' => 'Murid menganalisis keterkaitan antar komponen ekosistem lokal.'],
                ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.3', 'deskripsi' => 'Murid mengaplikasikan pengetahuan ekosistem dalam proyek pelestarian lingkungan.'],
                ['elemen' => 'Pemahaman IPAS', 'kode_tp' => 'TP.4', 'deskripsi' => 'Murid merefleksikan dampak perilaku manusia terhadap keseimbangan ekosistem.'],
            ];
        }

        if (str_contains($prompt, 'Alur Tujuan Pembelajaran (ATP)')) {
            if ($roll >= 85 && $roll <= 90) {
                // Simulasikan halusinasi kelas_target di luar rentang Fase D (7,8,9)
                return [
                    ['id' => 101, 'urutan' => 1, 'kelas_target' => 2, 'semester_target' => 1, 'materi_pokok' => 'Bilangan Bulat', 'alokasi_jp' => 8],
                    ['id' => 102, 'urutan' => 2, 'kelas_target' => 7, 'semester_target' => 2, 'materi_pokok' => 'Operasi Bilangan', 'alokasi_jp' => 8],
                    ['id' => 103, 'urutan' => 3, 'kelas_target' => 8, 'semester_target' => 1, 'materi_pokok' => 'Aljabar Dasar', 'alokasi_jp' => 10],
                ];
            }

            return [
                ['id' => 101, 'urutan' => 1, 'kelas_target' => 7, 'semester_target' => 1, 'materi_pokok' => 'Bilangan Bulat', 'alokasi_jp' => 8],
                ['id' => 102, 'urutan' => 2, 'kelas_target' => 7, 'semester_target' => 2, 'materi_pokok' => 'Operasi Bilangan', 'alokasi_jp' => 10],
                ['id' => 103, 'urutan' => 3, 'kelas_target' => 8, 'semester_target' => 1, 'materi_pokok' => 'Aljabar Dasar', 'alokasi_jp' => 10],
            ];
        }

        if (str_contains($prompt, 'daftar isi bab buku paket')) {
            if ($roll >= 88 && $roll <= 91) {
                return ['Bab 1: Bilangan', 'Bab 2: Pecahan', 'Bab 3: Geometri'];
            }

            return [
                'Bab 1: Bilangan Cacah sampai 10.000',
                'Bab 2: Pecahan',
                'Bab 3: Pola Gambar dan Pola Bilangan',
                'Bab 4: Pengukuran Luas dan Volume',
                'Bab 5: Bangun Datar',
                'Bab 6: Piktogram dan Diagram Batang',
            ];
        }

        if (str_contains($prompt, 'Susun Program Tahunan (Prota)')) {
            if ($roll === 93) {
                return [
                    ['semester' => 1, 'tp_id' => 101, 'materi' => 'Teks Narasi', 'alokasi_jp' => 18, 'keterangan' => 'Minggu efektif semester 1'],
                ];
            }

            return [
                ['semester' => 1, 'tp_id' => 101, 'materi' => 'Aku yang Unik', 'alokasi_jp' => 18, 'keterangan' => 'Semester ganjil'],
                ['semester' => 1, 'tp_id' => 102, 'materi' => 'Buku Jendela Dunia', 'alokasi_jp' => 18, 'keterangan' => 'Semester ganjil'],
                ['semester' => 2, 'tp_id' => 103, 'materi' => 'Ekspresi Diri Melalui Hobi', 'alokasi_jp' => 20, 'keterangan' => 'Semester genap'],
            ];
        }

        if (str_contains($prompt, 'Rencana Pembelajaran Mendalam (RPM / Modul Ajar)')) {
            $base = [
                'tujuan_pembelajaran' => 'Murid mampu membandingkan dan mengurutkan pecahan senilai secara kontekstual.',
                'dimensi' => ['Penalaran Kritis', 'Kolaborasi'],
                'kesiapan_murid' => 'Sebagian murid sudah mengenal pecahan sederhana.',
                'karakteristik_materi' => 'Konsep representasi visual pecahan.',
                'lintas_disiplin' => 'Seni Budaya (membagi bidang kertas).',
                'model_pembelajaran' => 'Problem Based Learning',
                'pengalaman' => [
                    'memahami' => 'Murid mengeksplorasi potongan kertas lipat untuk menemukan pecahan senilai.',
                    'mengaplikasi' => 'Murid menyelesaikan masalah pembagian kue dalam kelompok.',
                    'merefleksi' => 'Murid menuliskan kesimpulan pola pecahan senilai.',
                ],
                'pendahuluan' => 'Apersepsi dengan konteks berbagi makanan dan penyampaian tujuan.',
                'kegiatan_inti' => 'Diskusi kelompok eksplorasi pecahan senilai dan presentasi hasil.',
                'penutup' => 'Refleksi bersama dan kuis formatif singkat.',
                'asesmen' => 'Asesmen Awal: Tanya jawab.\nAsesmen Formatif: Observasi diskusi.\nAsesmen Sumatif: Soal uraian singkat.',
                'lkpd' => 'Lembar Aktivitas: Arsirlah dua pecahan berbeda yang senilai.',
                'rubrik' => 'Skor 4: Ketepatan konsep & alasan logis.',
                'media_sumber' => 'Kertas lipat, papan pecahan, Buku SIBI.',
                'refleksi_guru' => 'Mencatat murid yang butuh bimbingan visual tambahan.',
            ];

            if ($roll >= 86 && $roll <= 89) {
                unset($base['lkpd'], $base['rubrik']);
            }

            return $base;
        }

        if (str_contains($prompt, 'Jurnal Mengajar Harian')) {
            return [
                'praktik_pedagogis' => 'Problem Based Learning (PBL)',
                'prinsip_pm' => ['Berkesadaran (Mindful)', 'Bermakna (Meaningful)', 'Menggembirakan (Joyful)'],
                'pengalaman_belajar' => ['Memahami', 'Mengaplikasi', 'Merefleksi'],
                'kegiatan' => 'Murid berlatih perkalian pecahan dengan alat peraga area model.',
                'asesmen' => 'Latihan terbimbing 5 soal kontekstual.',
                'catatan' => 'Sebagian murid masih lupa menyederhanakan pecahan akhir.',
                'tindak_lanjut' => 'Sesi klinik penyederhanaan pecahan 10 menit pada pertemuan berikutnya.',
            ];
        }

        if (str_contains($prompt, 'Rancang kegiatan Kokurikuler')) {
            return [
                'tema_judul' => 'Kompos Cerdas Sekolahku',
                'dimensi_profil' => ['Kreativitas', 'Kolaborasi', 'Kemandirian'],
                'tujuan' => 'Murid mampu mengolah sampah organik sekolah menjadi kompos bermanfaat.',
                'rangkaian_kegiatan' => "Tahap 1: Pemilahan sampah.\nTahap 2: Pembuatan komposter.\nTahap 3: Panen & refleksi.",
                'mitra' => 'Orang tua, komite sekolah, dinas lingkungan hidup.',
                'refleksi_hasil' => 'Volume sampah organik berkurang 50% dan jurnal refleksi murid terisi lengkap.',
            ];
        }

        return ['ok' => true];
    }

    private static function geminiResponse(string $text): PromiseInterface
    {
        return Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [['text' => $text]],
                ],
            ]],
        ], 200);
    }
}
