<?php

namespace Tests\Feature;

use App\Models\Nilai;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Navigation\CommandPaletteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SiswaAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function createSiswaUser(?int $tenantId = null): array
    {
        $guru = User::factory()->guru()->create(array_filter([
            'tenant_id' => $tenantId,
        ], fn ($v) => $v !== null));

        $siswa = Siswa::create([
            'tenant_id' => $tenantId,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'NIS-AUD-'.random_int(1000, 9999),
            'nisn' => '00'.random_int(10000000, 99999999),
            'nama_peserta_didik' => 'Siswa Audit',
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        $userSiswa = User::factory()->siswa()->create(array_filter([
            'tenant_id' => $tenantId,
            'terhubung_dengan' => [$siswa->id],
        ], fn ($v) => $v !== null));

        return [$userSiswa, $siswa, $guru];
    }

    public function test_kop_pelengkap_rapor_madrasah_tidak_menduplikasi_republik_indonesia(): void
    {
        SekolahSettings::create([
            'nama_sekolah' => 'MI Negeri 1 Audit',
            'npsn' => '12345678',
            'jenjang' => 'MI',
        ]);

        [$userSiswa] = $this->createSiswaUser();

        $response = $this->actingAs($userSiswa)->get(route('siswa.rapor.cetak.pelengkap'));

        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('MADRASAH IBTIDAIYAH (MI)', $html);
        $this->assertStringContainsString('KEMENTERIAN AGAMA<br>REPUBLIK INDONESIA', $html);
        $this->assertStringNotContainsString('KEMENTERIAN AGAMA REPUBLIK INDONESIA<br>REPUBLIK INDONESIA', $html);
    }

    public function test_modul_elearning_aktif_dan_sidebar_serta_palette_mengikuti_flag_elearning(): void
    {
        $tenantDisabled = Tenant::create([
            'nama_sekolah' => 'Sekolah Non Elearning',
            'npsn' => '99110011',
            'slug' => 'non-elearning',
            'status' => 'active',
            'meta' => ['features' => ['e-learning' => false]],
        ]);

        $tenantCbtOffOnly = Tenant::create([
            'nama_sekolah' => 'Sekolah CBT Nonaktif',
            'npsn' => '99110022',
            'slug' => 'cbt-off-only',
            'status' => 'active',
            'meta' => ['features' => ['cbt' => false]],
        ]);

        TenantContext::run($tenantDisabled->id, function () use ($tenantDisabled): void {
            [$userSiswa] = $this->createSiswaUser($tenantDisabled->id);
            $this->actingAs($userSiswa);

            $this->assertFalse(modulElearningAktif());

            $sidebar = view('siswa.partials.sidebar')->render();
            $this->assertStringNotContainsString('Kelas Digital', $sidebar);

            $routes = array_column(app(CommandPaletteService::class)->itemsFor($userSiswa), 'route');
            $this->assertNotContains('siswa.kelas-digital.index', $routes);
        });

        TenantContext::run($tenantCbtOffOnly->id, function () use ($tenantCbtOffOnly): void {
            [$userSiswa] = $this->createSiswaUser($tenantCbtOffOnly->id);
            $this->actingAs($userSiswa);

            $this->assertTrue(modulElearningAktif());

            $sidebar = view('siswa.partials.sidebar')->render();
            $this->assertStringContainsString('Kelas Digital', $sidebar);

            $routes = array_column(app(CommandPaletteService::class)->itemsFor($userSiswa), 'route');
            $this->assertContains('siswa.kelas-digital.index', $routes);
        });
    }

    public function test_command_palette_guru_menyembunyikan_profil_lulusan_saat_cbt_nonaktif(): void
    {
        $guru = User::factory()->guru()->create();

        config(['simantap.cbt_enabled' => false]);
        $routesOff = array_column(app(CommandPaletteService::class)->itemsFor($guru), 'route');
        $this->assertNotContains('tka.dimensions.index', $routesOff);

        config(['simantap.cbt_enabled' => true]);
        $routesOn = array_column(app(CommandPaletteService::class)->itemsFor($guru), 'route');
        $this->assertContains('tka.dimensions.index', $routesOn);
    }

    public function test_halaman_detail_nilai_siswa_merender_judul_jenis_tanpa_sintaks_blade_mentah(): void
    {
        [$userSiswa, $siswa, $guru] = $this->createSiswaUser();

        Nilai::create([
            'siswa_id' => $siswa->id,
            'nama_siswa' => $siswa->nama_peserta_didik,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'mata_pelajaran' => 'Matematika',
            'jenis' => 'Tugas',
            'judul_penilaian' => 'Tugas Pecahan',
            'nilai' => 88,
            'tanggal' => now()->toDateString(),
        ]);

        $response = $this->actingAs($userSiswa)->get(route('siswa.nilai.detail', 'Tugas'));

        $response->assertOk();
        $response->assertSee('Detail Nilai: Tugas', false);
        $response->assertDontSee('{{ $jenis }}', false);
        $response->assertDontSee('echo e($jenis)', false);
    }

    public function test_dashboard_siswa_aman_saat_cbt_enabled_berubah_runtime_tanpa_rute_terdaftar(): void
    {
        [$userSiswa] = $this->createSiswaUser();

        config(['simantap.cbt_enabled' => true]);

        $response = $this->actingAs($userSiswa)->get(route('siswa.dashboard'));

        $response->assertOk();
        if (! Route::has('cbt.student.index')) {
            $response->assertDontSee('Ujian CBT');
        }
    }
}
