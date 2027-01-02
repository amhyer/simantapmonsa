<?php

namespace Database\Seeders;

use App\Models\Catatan;
use App\Models\Dimensi;
use App\Models\Kehadiran;
use App\Models\Kuis;
use App\Models\Materi;
use App\Models\PengaturanGuru;
use App\Models\Siswa;
use App\Models\User;
use Database\Seeders\Support\SeedGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // PENJAGA PRODUKSI (kesiapan launching): seeder ini membuat akun dengan
        // sandi yang tercantum di repositori (admin123, guru123, dst). Menjalankannya
        // di server live berarti membuka kredensial publik.
        if (! SeedGuard::bolehJalan($this->command)) {
            return;
        }

        // Di luar lingkungan local (staging/production yang diizinkan), semua akun
        // hasil seed dipaksa mengganti sandi pada login pertama.
        $paksaGantiSandi = SeedGuard::paksaGantiSandi();

        $guru = User::create([
            'uuid' => Str::uuid(),
            'nama_lengkap' => 'Guru Kelas 7A',
            'nama_pengguna' => 'guru',
            'kata_sandi' => Hash::make('guru123'),
            'peran' => 'guru',
            'terhubung_dengan' => [],
            'kelas_mata_pelajaran' => 'Kelas 7A - Matematika',
            'aktif' => true,
            'force_password_change' => $paksaGantiSandi,
        ]);

        $admin = User::where('nama_pengguna', 'admin')->first();
        if (! $admin) {
            $admin = User::create([
                'uuid' => Str::uuid(),
                'nama_lengkap' => 'Administrator',
                'nama_pengguna' => 'admin',
                'kata_sandi' => Hash::make('admin123'),
                'peran' => 'admin',
                'terhubung_dengan' => [],
                'kelas_mata_pelajaran' => null,
                'aktif' => true,
                'force_password_change' => $paksaGantiSandi,
            ]);
        }

        $kepsek = User::create([
            'uuid' => Str::uuid(),
            'nama_lengkap' => 'Kepala Sekolah',
            'nama_pengguna' => 'kepsek',
            'kata_sandi' => Hash::make('kepsek123'),
            'peran' => 'kepsek',
            'terhubung_dengan' => [],
            'kelas_mata_pelajaran' => null,
            'aktif' => true,
            'force_password_change' => $paksaGantiSandi,
        ]);

        PengaturanGuru::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'kelas' => 'Kelas 7A',
            'kkm' => 70,
            'semester' => 'Ganjil',
            'tahun_pelajaran' => date('Y').'/'.(date('Y') + 1),
            'pembaruan' => now(),
        ]);

        $daftarNama = [
            'Ahmad Rizki Pratama', 'Siti Nurhaliza', 'Muhammad Fadil',
            'Aisyah Putri Ramadhani', 'Budi Santoso', 'Dewi Kartika Sari',
            'Eko Prasetyo', 'Fani Oktaviani', 'Gilang Ramadhan',
            'Hana Permata Sari', 'Irfan Hakim', 'Jingga Melati',
            'Kurniawan Adi', 'Lestari Budianti', 'Maya Anggraeni',
            'Nanda Pratama', 'Omar Daniel', 'Putri Amelia',
            'Rizky Amelia', 'Satria Bhaskara',
        ];

        $siswaIds = [];
        foreach ($daftarNama as $i => $nama) {
            $nis = str_pad(2026001 + $i, 7, '0', STR_PAD_LEFT);
            $siswa = Siswa::create([
                'uuid' => Str::uuid(),
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'nis' => $nis,
                'nisn' => '009'.$nis,
                'nama_peserta_didik' => $nama,
                'jenis_kelamin' => $i % 2 == 0 ? 'L' : 'P',
                'kelas' => 'Kelas 7A',
                'nama_orang_tua' => 'Orang Tua '.$nama,
                'aktif' => true,
            ]);
            $siswaIds[] = $siswa->id;

            User::create([
                'uuid' => Str::uuid(),
                'nama_lengkap' => $nama,
                'nama_pengguna' => 'siswa'.$nis,
                'kata_sandi' => Hash::make($nis),
                'peran' => 'siswa',
                'terhubung_dengan' => [$siswa->id],
                'kelas_mata_pelajaran' => 'Kelas 7A',
                'aktif' => true,
                'force_password_change' => $paksaGantiSandi,
            ]);

            User::create([
                'uuid' => Str::uuid(),
                'nama_lengkap' => 'Orang Tua '.$nama,
                'nama_pengguna' => 'ortu'.$nis,
                'kata_sandi' => Hash::make($nis),
                'peran' => 'ortu',
                'terhubung_dengan' => [$siswa->id],
                'kelas_mata_pelajaran' => 'Kelas 7A',
                'aktif' => true,
                'force_password_change' => $paksaGantiSandi,
            ]);
        }

        $materiList = [
            ['judul' => 'Pengenalan Bilangan Bulat', 'mata_pelajaran' => 'Matematika', 'kelas' => 'Kelas 7A'],
            ['judul' => 'Operasi Hitung Campuran', 'mata_pelajaran' => 'Matematika', 'kelas' => 'Kelas 7A'],
            ['judul' => 'Pecahan dan Desimal', 'mata_pelajaran' => 'Matematika', 'kelas' => 'Kelas 7A'],
        ];

        $materiIds = [];
        foreach ($materiList as $m) {
            $materi = Materi::create([
                'uuid' => Str::uuid(),
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'tanggal' => now()->subDays(rand(1, 30)),
                'judul' => $m['judul'],
                'mata_pelajaran' => $m['mata_pelajaran'],
                'kelas' => $m['kelas'],
                'tujuan_pembelajaran' => 'Memahami konsep '.strtolower($m['judul']),
                'materi_pokok' => 'Materi pembelajaran tentang '.strtolower($m['judul']),
                'kegiatan' => 'Diskusi dan latihan soal',
                'sematkan' => false,
            ]);
            $materiIds[] = $materi->id;
        }

        $kuisList = [
            [
                'judul' => 'Kuis Bilangan Bulat',
                'bobot' => 20,
                'materi_idx' => 0,
                'soal' => [
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari (-12) + 19 adalah ...',
                        'pilihan' => ['A' => '7', 'B' => '-7', 'C' => '31', 'D' => '-31'],
                        'kunci' => 'A',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Urutan bilangan bulat dari yang terkecil: -5, 3, -8, 0 adalah ...',
                        'pilihan' => ['A' => '-5, -8, 0, 3', 'B' => '-8, -5, 0, 3', 'C' => '3, 0, -5, -8', 'D' => '0, 3, -5, -8'],
                        'kunci' => 'B',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari (-6) × 7 adalah ...',
                        'pilihan' => ['A' => '42', 'B' => '-42', 'C' => '13', 'D' => '-13'],
                        'kunci' => 'B',
                    ],
                ],
            ],
            [
                'judul' => 'Kuis Operasi Hitung',
                'bobot' => 25,
                'materi_idx' => 1,
                'soal' => [
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari 15 + 6 × 4 adalah ...',
                        'pilihan' => ['A' => '84', 'B' => '39', 'C' => '25', 'D' => '44'],
                        'kunci' => 'B',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari (24 - 9) ÷ 3 adalah ...',
                        'pilihan' => ['A' => '5', 'B' => '21', 'C' => '8', 'D' => '15'],
                        'kunci' => 'A',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari 40 - 18 ÷ 2 + 5 adalah ...',
                        'pilihan' => ['A' => '16', 'B' => '36', 'C' => '26', 'D' => '31'],
                        'kunci' => 'B',
                    ],
                ],
            ],
            [
                'judul' => 'Kuis Pecahan',
                'bobot' => 30,
                'materi_idx' => 2,
                'soal' => [
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Bentuk desimal dari 3/4 adalah ...',
                        'pilihan' => ['A' => '0,25', 'B' => '0,50', 'C' => '0,75', 'D' => '0,80'],
                        'kunci' => 'C',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Hasil dari 1/2 + 1/4 adalah ...',
                        'pilihan' => ['A' => '2/6', 'B' => '3/4', 'C' => '2/4', 'D' => '1/6'],
                        'kunci' => 'B',
                    ],
                    [
                        'jenis' => 'Pilihan Ganda',
                        'pertanyaan' => 'Bentuk persen dari 2/5 adalah ...',
                        'pilihan' => ['A' => '20%', 'B' => '25%', 'C' => '40%', 'D' => '50%'],
                        'kunci' => 'C',
                    ],
                ],
            ],
        ];

        foreach ($kuisList as $k) {
            Kuis::create([
                'uuid' => Str::uuid(),
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'tanggal' => now()->subDays(rand(1, 15)),
                'judul' => $k['judul'],
                'mata_pelajaran' => 'Matematika',
                'kelas' => 'Kelas 7A',
                'mode' => 'harian',
                'sumber' => 'lokal',
                'materi_id' => $materiIds[$k['materi_idx']],
                'kkm' => 70,
                // Waktu tutup kuis (timestamp), bukan durasi menit.
                'batas_waktu' => now()->addDays(7),
                'aktif' => true,
                'jumlah_soal' => count($k['soal']),
                'jenis' => 'Ulangan Harian',
                'cara_nilai' => 'guru',
                'soal' => $k['soal'],
            ]);
        }

        $statusList = ['H', 'H', 'H', 'H', 'S', 'I', 'A'];
        foreach ($siswaIds as $siswaId) {
            $siswa = Siswa::find($siswaId);

            for ($d = 1; $d <= 10; $d++) {
                Kehadiran::create([
                    'uuid' => Str::uuid(),
                    'siswa_id' => $siswaId,
                    'guru_id' => $guru->id,
                    'tanggal' => now()->subDays($d * 3),
                    'status' => $statusList[array_rand($statusList)],
                    'keterangan' => null,
                ]);
            }

            Catatan::create([
                'uuid' => Str::uuid(),
                'siswa_id' => $siswaId,
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'nama_siswa' => $siswa->nama_peserta_didik,
                'tanggal' => now(),
                'jenis' => 'umum',
                'catatan' => 'Catatan perkembangan untuk siswa',
            ]);
        }

        $dimensiList = [
            ['no_dimensi' => 1, 'dimensi' => 'Akhlak kepada Allah'],
            ['no_dimensi' => 2, 'dimensi' => 'Akhlak kepada Manusia'],
            ['no_dimensi' => 3, 'dimensi' => 'Akhlak kepada Diri Sendiri'],
            ['no_dimensi' => 4, 'dimensi' => 'Akhlak kepada Alam'],
            ['no_dimensi' => 5, 'dimensi' => 'Akhlak kepada Lingkungan'],
        ];

        $siswaPertama = Siswa::first();
        foreach ($dimensiList as $d) {
            Dimensi::create([
                'uuid' => Str::uuid(),
                'guru_id' => $guru->id,
                'siswa_id' => $siswaPertama->id,
                'nama_guru' => $guru->nama_lengkap,
                'nama_siswa' => $siswaPertama->nama_peserta_didik,
                'no_dimensi' => $d['no_dimensi'],
                'dimensi' => $d['dimensi'],
                'skor' => rand(70, 100),
                'predikat' => 'Baik',
                'catatan' => 'Pencapaian baik pada dimensi ini',
                'rekaman' => [],
            ]);
        }

        $this->call(CbtDummySeeder::class);
        $this->call(DemoJadwalSeeder::class);

        echo "Seed berhasil! Login: admin/admin123, guru/guru123, kepsek/kepsek123\n";

        if ($paksaGantiSandi) {
            echo "Catatan: lingkungan non-local — semua akun di atas WAJIB mengganti sandi saat login pertama.\n";
        }
    }
}
