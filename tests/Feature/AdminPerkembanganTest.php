<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPerkembanganTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_dan_grafik_menghitung_tren_sebaran_dan_rata_kelas_via_sql(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $siswaA = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'nama_peserta_didik' => 'Siswa Satu',
            'nis' => '2001',
            'kelas' => '6.A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);
        $siswaB = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'nama_peserta_didik' => 'Siswa Dua',
            'nis' => '2002',
            'kelas' => '6.B',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswaA->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.A',
            'semester' => 'ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 90,
            'predikat' => 'A',
        ]);
        NilaiErapot::create([
            'siswa_id' => $siswaA->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'IPAS',
            'kelas' => '6.A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 80,
            'predikat' => 'B',
        ]);
        NilaiErapot::create([
            'siswa_id' => $siswaB->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6.B',
            'semester' => 'ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 50,
            'predikat' => 'D',
        ]);
        NilaiErapot::create([
            'siswa_id' => $siswaB->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Bahasa Indonesia',
            'kelas' => '6.B',
            'semester' => 'ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 70,
            'predikat' => null,
        ]);

        $resIndex = $this->actingAs($admin)->get(route('admin.perkembangan.index'));
        $resIndex->assertOk();
        $tren = $resIndex->viewData('tren');
        $this->assertCount(1, $tren);
        $this->assertSame('2026/2027 Ganjil', $tren[0]['label']);
        $this->assertSame(4, $tren[0]['jumlah']);
        $this->assertSame(72.5, $tren[0]['rata']);
        $this->assertSame(3, $tren[0]['tuntas']);

        $resGrafik = $this->actingAs($admin)->get(route('admin.perkembangan.grafik'));
        $resGrafik->assertOk();
        $this->assertSame(4, $resGrafik->viewData('total'));
        $sebaran = $resGrafik->viewData('sebaran');
        $this->assertSame(1, $sebaran['A']['jumlah']);
        $this->assertSame(25.0, $sebaran['A']['persen']);
        $this->assertSame(1, $sebaran['B']['jumlah']);
        $this->assertSame(0, $sebaran['C']['jumlah']);
        $this->assertSame(1, $sebaran['D']['jumlah']);

        $perKelas = $resGrafik->viewData('perKelas')->keyBy('kelas');
        $this->assertSame(2, $perKelas['6.A']['jumlah']);
        $this->assertSame(85.0, $perKelas['6.A']['rata']);
        $this->assertSame(2, $perKelas['6.B']['jumlah']);
        $this->assertSame(60.0, $perKelas['6.B']['rata']);
    }
}
