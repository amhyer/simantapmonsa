<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\Semester;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Cetak\RaporCetakService;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SemesterAktifServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $npsn, string $slug): Tenant
    {
        return Tenant::create([
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$slug,
            'slug' => $slug,
            'subdomain' => $slug,
            'aktif' => true,
            'status' => 'active',
        ]);
    }

    public function test_fallback_ke_semester_terbaru_dan_aktivasi_manual_memengaruhi_semua_pembaca(): void
    {
        $tenant = $this->createTenant('40310001', 'sdn-smt-1');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20251',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'ganjil',
            ]);
            $sBaru = Semester::create([
                'semester_id' => '20252',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'genap',
            ]);

            $service = app(SemesterAktifService::class);
            $cetak = app(RaporCetakService::class);

            // Sebelum diaktifkan manual: fallback ke semester_id terbaru (20252)
            $this->assertSame($sBaru->id, $service->current()?->id);
            $this->assertSame('2025/2026 (genap)', semesterAktifLabel());
            $this->assertSame('Genap', $cetak->periodeDefault()['semester']);

            // Aktifkan semester lama secara manual -> label, current(), dan periodeDefault() berubah serentak
            $service->activate($sLama, SemesterAktifService::SUMBER_MANUAL);

            $this->assertSame($sLama->id, $service->current()?->id);
            $this->assertSame('2025/2026 (ganjil)', semesterAktifLabel());
            $this->assertSame('Ganjil', $cetak->periodeDefault()['semester']);
        });
    }

    public function test_isolasi_semester_aktif_antar_dua_sekolah(): void
    {
        $tenantA = $this->createTenant('40310002', 'sdn-smt-a');
        $tenantB = $this->createTenant('40310003', 'sdn-smt-b');

        $service = app(SemesterAktifService::class);

        $semA1 = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        $semB2 = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        // Aktifkan Ganjil di Sekolah A dan Genap di Sekolah B
        $service->activate($semA1, SemesterAktifService::SUMBER_MANUAL);
        $service->activate($semB2, SemesterAktifService::SUMBER_MANUAL);

        $this->assertSame($semA1->id, $service->current($tenantA->id)?->id);
        $this->assertSame($semB2->id, $service->current($tenantB->id)?->id);

        TenantContext::run($tenantA->id, function () {
            $this->assertSame('2025/2026 (ganjil)', semesterAktifLabel());
        });
        TenantContext::run($tenantB->id, function () {
            $this->assertSame('2025/2026 (genap)', semesterAktifLabel());
        });
    }

    public function test_kunci_rombel_hanya_berlaku_pada_semester_aktif(): void
    {
        $tenant = $this->createTenant('40310004', 'sdn-smt-lock');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
            ]);
            $sAktif = Semester::create([
                'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
            ]);

            // Rombel 4A di semester lama dikunci, di semester aktif terbuka
            Rombel::create([
                'dapodik_id' => 'rombel-4a-lama',
                'semester_id' => $sLama->id,
                'nama_rombel' => '4A',
                'tingkat' => '4',
                'kunci_input_rapor' => true,
            ]);
            Rombel::create([
                'dapodik_id' => 'rombel-4a-aktif',
                'semester_id' => $sAktif->id,
                'nama_rombel' => '4A',
                'tingkat' => '4',
                'kunci_input_rapor' => false,
            ]);

            $service = app(SemesterAktifService::class);
            $service->activate($sAktif, SemesterAktifService::SUMBER_MANUAL);
            $this->assertFalse(Rombel::apakahTerkunciUntukKelas('4A'));

            // Jika semester lama diaktifkan, rombel 4A terkunci
            $service->activate($sLama, SemesterAktifService::SUMBER_MANUAL);
            $this->assertTrue(Rombel::apakahTerkunciUntukKelas('4A'));
        });
    }

    public function test_tombol_aktifkan_di_semester_controller_memperbarui_semester_aktif(): void
    {
        $tenant = $this->createTenant('40310005', 'sdn-smt-http');

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Semester',
            'nama_pengguna' => 'admin_smt_http',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $s1 = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        $response = $this->actingAs($admin)
            ->post(route('admin.semester.activate', $s1));

        $response->assertRedirect(route('admin.semester.index'));
        $response->assertSessionHas('success');

        $this->assertSame($s1->id, app(SemesterAktifService::class)->currentId($tenant->id));
        $this->assertDatabaseHas('aktivitas', [
            'jenis' => 'ubah',
            'judul' => 'Aktivasi Semester Aktif',
            'tabel_terkait' => 'semester',
            'record_id' => $s1->id,
        ]);
    }
}
