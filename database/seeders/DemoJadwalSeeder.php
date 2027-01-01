<?php

namespace Database\Seeders;

use App\Models\CbtQuestionBank;
use App\Models\CbtTestSession;
use App\Models\JadwalPelajaran;
use App\Models\PresensiLokasi;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Services\CbtExamService;
use Database\Seeders\Support\SeedGuard;
use Illuminate\Database\Seeder;

class DemoJadwalSeeder extends Seeder
{
    public function run(): void
    {
        if (! SeedGuard::bolehJalan($this->command)) {
            return;
        }

        $guru = User::query()
            ->where('nama_pengguna', 'guru')
            ->where('peran', 'guru')
            ->first();

        if (! $guru) {
            return;
        }

        $tahun = (int) date('Y');
        $tahunAjaran = $tahun.'/'.($tahun + 1);

        // 1. Selaraskan pengaturan sekolah demo ke jenjang SMP agar cocok dengan Kelas 7A (Fase D)
        if (! SekolahSettings::query()->exists()) {
            SekolahSettings::create([
                'guru_id' => $guru->id,
                'nama_sekolah' => 'SMP Negeri 1 Contoh (Demo)',
                'alamat' => 'Jl. Pendidikan No. 1, Makassar',
                'kota' => 'Makassar',
                'provinsi' => 'Sulawesi Selatan',
                'kepala_sekolah' => 'Kepala Sekolah',
                'npsn' => '40301234',
                'status' => 'Negeri',
                'jenis_sekolah' => 'SMP',
                'jenjang' => 'SMP',
            ]);
        }

        // 2. Pastikan semester aktif tersedia untuk relasi rombel & jadwal
        $semester = Semester::query()->first()
            ?? Semester::firstOrCreate(
                ['semester_id' => $tahun.'1'],
                [
                    'tahun_ajaran' => $tahunAjaran,
                    'nama_semester' => 'ganjil',
                ]
            );

        // 3. Buat rombel Kelas 7A dan tautkan siswa demo milik guru agar dropdown Rombel terisi
        $rombel = Rombel::firstOrCreate(
            [
                'nama_rombel' => 'Kelas 7A',
                'semester_id' => $semester->id,
            ],
            [
                'dapodik_id' => 'demo-rombel-7a',
                'tingkat' => '7',
                'kurikulum' => 'Kurikulum Merdeka',
                'guru_id' => $guru->id,
            ]
        );

        Siswa::query()
            ->where('guru_id', $guru->id)
            ->whereNull('rombel_id')
            ->update([
                'rombel_id' => $rombel->id,
                'semester_id' => $semester->id,
            ]);

        // 4. Jadwal pelajaran demo Senin–Sabtu (jam penuh) agar absensi siswa dapat diuji kapan saja
        $hariSekolah = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

        foreach ($hariSekolah as $hari) {
            $jadwal = JadwalPelajaran::firstOrCreate(
                [
                    'guru_id' => $guru->id,
                    'kelas' => 'Kelas 7A',
                    'mata_pelajaran' => 'Matematika',
                    'hari' => $hari,
                ],
                [
                    'semester_id' => $semester->id,
                    'rombel_id' => $rombel->id,
                    'jam_mulai' => '00:00:00',
                    'jam_selesai' => '23:59:00',
                    'ruangan' => 'Ruang 7A',
                ]
            );

            if (! $jadwal->rombel_id || ! $jadwal->semester_id) {
                $jadwal->update([
                    'rombel_id' => $jadwal->rombel_id ?: $rombel->id,
                    'semester_id' => $jadwal->semester_id ?: $semester->id,
                ]);
            }
        }

        // 5. Titik GPS sekolah demo agar halaman Presensi Saya tidak menampilkan peringatan belum dikonfigurasi
        if (! PresensiLokasi::query()->where('aktif', true)->exists()) {
            PresensiLokasi::create([
                'nama' => 'Kampus Utama Sekolah (Demo)',
                'latitude' => -5.1476650,
                'longitude' => 119.4327320,
                'radius_meter' => 250,
                'akurasi_maksimal_meter' => 150,
                'aktif' => true,
            ]);
        }

        // 6. Bank soal & sesi CBT contoh milik akun guru utama agar menu CBT langsung terisi
        if (! CbtQuestionBank::query()->where('guru_id', $guru->id)->exists()) {
            $bank = CbtQuestionBank::create([
                'guru_id' => $guru->id,
                'title' => 'Latihan CBT Matematika Kelas 7A',
                'subject' => 'Matematika',
            ]);

            $soalContoh = [
                ['prompt' => 'Hasil dari (-8) + 15 adalah ...', 'options' => ['A' => '7', 'B' => '-7', 'C' => '23', 'D' => '-23'], 'correct_answer' => 'A'],
                ['prompt' => 'Hasil dari 12 x (-4) adalah ...', 'options' => ['A' => '48', 'B' => '-48', 'C' => '8', 'D' => '-16'], 'correct_answer' => 'B'],
                ['prompt' => 'Bentuk desimal dari 3/4 adalah ...', 'options' => ['A' => '0,25', 'B' => '0,50', 'C' => '0,75', 'D' => '1,25'], 'correct_answer' => 'C'],
                ['prompt' => 'Nilai x yang memenuhi 2x + 4 = 12 adalah ...', 'options' => ['A' => '2', 'B' => '3', 'C' => '4', 'D' => '6'], 'correct_answer' => 'C'],
                ['prompt' => 'Keliling persegi dengan sisi 9 cm adalah ...', 'options' => ['A' => '18 cm', 'B' => '27 cm', 'C' => '36 cm', 'D' => '81 cm'], 'correct_answer' => 'C'],
            ];

            foreach ($soalContoh as $item) {
                $bank->questions()->create($item);
            }

            $session = CbtTestSession::create([
                'guru_id' => $guru->id,
                'bank_id' => $bank->id,
                'title' => 'Uji Coba CBT Matematika 7A',
                'kelas' => 'Kelas 7A',
                'opens_at' => now()->subMinute(),
                'closes_at' => now()->addHours(4),
                'duration_minutes' => 60,
            ]);

            app(CbtExamService::class)->publish($session);
            app(CbtExamService::class)->open($session);
        }
    }
}
