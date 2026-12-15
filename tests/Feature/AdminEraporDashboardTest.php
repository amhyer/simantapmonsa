<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminEraporDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dapat_membuka_dasbor_khusus_erapor(): void
    {
        $admin = User::factory()->admin()->create();
        $sem = Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);
        Rombel::create([
            'dapodik_id' => (string) Str::uuid(),
            'semester_id' => $sem->id,
            'nama_rombel' => 'Kelas 1.A',
            'tingkat' => '1',
        ]);

        $this->actingAs($admin)->get(route('admin.erapor.dashboard'))
            ->assertOk()
            ->assertSee('Dasbor e-Rapor Sekolah')
            ->assertSee('Selamat Datang di Halaman Admin, Aplikasi e-Rapor SD')
            ->assertSee('REKAP DATA')
            ->assertSee('CHECKLIST KESIAPAN RAPOR')
            ->assertSee('RINGKASAN INPUT NILAI PER ROMBEL')
            ->assertSee('Kelas 1.A')
            ->assertSee('Mapping Mapel Ijazah');
    }

    public function test_non_admin_ditolak_membuka_dasbor_erapor(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)->get(route('admin.erapor.dashboard'))
            ->assertForbidden();
    }

    public function test_dasbor_admin_menampilkan_status_kerja_lengkap_dengan_tautan_aksi(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Status Kerja Administrator')
            ->assertSee('Update data kegiatan kokurikuler')
            ->assertSee('Update data DPL kegiatan kokurikuler')
            ->assertSee('Update data anggota kelompok kokurikuler')
            ->assertSee('Update data kegiatan kokurikuler tiap kelompok')
            ->assertSee('Validasi Kelengkapan Nilai Rapor')
            ->assertSee('Kerjakan');
    }
}
