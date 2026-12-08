<?php

namespace Tests\Feature;

use App\Models\DapodikConfig;
use App\Models\Semester;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Dapodik\DapodikClient;
use App\Services\Dapodik\DapodikSyncService;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

class DapodikAutoSemesterActivationTest extends TestCase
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

    private function makeServiceWithMockClient(array $overrides = []): DapodikSyncService
    {
        DapodikConfig::create([
            'npsn' => '40319999',
            'token' => 'tok-test',
            'host' => 'localhost',
            'port' => 5774,
            'protocol' => 'http',
            'archive_unlisted' => false,
        ]);

        $client = $this->createMock(DapodikClient::class);
        $client->method('getSekolah')->willReturn($overrides['sekolah'] ?? [
            ['npsn' => '40319999', 'nama' => 'SDN Uji Auto Semester'],
        ]);
        $client->method('getRombonganBelajar')->willReturn($overrides['rombel'] ?? [
            ['rombongan_belajar_id' => 'r-1', 'nama' => '4A', 'tingkat_pendidikan_id' => '4'],
        ]);
        $client->method('getGtk')->willReturn($overrides['gtk'] ?? []);
        $client->method('getPesertaDidik')->willReturn($overrides['peserta_didik'] ?? [
            ['peserta_didik_id' => 'pd-1', 'nama' => 'Budi', 'nisn' => '0011223344', 'jenis_kelamin' => 'L', 'rombongan_belajar_id' => 'r-1', 'nama_rombel' => '4A'],
        ]);

        $service = new DapodikSyncService;
        $prop = new ReflectionProperty(DapodikSyncService::class, 'client');
        $prop->setAccessible(true);
        $prop->setValue($service, $client);

        return $service;
    }

    public function test_sinkron_penuh_semester_lebih_baru_otomatis_mengaktifkan_semester(): void
    {
        $tenant = $this->createTenant('40319001', 'sdn-auto-1');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20252',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'genap',
            ]);

            $semesterAktif = app(SemesterAktifService::class);
            $semesterAktif->activate($sLama, SemesterAktifService::SUMBER_MANUAL);
            $this->assertSame('20252', $semesterAktif->current()?->semester_id);

            $syncService = $this->makeServiceWithMockClient();
            $result = $syncService->commit('20261');

            $this->assertSame([], $result['errors']);
            $this->assertTrue($result['semester_activated']['activated']);
            $this->assertSame('20261', $result['semester_activated']['semester_id']);
            $this->assertNotNull($result['semester_activated']['message']);
            $this->assertSame('20261', $semesterAktif->current()?->semester_id);
            $this->assertSame('2026/2027 (ganjil)', semesterAktifLabel());
        });
    }

    public function test_sinkron_semester_lebih_lama_tidak_menurunkan_semester_aktif(): void
    {
        $tenant = $this->createTenant('40319002', 'sdn-auto-2');

        TenantContext::run($tenant->id, function () {
            $sBaru = Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            $semesterAktif = app(SemesterAktifService::class);
            $semesterAktif->activate($sBaru, SemesterAktifService::SUMBER_MANUAL);

            $syncService = $this->makeServiceWithMockClient();
            $result = $syncService->commit('20251');

            $this->assertSame([], $result['errors']);
            $this->assertFalse($result['semester_activated']['activated']);
            $this->assertSame('20261', $semesterAktif->current()?->semester_id);
        });
    }

    public function test_sinkron_parsial_dengan_error_tidak_mengubah_semester_aktif(): void
    {
        $tenant = $this->createTenant('40319003', 'sdn-auto-3');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20252',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'genap',
            ]);

            $semesterAktif = app(SemesterAktifService::class);
            $semesterAktif->activate($sLama, SemesterAktifService::SUMBER_MANUAL);

            // Siswa tanpa rombel memicu gagal=1 + errors tidak kosong
            $syncService = $this->makeServiceWithMockClient([
                'peserta_didik' => [
                    ['peserta_didik_id' => 'pd-err', 'nama' => 'Tanpa Rombel', 'nisn' => '0099887766'],
                ],
            ]);
            $result = $syncService->commit('20261');

            $this->assertNotEmpty($result['errors']);
            $this->assertFalse($result['semester_activated']['activated']);
            $this->assertSame('20252', $semesterAktif->current()?->semester_id);
        });
    }

    public function test_auto_aktivasi_terisolasi_antar_sekolah(): void
    {
        $tenantA = $this->createTenant('40319004', 'sdn-auto-a');
        $tenantB = $this->createTenant('40319005', 'sdn-auto-b');

        $semesterAktif = app(SemesterAktifService::class);

        $semB = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20252',
            'tahun_ajaran' => '2025/2026',
            'nama_semester' => 'genap',
        ]));
        $semesterAktif->activate($semB, SemesterAktifService::SUMBER_MANUAL);

        TenantContext::run($tenantA->id, function () {
            $syncService = $this->makeServiceWithMockClient();
            $result = $syncService->commit('20261');
            $this->assertTrue($result['semester_activated']['activated']);
        });

        $this->assertSame('20261', $semesterAktif->current($tenantA->id)?->semester_id);
        $this->assertSame('20252', $semesterAktif->current($tenantB->id)?->semester_id);
    }
}
