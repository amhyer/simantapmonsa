<?php

namespace App\Services\Tka\DayaSerap;

/**
 * Katalog Resmi Kerangka Kompetensi, Elemen, Subelemen, Indikator, Contoh Soal,
 * dan Benchmark Portal Hasil TKA Kemendikdasmen 2025/2026 — Jenjang SMP/MTs
 * (1901 - KOTA MAKASSAR vs 19 - SULAWESI SELATAN vs NASIONAL).
 */
final class TkaSmpFrameworkCatalog
{
    /**
     * Benchmark Statistik Nilai Resmi SMP/MTs 2025/2026.
     *
     * @return array<string, mixed>
     */
    public static function statistikBenchmark(): array
    {
        return [
            'bahasa_indonesia' => [
                'nama' => 'Bahasa Indonesia',
                'peserta_kab' => 20856,
                'sekolah_kab' => 270,
                'rerata_kab' => 62.64,
                'rerata_prov' => 57.23,
                'rerata_nas' => 61.35,
                'persentil_10' => 38.00,
                'median' => 63.33,
                'persentil_90' => 83.33,
                'standar_deviasi' => 16.92,
                'kategori_kab' => ['istimewa' => 0.84, 'baik' => 28.40, 'memadai' => 49.16, 'kurang' => 21.60],
            ],
            'matematika' => [
                'nama' => 'Matematika',
                'peserta_kab' => 20810,
                'sekolah_kab' => 270,
                'rerata_kab' => 44.85,
                'rerata_prov' => 40.90,
                'rerata_nas' => 44.12,
                'persentil_10' => 26.67,
                'median' => 43.33,
                'persentil_90' => 66.67,
                'standar_deviasi' => 14.25,
                'kategori_kab' => ['istimewa' => 0.12, 'baik' => 20.45, 'memadai' => 60.83, 'kurang' => 18.60],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function mapel(string $mapelKey): array
    {
        return $mapelKey === 'matematika' ? self::matematika() : self::bahasaIndonesia();
    }

    /**
     * Data Aktual Portal Daya Serap SMP — Bahasa Indonesia (Kota Makassar 20.856 peserta).
     *
     * @return array<string, mixed>
     */
    public static function bahasaIndonesia(): array
    {
        return [
            'jenjang' => 'SMP',
            'mapel_key' => 'bahasa_indonesia',
            'nama_mapel' => 'Bahasa Indonesia',
            'group_label' => 'Kompetensi',
            'peserta' => ['kab' => 20856, 'prov' => 136571, 'nas' => 4174000, 'sekolah_kab' => 270],
            'groups' => [
                [
                    'no' => 1,
                    'kode' => 'SMP-BIN-K1',
                    'nama' => 'Pemahaman Tekstual',
                    'kab' => 63.50,
                    'prov' => 57.44,
                    'nas' => 62.00,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAPTXB01SMP-250525-2101',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Ekosistem karst Maros-Pangkep memiliki sistem sungai bawah tanah yang menyuplai air bersih bagi kawasan sekitarnya. Pelestarian vegetasi di sekitar bukit kapur menjaga laju infiltrasi air hujan tetap optimal.',
                        'pertanyaan' => 'Makna istilah "infiltrasi" pada konteks teks ekologi tersebut adalah...',
                        'opsi' => [
                            'A. Peresapan air hujan ke dalam lapisan tanah dan batuan',
                            'B. Penguapan air permukaan menuju lapisan atmosfer',
                            'C. Pengendapan lumpur di hilir muara sungai pesisir',
                            'D. Pembekuan uap air di puncak pegunungan kapur',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Mengidentifikasi penggunaan istilah, informasi tersurat, bagan, dan latar kosakata.',
                            'kab' => 63.50, 'prov' => 57.44, 'nas' => 62.00,
                            'items' => [
                                ['butir' => 1, 'teks' => 'Mengidentifikasi makna penggunaan istilah bidang tertentu dalam teks.', 'kab' => 61.55, 'prov' => 54.96, 'nas' => 60.42],
                                ['butir' => 2, 'teks' => 'Menentukan bagan kerangka isi/informasi dalam teks.', 'kab' => 67.53, 'prov' => 62.15, 'nas' => 64.80],
                                ['butir' => 4, 'teks' => 'Mengidentifikasi informasi penting yang tersurat dalam teks.', 'kab' => 60.76, 'prov' => 54.74, 'nas' => 60.07],
                                ['butir' => 22, 'teks' => 'Menentukan kosakata yang sesuai dengan latar dalam teks fiksi/nonfiksi.', 'kab' => 64.17, 'prov' => 57.92, 'nas' => 62.73],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 2,
                    'kode' => 'SMP-BIN-K2',
                    'nama' => 'Pemahaman Inferensial',
                    'kab' => 61.94,
                    'prov' => 56.55,
                    'nas' => 60.83,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAPINF02SMP-250525-2219',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Sejak koperasi siswa menerapkan sistem peminjaman botol minum isi ulang gratis, volume sampah plastik sekali pakai di kantin SMP turun hingga 65% dalam dua bulan. Namun, petugas piket harus mencuci 120 botol setiap sore.',
                        'pertanyaan' => 'Tentukan Benar atau Salah simpulan sebab-akibat dan prediksi dari teks tersebut!',
                        'pernyataan' => [
                            'Penurunan sampah plastik berkorelasi langsung dengan penyediaan botol isi ulang.',
                            'Jika jadwal piket pencucian botol dihentikan tanpa pengganti, layanan peminjaman berisiko terhambat.',
                            'Seluruh siswa di sekolah sudah tidak pernah lagi membeli minuman di kantin.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Menjelaskan kelogisan hubungan antarperistiwa, antargagasan, dan/atau antarteks.',
                            'kab' => 63.92, 'prov' => 58.91, 'nas' => 62.66,
                            'items' => [
                                ['butir' => 5, 'teks' => 'Menjelaskan kelogisan hubungan sebab dan akibat dalam teks.', 'kab' => 65.16, 'prov' => 59.66, 'nas' => 62.41],
                                ['butir' => 8, 'teks' => 'Menjelaskan hubungan logis (sebab-akibat, perbandingan, pertentangan) dalam teks.', 'kab' => 66.43, 'prov' => 62.40, 'nas' => 64.19],
                                ['butir' => 11, 'teks' => 'Membandingkan persamaan atau perbedaan informasi dalam teks.', 'kab' => 62.03, 'prov' => 57.03, 'nas' => 62.38],
                                ['butir' => 20, 'teks' => 'Menyimpulkan perbedaan unsur intrinsik dalam teks.', 'kab' => 62.07, 'prov' => 56.54, 'nas' => 61.66],
                            ],
                        ],
                        [
                            'nama' => 'Memprediksi peristiwa & menyimpulkan ide pokok, tujuan penulis, amanat, dan makna kias.',
                            'kab' => 61.35, 'prov' => 55.90, 'nas' => 60.20,
                            'items' => [
                                ['butir' => 6, 'teks' => 'Memprediksi kemungkinan peristiwa jika ada perubahan informasi dalam teks.', 'kab' => 60.36, 'prov' => 55.93, 'nas' => 58.91],
                                ['butir' => 7, 'teks' => 'Menyimpulkan tujuan penulis dalam teks.', 'kab' => 64.63, 'prov' => 59.32, 'nas' => 62.62],
                                ['butir' => 10, 'teks' => 'Menjelaskan ide pendukung yang sesuai ide pokok dalam teks.', 'kab' => 64.75, 'prov' => 58.36, 'nas' => 63.43],
                                ['butir' => 13, 'teks' => 'Menjelaskan ide pokok atau fokus utama teks.', 'kab' => 61.71, 'prov' => 55.81, 'nas' => 60.59],
                                ['butir' => 14, 'teks' => 'Menyimpulkan isi atau substansi dalam teks.', 'kab' => 63.21, 'prov' => 58.56, 'nas' => 62.74],
                                ['butir' => 16, 'teks' => 'Menjelaskan perubahan unsur intrinsik dalam teks.', 'kab' => 60.23, 'prov' => 53.93, 'nas' => 58.37],
                                ['butir' => 17, 'teks' => 'Menyusun prediksi berdasarkan unsur intrinsik dalam teks.', 'kab' => 62.57, 'prov' => 57.52, 'nas' => 62.19],
                                ['butir' => 19, 'teks' => 'Menyusun inferensi/kesimpulan berdasarkan unsur intrinsik dalam teks.', 'kab' => 57.65, 'prov' => 51.48, 'nas' => 55.78],
                                ['butir' => 23, 'teks' => 'Menjelaskan makna bahasa kias dalam teks.', 'kab' => 59.37, 'prov' => 54.67, 'nas' => 61.19],
                                ['butir' => 24, 'teks' => 'Menentukan pesan/amanat dalam teks.', 'kab' => 63.00, 'prov' => 58.54, 'nas' => 62.52],
                                ['butir' => 25, 'teks' => 'Menentukan kerangka kronologis peristiwa dalam teks.', 'kab' => 60.13, 'prov' => 53.52, 'nas' => 57.29],
                                ['butir' => 28, 'teks' => 'Mengidentifikasi perubahan pada unsur intrinsik dalam teks.', 'kab' => 56.85, 'prov' => 50.47, 'nas' => 55.49],
                                ['butir' => 29, 'teks' => 'Menyusun kesimpulan berdasarkan unsur-unsur pendukung teks.', 'kab' => 62.79, 'prov' => 57.56, 'nas' => 62.31],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 3,
                    'kode' => 'SMP-BIN-K3',
                    'nama' => 'Evaluasi dan Apresiasi',
                    'kab' => 62.49,
                    'prov' => 57.71,
                    'nas' => 61.23,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAEVL03SMP-250525-2315',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Artikel kesehatan sekolah menyajikan grafik penurunan kasus demam berdarah dari Januari ke April, tetapi judul infografik tertulis "Lonjakan Tajam Kasus DBD Sepanjang Caturwulan Pertama".',
                        'pertanyaan' => 'Bagaimana penilaian yang tepat terhadap kesesuaian infografik dalam teks tersebut?',
                        'opsi' => [
                            'A. Judul infografik bertentangan dengan tren penurunan data pada grafik yang ditampilkan',
                            'B. Grafik dan judul sudah selaras karena sama-sama membahas penyakit menular',
                            'C. Data bulan Januari hingga April tidak termasuk periode caturwulan pertama',
                            'D. Infografik tidak memerlukan kesesuaian antara judul dan angka pada grafik',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Menilai ketepatan bahasa, pendukung visual, relevansi peristiwa, dan respons emosional.',
                            'kab' => 62.49, 'prov' => 57.71, 'nas' => 61.23,
                            'items' => [
                                ['butir' => 3, 'teks' => 'Menilai ketepatan penggunaan bahasa dalam teks.', 'kab' => 60.23, 'prov' => 55.88, 'nas' => 59.97],
                                ['butir' => 9, 'teks' => 'Menilai penggunaan bahasa (diksi, efektivitas kalimat) dalam teks.', 'kab' => 62.05, 'prov' => 57.01, 'nas' => 58.06],
                                ['butir' => 12, 'teks' => 'Menilai ketepatan antara ilustrasi dengan isi teks.', 'kab' => 63.63, 'prov' => 59.61, 'nas' => 63.39],
                                ['butir' => 15, 'teks' => 'Menilai kesesuaian pendukung visual (grafik, tabel) dalam menyampaikan topik.', 'kab' => 59.55, 'prov' => 54.63, 'nas' => 57.29],
                                ['butir' => 18, 'teks' => 'Merefleksikan peristiwa dari teks dalam kehidupan sehari-hari.', 'kab' => 61.53, 'prov' => 56.88, 'nas' => 60.17],
                                ['butir' => 21, 'teks' => 'Merefleksikan pengetahuan baru dari teks dalam kehidupan sehari-hari.', 'kab' => 65.37, 'prov' => 59.53, 'nas' => 65.55],
                                ['butir' => 26, 'teks' => 'Menentukan prediksi cerita berdasarkan rangkaian peristiwa dalam teks.', 'kab' => 64.55, 'prov' => 59.39, 'nas' => 64.90],
                                ['butir' => 27, 'teks' => 'Menentukan respons emosional berdasarkan konflik tokoh dalam teks fiksi.', 'kab' => 65.37, 'prov' => 60.97, 'nas' => 62.99],
                                ['butir' => 30, 'teks' => 'Menilai kesesuaian antara ilustrasi akhir dengan isi teks.', 'kab' => 60.16, 'prov' => 55.51, 'nas' => 58.74],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * Kerangka Matematika SMP/MTs Fase D (4 Elemen Resmi BSKAP 047/H/AN/2025).
     *
     * @return array<string, mixed>
     */
    public static function matematika(): array
    {
        return [
            'jenjang' => 'SMP',
            'mapel_key' => 'matematika',
            'nama_mapel' => 'Matematika',
            'group_label' => 'Elemen',
            'peserta' => ['kab' => 20810, 'prov' => 136120, 'nas' => 4158900, 'sekolah_kab' => 270],
            'groups' => [
                [
                    'no' => 1,
                    'kode' => 'SMP-MAT-E1',
                    'nama' => 'Bilangan',
                    'kab' => 45.60,
                    'prov' => 41.20,
                    'nas' => 44.80,
                    'contoh_soal' => [
                        'kode_soal' => '25MATBLG01SMP-000000-2401',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Peta jalur pelayaran kapal Phinisi menggunakan skala 1 : 250.000. Jarak antara Pelabuhan Paotere dan sebuah pulau kecil pada peta terukur 6 cm.',
                        'pertanyaan' => 'Berapakah jarak sebenarnya antara pelabuhan dan pulau tersebut dalam satuan kilometer?',
                        'opsi' => ['A. 1,5 km', 'B. 15 km', 'C. 25 km', 'D. 150 km'],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Bilangan Bulat, Rasional, Berpangkat & Rasio/Proporsi',
                            'kab' => 45.60, 'prov' => 41.20, 'nas' => 44.80,
                            'items' => [
                                ['butir' => 1, 'teks' => 'Menyelesaikan operasi hitung campuran bilangan bulat dan pecahan dalam konteks suhu/ketinggian.', 'kab' => 47.80, 'prov' => 43.10, 'nas' => 46.90],
                                ['butir' => 2, 'teks' => 'Menerapkan perbandingan senilai dan berbalik nilai pada masalah skala serta kecepatan.', 'kab' => 44.15, 'prov' => 39.80, 'nas' => 43.50],
                                ['butir' => 3, 'teks' => 'Menyelesaikan masalah aritmetika sosial (persentase diskon, bunga tunggal, pajak UMKM).', 'kab' => 46.20, 'prov' => 41.95, 'nas' => 45.40],
                                ['butir' => 4, 'teks' => 'Menggunakan sifat bilangan berpangkat bulat dan bentuk akar dalam perhitungan ilmiah.', 'kab' => 44.25, 'prov' => 39.95, 'nas' => 43.40],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 2,
                    'kode' => 'SMP-MAT-E2',
                    'nama' => 'Aljabar',
                    'kab' => 43.40,
                    'prov' => 39.65,
                    'nas' => 42.95,
                    'contoh_soal' => [
                        'kode_soal' => '25MATALJ02SMP-000000-2408',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Tiket masuk pameran sains pelajar dijual Rp15.000 untuk pelajar (x) dan Rp25.000 untuk umum (y). Pada hari pertama terjual 80 tiket dengan total pemasukan Rp1.500.000.',
                        'pertanyaan' => 'Tentukan Benar atau Salah pernyataan model sistem persamaan linear dua variabel berikut!',
                        'pernyataan' => [
                            'Persamaan jumlah tiket dapat ditulis x + y = 80.',
                            'Banyak tiket pelajar yang terjual adalah 50 lembar.',
                            'Banyak tiket umum yang terjual lebih banyak daripada tiket pelajar.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Pola Barisan, PLSV/PtLSV, Fungsi Linear & SPLDV',
                            'kab' => 43.40, 'prov' => 39.65, 'nas' => 42.95,
                            'items' => [
                                ['butir' => 5, 'teks' => 'Menentukan suku ke-n pola barisan konfigurasi objek dan bilangan.', 'kab' => 46.10, 'prov' => 42.05, 'nas' => 45.30],
                                ['butir' => 6, 'teks' => 'Memodelkan dan menyelesaikan persamaan serta pertidaksamaan linear satu variabel.', 'kab' => 43.80, 'prov' => 39.90, 'nas' => 43.10],
                                ['butir' => 7, 'teks' => 'Menginterpretasi gradien dan grafik fungsi linear dari situasi kontekstual.', 'kab' => 41.20, 'prov' => 37.85, 'nas' => 41.05],
                                ['butir' => 8, 'teks' => 'Menyelesaikan masalah kontekstual menggunakan Sistem Persamaan Linear Dua Variabel (SPLDV).', 'kab' => 42.50, 'prov' => 38.80, 'nas' => 42.35],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 3,
                    'kode' => 'SMP-MAT-E3',
                    'nama' => 'Geometri dan Pengukuran',
                    'kab' => 43.10,
                    'prov' => 39.40,
                    'nas' => 42.55,
                    'contoh_soal' => [
                        'kode_soal' => '25MATGEO03SMP-000000-2415',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Sebuah tangga sepanjang 5 meter disandarkan pada dinding tembok sekolah. Jarak ujung bawah tangga ke pangkal tembok di permukaan tanah datar adalah 3 meter.',
                        'pertanyaan' => 'Berapa tinggi ujung atas tangga dari permukaan tanah?',
                        'opsi' => ['A. 3,5 meter', 'B. 4,0 meter', 'C. 4,5 meter', 'D. 8,0 meter'],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Teorema Pythagoras, Kekongruenan/Kesebangunan & Bangun Ruang',
                            'kab' => 43.10, 'prov' => 39.40, 'nas' => 42.55,
                            'items' => [
                                ['butir' => 9, 'teks' => 'Menerapkan Teorema Pythagoras untuk menentukan jarak terpendek pada masalah nyata.', 'kab' => 45.90, 'prov' => 41.80, 'nas' => 45.10],
                                ['butir' => 10, 'teks' => 'Menggunakan kesebangunan segitiga/segiempat untuk menaksir tinggi objek.', 'kab' => 41.85, 'prov' => 38.10, 'nas' => 41.40],
                                ['butir' => 11, 'teks' => 'Menentukan luas permukaan dan volume bangun ruang sisi datar (prisma & limas).', 'kab' => 42.60, 'prov' => 39.05, 'nas' => 42.15],
                                ['butir' => 12, 'teks' => 'Menyelesaikan masalah kapasitas bangun ruang sisi lengkung (tabung, kerucut, bola).', 'kab' => 42.05, 'prov' => 38.65, 'nas' => 41.55],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 4,
                    'kode' => 'SMP-MAT-E4',
                    'nama' => 'Data dan Peluang',
                    'kab' => 47.30,
                    'prov' => 43.35,
                    'nas' => 46.18,
                    'contoh_soal' => [
                        'kode_soal' => '25MATDPL04SMP-000000-2425',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Rata-rata nilai matematika 9 orang siswa di kelompok belajar adalah 78. Ketika nilai 1 orang siswa susulan digabungkan, rata-rata nilai kesepuluh siswa tersebut naik menjadi 80.',
                        'pertanyaan' => 'Evaluasilah pernyataan statistik berikut berdasarkan informasi di atas!',
                        'pernyataan' => [
                            'Jumlah seluruh nilai 9 siswa awal adalah 702.',
                            'Nilai siswa yang mengikuti ujian susulan adalah 98.',
                            'Median data dipastikan sama dengan nilai siswa susulan.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Ukuran Pemusatan/Penyebaran Data & Peluang Kejadian',
                            'kab' => 47.30, 'prov' => 43.35, 'nas' => 46.18,
                            'items' => [
                                ['butir' => 13, 'teks' => 'Menganalisis perubahan rata-rata (mean), median, dan modus akibat penambahan/pengurangan data.', 'kab' => 48.40, 'prov' => 44.20, 'nas' => 47.15],
                                ['butir' => 14, 'teks' => 'Menginterpretasi diagram lingkaran, garis, dan jangkauan/kuartil data.', 'kab' => 47.90, 'prov' => 43.95, 'nas' => 46.80],
                                ['butir' => 15, 'teks' => 'Menentukan peluang empirik dan teoretik suatu kejadian sederhana.', 'kab' => 45.60, 'prov' => 41.90, 'nas' => 44.60],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
