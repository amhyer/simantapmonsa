<?php

namespace Database\Seeders;

use App\Models\JadwalPelajaran;
use App\Models\User;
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

        $hariSekolah = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

        foreach ($hariSekolah as $hari) {
            JadwalPelajaran::firstOrCreate(
                [
                    'guru_id' => $guru->id,
                    'kelas' => 'Kelas 7A',
                    'mata_pelajaran' => 'Matematika',
                    'hari' => $hari,
                ],
                [
                    'jam_mulai' => '00:00:00',
                    'jam_selesai' => '23:59:00',
                    'ruangan' => 'Ruang 7A',
                ]
            );
        }
    }
}
