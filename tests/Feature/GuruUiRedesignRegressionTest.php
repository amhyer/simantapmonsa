<?php

namespace Tests\Feature;

use App\Models\Elearning\KelasDigital;
use App\Models\PengaturanGuru;
use App\Models\Semester;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class GuruUiRedesignRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_dasbor_guru_merender_workspace_dua_kolom_dan_kartu_cbt_tunggal(): void
    {
        $guru = User::factory()->guru()->create();

        $response = $this->actingAs($guru)->get(route('guru.dashboard'));

        $response->assertOk()
            ->assertSee('guru-dash-workspace', false)
            ->assertSee('guru-dash-main', false)
            ->assertSee('guru-dash-rail', false)
            ->assertSee('Status Kerja Guru dan Wali Kelas')
            ->assertSee('Mengajar Hari Ini')
            ->assertSee('Progres e-Rapor')
            ->assertSee('Langkah Cepat')
            ->assertSee('Kesiapan TKA Siswa Binaan')
            ->assertSee('Google Sheets')
            ->assertSee('chartTren', false)
            ->assertSee('chartPredikat', false)
            ->assertDontSee('Ujian CBT & Bank Soal');

        if (config('simantap.cbt_enabled', false) && Route::has('cbt.sessions.index')) {
            $html = (string) $response->getContent();
            $this->assertSame(1, substr_count($html, 'Manajemen Ujian CBT'));
        }
    }

    public function test_dasbor_guru_menyembunyikan_kartu_cbt_saat_fitur_tenant_nonaktif(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Non-CBT',
            'npsn' => '40349901',
            'aktif' => true,
            'meta' => ['features' => ['cbt' => false]],
        ]);

        $guru = User::factory()->guru()->create([
            'tenant_id' => $tenant->id,
        ]);

        TenantContext::set($tenant->id);

        try {
            $response = $this->actingAs($guru)->get(route('guru.dashboard'));

            $response->assertOk()
                ->assertDontSee('Manajemen Ujian CBT')
                ->assertDontSee('Ujian CBT & Bank Soal');
        } finally {
            TenantContext::clear();
        }
    }

    public function test_input_nilai_cepat_pakai_kkm_guru_perbaiki_kolom_dan_hormati_semester_terkunci(): void
    {
        $guru = User::factory()->guru()->create();

        PengaturanGuru::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '5A',
            'kkm' => 78,
        ]);

        $response = $this->actingAs($guru)->get(route('guru.input-nilai.index'));

        $response->assertOk()
            ->assertSee('input-nilai-toolbar', false)
            ->assertSee('DEFAULT_KKM = 78', false)
            ->assertSee('value="78"', false)
            ->assertSee('cells[4]', false)
            ->assertSee('cells[5]', false)
            ->assertSee('cells[6]', false)
            ->assertSee('unsavedBadge', false)
            ->assertDontSee("querySelectorAll('td')[3].querySelector('.predikat-badge')", false);

        Semester::forceCreate([
            'semester_id' => '20262',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'genap',
            'dikunci_at' => now(),
        ]);

        $lockedResponse = $this->actingAs($guru)->get(route('guru.input-nilai.index'));

        $lockedResponse->assertOk()
            ->assertSee('Mode Baca-Saja')
            ->assertSee('SEMESTER_TERKUNCI = true', false)
            ->assertSee('id="btnSimpanSemua"', false)
            ->assertSee('disabled', false);
    }

    public function test_kelas_digital_merender_ringkasan_dan_grid_berbasis_token(): void
    {
        $guru = User::factory()->guru()->create();

        KelasDigital::create([
            'guru_id' => $guru->id,
            'nama_kelas' => 'Matematika 5A',
            'mata_pelajaran' => 'Matematika',
            'kelas' => '5A',
            'deskripsi' => 'Pembelajaran pecahan dan desimal.',
            'kode_kelas' => 'MTK5A1',
            'aktif' => true,
        ]);

        KelasDigital::create([
            'guru_id' => $guru->id,
            'nama_kelas' => 'IPAS 5A Arsip',
            'mata_pelajaran' => 'IPAS',
            'kelas' => '5A',
            'kode_kelas' => 'IPA5A2',
            'aktif' => false,
        ]);

        $response = $this->actingAs($guru)->get(route('guru.kelas-digital.index'));

        $response->assertOk()
            ->assertSee('kelas-digital-grid', false)
            ->assertSee('kelas-digital-footer', false)
            ->assertSee('Total Kelas')
            ->assertSee('Kelas Aktif')
            ->assertSee('Total Modul')
            ->assertSee('Matematika 5A')
            ->assertDontSee('background:#f8fafc', false)
            ->assertDontSee('color:#0f172a', false);
    }

    public function test_nilai_erapor_dan_laporan_hormati_kkm_guru_dan_kunci_semester(): void
    {
        $guru = User::factory()->guru()->create();

        PengaturanGuru::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '5A',
            'kkm' => 76,
        ]);

        Semester::forceCreate([
            'semester_id' => '20262',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'genap',
            'dikunci_at' => now(),
        ]);

        $this->actingAs($guru)
            ->get(route('guru.nilai-erapor.index', ['semester' => 'Genap', 'tahun_ajaran' => '2026/2027']))
            ->assertOk()
            ->assertSee('guru-filter-erapor', false)
            ->assertSee('KKM: 76')
            ->assertSee('SEMESTER_TERKUNCI = true', false);

        $this->actingAs($guru)
            ->get(route('guru.laporan.index'))
            ->assertOk()
            ->assertSee('guru-laporan-print', false)
            ->assertSee('KKM: 76')
            ->assertDontSee('[onclick*="print"]', false);
    }

    public function test_semua_view_web_guru_bebas_inline_style_dan_header_tabel_hardcoded(): void
    {
        $base = resource_path('views/guru');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        $pelanggaran = [];
        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_contains($path, '/pdf/') || str_ends_with($path, '/pdf.blade.php') || str_ends_with($path, '-pdf.blade.php') || str_ends_with($path, '/pdf-bulk.blade.php')) {
                continue;
            }
            $isi = (string) file_get_contents($file->getPathname());
            $rel = str_replace(str_replace('\\', '/', base_path()).'/', '', $path);

            if (str_contains($isi, '<style')) {
                $pelanggaran[] = "{$rel}: masih memuat <style> inline";
            }
            if (stripos($isi, 'background:#FAFBFD') !== false) {
                $pelanggaran[] = "{$rel}: masih memuat background:#FAFBFD hardcoded";
            }
        }

        $this->assertSame([], $pelanggaran, "Ditemukan pelanggaran kebersihan UI di view guru:\n - ".implode("\n - ", $pelanggaran));
    }
}
