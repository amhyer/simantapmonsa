<?php

namespace App\Services\Tka\DayaSerap;

/**
 * Katalog Resmi Kerangka Kompetensi, Elemen, Subelemen, 30 Indikator, Contoh Soal,
 * dan Benchmark Aktual Portal Hasil TKA Kemendikdasmen 2025/2026 — Jenjang SD/MI
 * (1901 - KOTA MAKASSAR vs 19 - SULAWESI SELATAN vs NASIONAL).
 */
final class TkaSdFrameworkCatalog
{
    /**
     * Benchmark Statistik Nilai Resmi SD 2025/2026 (/hasiltka).
     *
     * @return array<string, mixed>
     */
    public static function statistikBenchmark(): array
    {
        return [
            'bahasa_indonesia' => [
                'nama' => 'Bahasa Indonesia',
                'peserta_kab' => 21963,
                'sekolah_kab' => 559,
                'rerata_kab' => 62.30,
                'rerata_prov' => 56.55,
                'rerata_nas' => 60.15,
                'persentil_10' => 36.67,
                'median' => 63.33,
                'persentil_90' => 83.33,
                'standar_deviasi' => 17.64,
                'kategori_kab' => ['istimewa' => 0.76, 'baik' => 26.78, 'memadai' => 48.73, 'kurang' => 23.74],
            ],
            'matematika' => [
                'nama' => 'Matematika',
                'peserta_kab' => 21949,
                'sekolah_kab' => 559,
                'rerata_kab' => 43.61,
                'rerata_prov' => 40.23,
                'rerata_nas' => 43.45,
                'persentil_10' => 26.67,
                'median' => 43.33,
                'persentil_90' => 63.33,
                'standar_deviasi' => 13.86,
                'kategori_kab' => ['istimewa' => 0.06, 'baik' => 19.12, 'memadai' => 61.77, 'kurang' => 19.05],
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
     * @return array<string, mixed>
     */
    public static function bahasaIndonesia(): array
    {
        return [
            'jenjang' => 'SD',
            'mapel_key' => 'bahasa_indonesia',
            'nama_mapel' => 'Bahasa Indonesia',
            'group_label' => 'Kompetensi',
            'peserta' => ['kab' => 21986, 'prov' => 151744, 'nas' => 4456503, 'sekolah_kab' => 559],
            'groups' => [
                [
                    'no' => 1,
                    'kode' => 'SD-BIN-K1',
                    'nama' => 'Pemahaman Tekstual',
                    'kab' => 60.89,
                    'prov' => 54.90,
                    'nas' => 59.47,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAPTXB01SD-250525-1101',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Hutan mangrove di pesisir Kota Makassar berperan menahan abrasi air laut sekaligus menjadi tempat berkembang biak kepiting bakau dan udang kecil. Warga sekitar menanam bibit bakau setiap akhir pekan untuk menjaga garis pantai tetap aman.',
                        'pertanyaan' => 'Berdasarkan teks tersebut, apa manfaat langsung hutan mangrove bagi garis pantai?',
                        'opsi' => [
                            'A. Menahan pengikisan pantai akibat gelombang air laut (abrasi)',
                            'B. Mengubah air laut yang asin menjadi air tawar siap minum',
                            'C. Menghentikan hembusan angin kencang di tengah lautan lepas',
                            'D. Menggantikan fungsi perahu nelayan saat mencari kepiting',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Menyusun kembali informasi dari teks dalam bentuk ikhtisar/bagan.',
                            'kab' => 55.49, 'prov' => 49.62, 'nas' => 54.51,
                            'items' => [
                                ['butir' => 1, 'teks' => 'Menentukan bagan kerangka isi/informasi dalam teks.', 'kab' => 55.49, 'prov' => 49.62, 'nas' => 54.51],
                            ],
                        ],
                        [
                            'nama' => 'Mengidentifikasi informasi tersurat dalam teks.',
                            'kab' => 62.02, 'prov' => 56.00, 'nas' => 60.36,
                            'items' => [
                                ['butir' => 9, 'teks' => 'Menentukan informasi tersurat pada teks.', 'kab' => 63.38, 'prov' => 58.61, 'nas' => 63.25],
                                ['butir' => 11, 'teks' => 'Menentukan informasi tersurat pada teks informasi.', 'kab' => 59.14, 'prov' => 51.79, 'nas' => 56.51],
                                ['butir' => 12, 'teks' => 'Menentukan informasi tersurat dalam teks.', 'kab' => 65.29, 'prov' => 61.60, 'nas' => 64.43],
                                ['butir' => 13, 'teks' => 'Menentukan fakta eksplisit yang terdapat pada teks.', 'kab' => 60.19, 'prov' => 53.47, 'nas' => 59.20],
                                ['butir' => 19, 'teks' => 'Menentukan informasi tersurat pada teks narasi/informasi.', 'kab' => 65.91, 'prov' => 59.38, 'nas' => 63.36],
                                ['butir' => 28, 'teks' => 'Menentukan rincian informasi tersurat dalam teks.', 'kab' => 58.22, 'prov' => 51.14, 'nas' => 55.41],
                            ],
                        ],
                        [
                            'nama' => 'Mengidentifikasi objek berdasarkan kosakata yang digunakan dalam teks fiksi atau nonfiksi.',
                            'kab' => 59.47, 'prov' => 53.58, 'nas' => 59.10,
                            'items' => [
                                ['butir' => 25, 'teks' => 'Menentukan kosakata yang sesuai dengan objek dalam teks.', 'kab' => 59.47, 'prov' => 53.58, 'nas' => 59.10],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 2,
                    'kode' => 'SD-BIN-K2',
                    'nama' => 'Pemahaman Inferensial',
                    'kab' => 61.73,
                    'prov' => 55.27,
                    'nas' => 58.83,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAPINF02SD-250525-1207',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Raka menatap sepatunya yang basah kuyup sambil tersenyum lega. Meski harus berjalan memutar melewati gang sempit agar buku perpustakaan di dalam tas plastiknya tidak terkena hujan, buku itu kembali ke meja Bu Guru tanpa satu halaman pun yang lembap.',
                        'pertanyaan' => 'Tentukan Benar atau Salah kesimpulan sifat tokoh Raka berdasarkan cerita tersebut!',
                        'pernyataan' => [
                            'Raka bertanggung jawab menjaga barang pinjaman perpustakaan.',
                            'Raka mudah menyerah ketika turun hujan deras di jalan.',
                            'Raka mendahulukan keutuhan buku dibanding kenyamanan dirinya sendiri.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Menjelaskan makna ungkapan yang digunakan dalam teks.',
                            'kab' => 60.81, 'prov' => 53.96, 'nas' => 57.92,
                            'items' => [
                                ['butir' => 2, 'teks' => 'Menentukan makna ungkapan dalam teks.', 'kab' => 62.67, 'prov' => 55.53, 'nas' => 58.46],
                                ['butir' => 7, 'teks' => 'Menjelaskan makna ungkapan atau idiom dalam teks.', 'kab' => 56.89, 'prov' => 50.45, 'nas' => 54.55],
                                ['butir' => 22, 'teks' => 'Menentukan makna ungkapan/peribahasa sederhana dalam teks.', 'kab' => 62.87, 'prov' => 55.89, 'nas' => 60.75],
                            ],
                        ],
                        [
                            'nama' => 'Menyimpulkan ide pokok, gagasan pendukung, amanat, tokoh, peristiwa, dan/atau nilai-nilai dalam teks.',
                            'kab' => 61.88, 'prov' => 55.68, 'nas' => 59.20,
                            'items' => [
                                ['butir' => 4, 'teks' => 'Menyusun kesimpulan untuk menentukan relevansi isi dalam teks.', 'kab' => 64.13, 'prov' => 57.17, 'nas' => 62.12],
                                ['butir' => 6, 'teks' => 'Menyimpulkan nilai-nilai yang terdapat dalam teks.', 'kab' => 64.80, 'prov' => 60.81, 'nas' => 64.56],
                                ['butir' => 10, 'teks' => 'Menyusun inferensi atau kesimpulan isi dalam teks.', 'kab' => 64.49, 'prov' => 57.50, 'nas' => 60.98],
                                ['butir' => 14, 'teks' => 'Menyusun kesimpulan berdasarkan unsur intrinsik dalam teks.', 'kab' => 62.35, 'prov' => 55.81, 'nas' => 59.25],
                                ['butir' => 16, 'teks' => 'Menjelaskan ide pokok atau fokus utama teks.', 'kab' => 61.59, 'prov' => 55.21, 'nas' => 58.00],
                                ['butir' => 17, 'teks' => 'Menyimpulkan isi atau substansi dalam teks.', 'kab' => 62.85, 'prov' => 56.29, 'nas' => 59.84],
                                ['butir' => 20, 'teks' => 'Menyimpulkan perasaan dan sifat tokoh dalam teks.', 'kab' => 54.97, 'prov' => 49.00, 'nas' => 52.72],
                                ['butir' => 29, 'teks' => 'Menyimpulkan sifat atau karakter tokoh dalam teks.', 'kab' => 59.87, 'prov' => 53.63, 'nas' => 56.16],
                            ],
                        ],
                        [
                            'nama' => 'Menyimpulkan perubahan sederhana pada objek, karakter, dan/atau latar dalam teks fiksi atau nonfiksi.',
                            'kab' => 62.23, 'prov' => 55.51, 'nas' => 58.74,
                            'items' => [
                                ['butir' => 5, 'teks' => 'Menyimpulkan perbedaan informasi dalam teks.', 'kab' => 65.93, 'prov' => 59.29, 'nas' => 61.47],
                                ['butir' => 23, 'teks' => 'Menyimpulkan perubahan karakter atau watak tokoh dalam teks.', 'kab' => 64.13, 'prov' => 56.76, 'nas' => 60.17],
                                ['butir' => 26, 'teks' => 'Menyimpulkan perubahan karakter tokoh dalam teks.', 'kab' => 56.63, 'prov' => 50.49, 'nas' => 54.58],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 3,
                    'kode' => 'SD-BIN-K3',
                    'nama' => 'Evaluasi dan Apresiasi',
                    'kab' => 64.60,
                    'prov' => 60.30,
                    'nas' => 62.96,
                    'contoh_soal' => [
                        'kode_soal' => '25BINUTAEVL03SD-250525-1318',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Poster sekolah menampilkan judul "Hemat Listrik Mulai dari Kelas Kita!" disertai gambar siswa mematikan lampu dan kipas angin saat jam istirahat di halaman sekolah.',
                        'pertanyaan' => 'Nilaiah kesesuaian antara unsur visual, judul, dan penerapan pesan poster tersebut!',
                        'pernyataan' => [
                            'Ilustrasi siswa mematikan lampu saat keluar kelas selaras dengan judul poster.',
                            'Pesan poster dapat langsung diterapkan murid setiap jam istirahat di sekolah.',
                            'Poster tersebut mengajak siswa menyalakan seluruh lampu pada siang hari.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Menilai kesesuaian antarunsur dan/atau antarinformasi dalam teks.',
                            'kab' => 65.06, 'prov' => 61.26, 'nas' => 63.62,
                            'items' => [
                                ['butir' => 3, 'teks' => 'Menentukan kesesuaian antara judul dengan isi teks.', 'kab' => 63.19, 'prov' => 59.84, 'nas' => 62.59],
                                ['butir' => 18, 'teks' => 'Menilai kesesuaian antara ilustrasi dengan isi teks.', 'kab' => 66.92, 'prov' => 62.67, 'nas' => 64.66],
                            ],
                        ],
                        [
                            'nama' => 'Menilai relevansi peristiwa dalam teks dengan kehidupan sehari-hari berdasarkan pengalaman atau pengetahuan pribadi.',
                            'kab' => 64.45, 'prov' => 59.68, 'nas' => 62.37,
                            'items' => [
                                ['butir' => 8, 'teks' => 'Merefleksi peristiwa/kejadian dalam teks dengan kehidupan sehari-hari.', 'kab' => 57.58, 'prov' => 51.17, 'nas' => 55.50],
                                ['butir' => 15, 'teks' => 'Merefleksikan pengetahuan baru dari teks dalam kehidupan sehari-hari.', 'kab' => 63.67, 'prov' => 59.74, 'nas' => 61.99],
                                ['butir' => 21, 'teks' => 'Merefleksikan penerapan informasi teks dalam keseharian.', 'kab' => 67.15, 'prov' => 63.08, 'nas' => 65.39],
                                ['butir' => 24, 'teks' => 'Merefleksikan nilai-nilai keteladanan dalam teks.', 'kab' => 69.37, 'prov' => 64.72, 'nas' => 66.57],
                            ],
                        ],
                        [
                            'nama' => 'Menyimpulkan respons emosional terhadap unsur teks fiksi.',
                            'kab' => 64.45, 'prov' => 60.60, 'nas' => 63.47,
                            'items' => [
                                ['butir' => 27, 'teks' => 'Menentukan respons emosional terhadap peristiwa/konflik yang dialami tokoh.', 'kab' => 64.94, 'prov' => 60.85, 'nas' => 63.57],
                                ['butir' => 30, 'teks' => 'Menentukan respons emosional dari peristiwa/konflik dalam teks.', 'kab' => 63.97, 'prov' => 60.35, 'nas' => 63.37],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function matematika(): array
    {
        return [
            'jenjang' => 'SD',
            'mapel_key' => 'matematika',
            'nama_mapel' => 'Matematika',
            'group_label' => 'Elemen',
            'peserta' => ['kab' => 21535, 'prov' => 150001, 'nas' => 4412176, 'sekolah_kab' => 531],
            'groups' => [
                [
                    'no' => 1,
                    'kode' => 'SD-MAT-E1',
                    'nama' => 'Bilangan',
                    'kab' => 42.83,
                    'prov' => 39.46,
                    'nas' => 43.11,
                    'contoh_soal' => [
                        'kode_soal' => '25MATBLGBRSM61SD-000000-1407',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Empat kemasan bahan kue mencantumkan berat: Tepung Terigu 0,75 kg; Gula Pasir 4/5 kg; Mentega 65%; dan Cokelat Bubuk 3/4 kg dari takaran 1 kg.',
                        'pertanyaan' => 'Tentukan Benar atau Salah perbandingan urutan berat bahan kue berikut!',
                        'pernyataan' => [
                            'Berat Tepung Terigu (0,75 kg) sama nilainya dengan Cokelat Bubuk (3/4 kg).',
                            'Gula Pasir (4/5 kg) merupakan bahan yang paling berat di antara keempat bahan.',
                            'Mentega (65% kg) lebih berat daripada Tepung Terigu (0,75 kg).',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Bilangan Rasional & Operasi Bilangan Cacah',
                            'kab' => 42.83, 'prov' => 39.46, 'nas' => 43.11,
                            'items' => [
                                ['butir' => 1, 'teks' => 'Menentukan representasi pecahan dari bagian suatu objek utuh.', 'kab' => 40.65, 'prov' => 36.55, 'nas' => 38.82],
                                ['butir' => 2, 'teks' => 'Mengurutkan beberapa bilangan yang dinyatakan dalam bentuk berbeda (cacah, pecahan, desimal, persen).', 'kab' => 37.21, 'prov' => 34.16, 'nas' => 37.67],
                                ['butir' => 3, 'teks' => 'Membandingkan dan mengurutkan pecahan, bilangan cacah, desimal, serta persentase.', 'kab' => 38.29, 'prov' => 34.53, 'nas' => 38.94],
                                ['butir' => 4, 'teks' => 'Menggunakan operasi bilangan cacah (maks. empat angka) dan menyatakannya dalam berbagai bentuk.', 'kab' => 45.25, 'prov' => 42.46, 'nas' => 44.42],
                                ['butir' => 5, 'teks' => 'Memodelkan masalah kontekstual ke dalam kalimat matematika bilangan cacah.', 'kab' => 45.22, 'prov' => 40.66, 'nas' => 44.50],
                                ['butir' => 6, 'teks' => 'Menentukan hasil operasi hitung campuran yang melibatkan pecahan dan bilangan asli.', 'kab' => 45.31, 'prov' => 41.59, 'nas' => 44.72],
                                ['butir' => 7, 'teks' => 'Mengevaluasi kebenaran hasil operasi aritmetika bilangan cacah pada diagram alir.', 'kab' => 41.14, 'prov' => 37.76, 'nas' => 40.20],
                                ['butir' => 8, 'teks' => 'Menyelesaikan persamaan sederhana menggunakan operasi penjumlahan atau pengurangan (tipe 1).', 'kab' => 45.08, 'prov' => 40.97, 'nas' => 44.74],
                                ['butir' => 9, 'teks' => 'Menyelesaikan persamaan sederhana menggunakan operasi penjumlahan atau pengurangan (tipe 2).', 'kab' => 45.41, 'prov' => 42.31, 'nas' => 42.71],
                                ['butir' => 10, 'teks' => 'Menyelesaikan persamaan sederhana menggunakan berbagai bentuk operasi bilangan.', 'kab' => 40.89, 'prov' => 38.84, 'nas' => 44.42],
                                ['butir' => 11, 'teks' => 'Mengevaluasi informasi persamaan sederhana (+, -, x, :).', 'kab' => 41.32, 'prov' => 38.47, 'nas' => 47.43],
                                ['butir' => 12, 'teks' => 'Menentukan KPK dan FPB dari informasi masalah kontekstual.', 'kab' => 48.20, 'prov' => 45.28, 'nas' => 48.76],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 2,
                    'kode' => 'SD-MAT-E2',
                    'nama' => 'Geometri dan Pengukuran',
                    'kab' => 42.22,
                    'prov' => 39.73,
                    'nas' => 41.91,
                    'contoh_soal' => [
                        'kode_soal' => '25MATGEOPGK61SD-000000-1422',
                        'bentuk' => 'Pilihan Ganda',
                        'wacana' => 'Sebuah taman sekolah berbentuk persegi panjang memiliki keliling 36 meter. Jika lebar taman tersebut adalah 7 meter, petugas sekolah ingin menanami seluruh permukaan taman dengan rumput gajah mini.',
                        'pertanyaan' => 'Berapakah luas permukaan taman sekolah yang akan ditanami rumput tersebut?',
                        'opsi' => [
                            'A. 77 meter persegi',
                            'B. 84 meter persegi',
                            'C. 110 meter persegi',
                            'D. 252 meter persegi',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Objek Geometri',
                            'kab' => 42.49, 'prov' => 39.90, 'nas' => 41.74,
                            'items' => [
                                ['butir' => 13, 'teks' => 'Membedakan ciri-ciri berbagai jenis bangun datar.', 'kab' => 43.51, 'prov' => 40.28, 'nas' => 42.84],
                                ['butir' => 14, 'teks' => 'Mengidentifikasi berbagai bangun datar penyusun suatu bangun segi banyak.', 'kab' => 41.18, 'prov' => 38.24, 'nas' => 40.92],
                                ['butir' => 15, 'teks' => 'Menyelesaikan masalah konstruksi bangun ruang dan visualisasi spasial (depan, atas, samping).', 'kab' => 44.56, 'prov' => 40.91, 'nas' => 41.60],
                                ['butir' => 23, 'teks' => 'Mengidentifikasi bentuk gambar benda berdasarkan ciri segiempat, segitiga, segibanyak, dan lingkaran.', 'kab' => 40.72, 'prov' => 40.18, 'nas' => 41.60],
                            ],
                        ],
                        [
                            'nama' => 'Subelemen: Pengukuran',
                            'kab' => 42.10, 'prov' => 39.66, 'nas' => 41.98,
                            'items' => [
                                ['butir' => 16, 'teks' => 'Mengidentifikasi kelogisan penggunaan satuan baku panjang dalam masalah pengukuran.', 'kab' => 41.20, 'prov' => 39.49, 'nas' => 39.85],
                                ['butir' => 17, 'teks' => 'Menentukan representasi visual dari volume benda menggunakan satuan baku.', 'kab' => 43.22, 'prov' => 42.07, 'nas' => 42.28],
                                ['butir' => 18, 'teks' => 'Menentukan representasi kesetimbangan neraca berdasarkan perbandingan berat benda.', 'kab' => 41.40, 'prov' => 38.86, 'nas' => 41.33],
                                ['butir' => 19, 'teks' => 'Menentukan durasi suatu aktivitas berdasarkan keterangan waktu pada jam analog.', 'kab' => 47.55, 'prov' => 43.67, 'nas' => 47.78],
                                ['butir' => 20, 'teks' => 'Menghitung keliling bangun datar segi banyak tidak beraturan.', 'kab' => 41.42, 'prov' => 38.87, 'nas' => 43.89],
                                ['butir' => 21, 'teks' => 'Menentukan luas bangun datar segi banyak gabungan beberapa segitiga.', 'kab' => 42.97, 'prov' => 40.32, 'nas' => 43.26],
                                ['butir' => 22, 'teks' => 'Menggunakan konsep keliling atau luas persegi/persegi panjang dalam menyelesaikan permasalahan.', 'kab' => 37.92, 'prov' => 35.60, 'nas' => 37.75],
                                ['butir' => 24, 'teks' => 'Menganalisis/mengevaluasi pernyataan konsep pengukuran panjang dan berat satuan baku.', 'kab' => 37.38, 'prov' => 34.82, 'nas' => 35.64],
                                ['butir' => 25, 'teks' => 'Menentukan besar sudut yang terbentuk dari ilustrasi masalah kontekstual.', 'kab' => 45.81, 'prov' => 43.24, 'nas' => 46.04],
                            ],
                        ],
                    ],
                ],
                [
                    'no' => 3,
                    'kode' => 'SD-MAT-E3',
                    'nama' => 'Data dan Ketidakpastian',
                    'kab' => 47.86,
                    'prov' => 42.20,
                    'nas' => 47.09,
                    'contoh_soal' => [
                        'kode_soal' => '25MATDAT03SD-000000-1427',
                        'bentuk' => 'Pilihan Ganda Kompleks - Kategori',
                        'wacana' => 'Tabel kunjungan perpustakaan sekolah selama 4 hari mencatat: Senin 35 siswa, Selasa 42 siswa, Rabu 28 siswa, dan Kamis 45 siswa.',
                        'pertanyaan' => 'Evaluasilah pernyataan berikut berdasarkan tabel kunjungan perpustakaan di atas!',
                        'pernyataan' => [
                            'Total seluruh pengunjung perpustakaan selama empat hari adalah 150 siswa.',
                            'Selisih pengunjung hari Kamis dan Rabu adalah 17 siswa.',
                            'Rata-rata pengunjung harian lebih dari 40 siswa per hari.',
                        ],
                    ],
                    'subgroups' => [
                        [
                            'nama' => 'Subelemen: Penyajian & Interpretasi Data',
                            'kab' => 47.86, 'prov' => 42.20, 'nas' => 47.09,
                            'items' => [
                                ['butir' => 26, 'teks' => 'Mengidentifikasi kesalahan penyajian data dalam bentuk diagram batang.', 'kab' => 49.17, 'prov' => 42.98, 'nas' => 48.08],
                                ['butir' => 27, 'teks' => 'Menginterpretasi informasi diagram atau tabel untuk menyelesaikan permasalahan.', 'kab' => 49.78, 'prov' => 44.07, 'nas' => 48.89],
                                ['butir' => 28, 'teks' => 'Menginterpretasi data berdasarkan kategori tertentu.', 'kab' => 50.17, 'prov' => 43.36, 'nas' => 48.67],
                                ['butir' => 29, 'teks' => 'Menyelesaikan permasalahan penyajian data diagram batang atau tabel.', 'kab' => 44.93, 'prov' => 39.31, 'nas' => 44.37],
                                ['butir' => 30, 'teks' => 'Menginterpretasi data diagram batang atau tabel untuk menarik kesimpulan.', 'kab' => 45.27, 'prov' => 41.28, 'nas' => 45.41],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
