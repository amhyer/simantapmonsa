<?php

namespace Tests\Feature\Services;

use App\Models\NilaiErapot;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Tka\DayaSerap\TkaDayaSerapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TkaDayaSerapServiceTest extends TestCase
{
    use RefreshDatabase;

    private TkaDayaSerapService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(TkaDayaSerapService::class);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_resolve_jenjang_menghormati_parameter_eksplisit_dan_profil_sekolah(): void
    {
        $tenantSmp = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SMPN 1 Uji',
            'subdomain' => 'smpn-1-uji',
            'aktif' => true,
        ]);
        TenantContext::set($tenantSmp->id);
        SekolahSettings::create([
            'tenant_id' => $tenantSmp->id,
            'nama_sekolah' => 'SMPN 1 Uji',
            'jenjang' => 'SMP',
        ]);

        $this->assertSame('SMP', $this->service->resolveJenjang(null, $tenantSmp->id));
        $this->assertSame('SD', $this->service->resolveJenjang('sd', $tenantSmp->id));
        $this->assertSame('SMP', $this->service->resolveJenjang('SMP', $tenantSmp->id));
    }

    public function test_build_report_terisolasi_per_tenant_dan_filter_kelas_akurat(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Daya Serap A',
            'subdomain' => 'sdn-ds-a',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Daya Serap B',
            'subdomain' => 'sdn-ds-b',
            'aktif' => true,
        ]);

        // Tenant A: 2 siswa (kelas 6A nilai 90, kelas 6B nilai 60)
        TenantContext::set($tenantA->id);
        $guruA = User::factory()->guru()->create(['tenant_id' => $tenantA->id]);
        $siswaA1 = Siswa::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'nis' => '6101',
            'nama_peserta_didik' => 'Siswa A 6A',
            'jenis_kelamin' => 'L',
            'kelas' => '6A',
            'aktif' => true,
        ]);
        $siswaA2 = Siswa::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'nis' => '6102',
            'nama_peserta_didik' => 'Siswa A 6B',
            'jenis_kelamin' => 'P',
            'kelas' => '6B',
            'aktif' => true,
        ]);
        NilaiErapot::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'siswa_id' => $siswaA1->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 90,
        ]);
        NilaiErapot::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $guruA->id,
            'siswa_id' => $siswaA2->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6B',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 60,
        ]);

        // Tenant B: 1 siswa kelas 6A nilai 20 (tidak boleh bocor ke laporan Tenant A)
        TenantContext::set($tenantB->id);
        $guruB = User::factory()->guru()->create(['tenant_id' => $tenantB->id]);
        $siswaB1 = Siswa::create([
            'tenant_id' => $tenantB->id,
            'guru_id' => $guruB->id,
            'nis' => '6201',
            'nama_peserta_didik' => 'Siswa B 6A',
            'jenis_kelamin' => 'L',
            'kelas' => '6A',
            'aktif' => true,
        ]);
        NilaiErapot::create([
            'tenant_id' => $tenantB->id,
            'guru_id' => $guruB->id,
            'siswa_id' => $siswaB1->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '6A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 20,
        ]);

        // Laporan penuh Tenant A
        TenantContext::set($tenantA->id);
        $reportAll = $this->service->buildReport('SD', 'matematika', '', null, $tenantA->id);
        $this->assertSame('SD', $reportAll['jenjang']);
        $this->assertSame(['6A', '6B'], $reportAll['daftar_kelas']);
        $this->assertSame(2, $reportAll['statistik_mapel']['matematika']['jumlah_siswa']);
        $this->assertEquals(75.0, $reportAll['statistik_mapel']['matematika']['rerata']);

        // Laporan filter kelas 6A Tenant A (harus 90.0, bukan tercampur siswa 6A Tenant B yang bernilai 20)
        $report6A = $this->service->buildReport('SD', 'matematika', '6A', null, $tenantA->id);
        $this->assertSame(1, $report6A['statistik_mapel']['matematika']['jumlah_siswa']);
        $this->assertEquals(90.0, $report6A['statistik_mapel']['matematika']['rerata']);
    }
}
