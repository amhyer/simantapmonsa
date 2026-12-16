<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SemesterActiveIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mengaktifkan_semester_hanya_menampilkan_data_semester_aktif(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $semLama = Semester::create([
            'semester_id' => '20252',
            'tahun_ajaran' => '2025/2026',
            'nama_semester' => 'genap',
        ]);
        $semBaru = Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $rombelLama = Rombel::create([
            'dapodik_id' => (string) Str::uuid(),
            'semester_id' => $semLama->id,
            'nama_rombel' => 'Kelas Lama 20252',
            'tingkat' => '1',
        ]);
        $rombelBaru = Rombel::create([
            'dapodik_id' => (string) Str::uuid(),
            'semester_id' => $semBaru->id,
            'nama_rombel' => 'Kelas Baru 20261',
            'tingkat' => '1',
        ]);

        $siswaLama = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'semester_id' => $semLama->id,
            'rombel_id' => $rombelLama->id,
            'guru_id' => $guru->id,
            'nis' => 'SL01',
            'nama_peserta_didik' => 'Siswa Semester Lama',
            'kelas' => 'Kelas Lama 20252',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $siswaBaru = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'semester_id' => $semBaru->id,
            'rombel_id' => $rombelBaru->id,
            'guru_id' => $guru->id,
            'nis' => 'SB01',
            'nama_peserta_didik' => 'Siswa Semester Baru',
            'kelas' => 'Kelas Baru 20261',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        Ptk::create([
            'semester_id' => $semLama->id,
            'nama' => 'PTK Semester Lama',
            'jenis_ptk' => 'Guru Kelas',
        ]);
        Ptk::create([
            'semester_id' => $semBaru->id,
            'nama' => 'PTK Semester Baru',
            'jenis_ptk' => 'Guru Kelas',
        ]);

        JadwalPelajaran::create([
            'semester_id' => $semLama->id,
            'rombel_id' => $rombelLama->id,
            'guru_id' => $guru->id,
            'hari' => 'Senin',
            'mata_pelajaran' => 'Mapel Lama 20252',
            'kelas' => 'Kelas Lama 20252',
            'jam_mulai' => '07:30',
            'jam_selesai' => '08:30',
        ]);
        JadwalPelajaran::create([
            'semester_id' => $semBaru->id,
            'rombel_id' => $rombelBaru->id,
            'guru_id' => $guru->id,
            'hari' => 'Senin',
            'mata_pelajaran' => 'Mapel Baru 20261',
            'kelas' => 'Kelas Baru 20261',
            'jam_mulai' => '07:30',
            'jam_selesai' => '08:30',
        ]);

        NilaiErapot::create([
            'semester_id' => $semLama->id,
            'siswa_id' => $siswaLama->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Mapel Lama 20252',
            'kelas' => 'Kelas Lama 20252',
            'semester' => 'Genap',
            'tahun_ajaran' => '2025/2026',
            'nilai_akhir' => 88,
            'predikat' => 'B',
        ]);
        NilaiErapot::create([
            'semester_id' => $semBaru->id,
            'siswa_id' => $siswaBaru->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Mapel Baru 20261',
            'kelas' => 'Kelas Baru 20261',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 92,
            'predikat' => 'A',
        ]);

        // 1. Aktifkan semester lama (20252): hanya data 20252 yang tampil.
        $this->actingAs($admin)->post(route('admin.semester.activate', $semLama))->assertRedirect();

        $this->actingAs($admin)->get(route('admin.erapor.dashboard'))
            ->assertOk()
            ->assertSee('Kelas Lama 20252')
            ->assertDontSee('Kelas Baru 20261');

        $this->actingAs($admin)->get(route('admin.peta-kelas.daftar'))
            ->assertOk()
            ->assertSee('Kelas Lama 20252')
            ->assertDontSee('Kelas Baru 20261');

        $this->actingAs($admin)->get(route('admin.referensi.guru'))
            ->assertOk()
            ->assertSee('PTK Semester Lama')
            ->assertDontSee('PTK Semester Baru');

        $this->actingAs($admin)->get(route('admin.referensi.pembelajaran'))
            ->assertOk()
            ->assertSee('Mapel Lama 20252')
            ->assertDontSee('Mapel Baru 20261');

        $this->actingAs($admin)->get(route('admin.users.siswa'))
            ->assertOk()
            ->assertSee('Siswa Semester Lama')
            ->assertDontSee('Siswa Semester Baru');

        $this->actingAs($admin)->get(route('admin.penilaian.statistik'))
            ->assertOk()
            ->assertSee('Mapel Lama 20252')
            ->assertDontSee('Mapel Baru 20261');

        // 2. Pindah aktifkan semester baru (20261): cache bersih & hanya data 20261 yang tampil.
        $this->actingAs($admin)->post(route('admin.semester.activate', $semBaru))->assertRedirect();

        $this->actingAs($admin)->get(route('admin.erapor.dashboard'))
            ->assertOk()
            ->assertSee('Kelas Baru 20261')
            ->assertDontSee('Kelas Lama 20252');

        $this->actingAs($admin)->get(route('admin.peta-kelas.daftar'))
            ->assertOk()
            ->assertSee('Kelas Baru 20261')
            ->assertDontSee('Kelas Lama 20252');

        $this->actingAs($admin)->get(route('admin.referensi.guru'))
            ->assertOk()
            ->assertSee('PTK Semester Baru')
            ->assertDontSee('PTK Semester Lama');

        $this->actingAs($admin)->get(route('admin.referensi.pembelajaran'))
            ->assertOk()
            ->assertSee('Mapel Baru 20261')
            ->assertDontSee('Mapel Lama 20252');

        $this->actingAs($admin)->get(route('admin.users.siswa'))
            ->assertOk()
            ->assertSee('Siswa Semester Baru')
            ->assertDontSee('Siswa Semester Lama');

        $this->actingAs($admin)->get(route('admin.penilaian.statistik'))
            ->assertOk()
            ->assertSee('Mapel Baru 20261')
            ->assertDontSee('Mapel Lama 20252');
    }
}
