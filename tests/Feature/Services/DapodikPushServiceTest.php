<?php

namespace Tests\Feature\Services;

use App\Models\DapodikConfig;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Dapodik\DapodikPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DapodikPushServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Push Dapodik',
            'subdomain' => 'sdn-push-dapodik',
            'aktif' => true,
        ]);
        TenantContext::set($this->tenant->id);

        DapodikConfig::getInstance()->update([
            'npsn' => '40310001',
            'token' => 'token-uji-123',
            'host' => '93.184.216.34',
            'port' => 5774,
            'protocol' => 'http',
        ]);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_push_sekolah_gagal_rapi_tanpa_data_dan_berhasil_saat_api_ok(): void
    {
        $service = new DapodikPushService;

        // 1. Tanpa SekolahSettings
        $emptyResult = $service->pushSekolah();
        $this->assertSame(0, $emptyResult['berhasil']);
        $this->assertSame(1, $emptyResult['gagal']);
        $this->assertNotEmpty($emptyResult['errors']);

        // 2. Dengan SekolahSettings & API sukses
        SekolahSettings::create([
            'tenant_id' => $this->tenant->id,
            'npsn' => '40310001',
            'nama_sekolah' => 'SDN Uji Push Dapodik',
            'alamat' => 'Jl. Pendidikan No. 1',
            'jenjang' => 'SD',
        ]);

        Http::fake([
            'http://93.184.216.34:5774/*' => Http::sequence()
                ->push(['success' => true, 'message' => 'OK'], 200)
                ->push(['success' => false, 'message' => 'Token ditolak'], 401),
        ]);

        $okResult = $service->pushSekolah();
        $this->assertSame(1, $okResult['berhasil']);
        $this->assertSame(0, $okResult['gagal']);

        $failResult = $service->pushSekolah();
        $this->assertSame(0, $failResult['berhasil']);
        $this->assertSame(1, $failResult['gagal']);
        $this->assertNotEmpty($failResult['errors']);
    }

    public function test_push_peserta_didik_menghitung_berhasil_dan_gagal_serta_lewati_arsip(): void
    {
        $guru = User::factory()->guru()->create(['tenant_id' => $this->tenant->id]);
        $semester = Semester::create([
            'tenant_id' => $this->tenant->id,
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'Ganjil',
        ]);

        $service = new DapodikPushService;

        // Belum ada siswa pada semester tersebut
        $noStudent = $service->pushPesertaDidik('20261');
        $this->assertSame(0, $noStudent['berhasil']);
        $this->assertSame(0, $noStudent['gagal']);
        $this->assertNotEmpty($noStudent['errors']);

        // 2 siswa aktif + 1 siswa diarsipkan (harus dilewati)
        Siswa::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'nis' => '5001',
            'nisn' => '0050010001',
            'nama_peserta_didik' => 'Siswa Aktif 1',
            'jenis_kelamin' => 'L',
            'kelas' => '6A',
            'aktif' => true,
        ]);
        Siswa::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'nis' => '5002',
            'nisn' => '0050010002',
            'nama_peserta_didik' => 'Siswa Aktif 2',
            'jenis_kelamin' => 'P',
            'kelas' => '6A',
            'aktif' => true,
        ]);
        Siswa::create([
            'tenant_id' => $this->tenant->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'nis' => '5003',
            'nisn' => '0050010003',
            'nama_peserta_didik' => 'Siswa Arsip',
            'jenis_kelamin' => 'L',
            'kelas' => '6A',
            'aktif' => true,
            'archived_at' => now(),
        ]);

        Http::fake([
            'http://93.184.216.34:5774/*' => Http::sequence()
                ->push(['success' => true], 200)
                ->push(['success' => false, 'message' => 'NISN duplikat'], 422),
        ]);

        $result = $service->pushPesertaDidik('20261');
        $this->assertSame(1, $result['berhasil']);
        $this->assertSame(1, $result['gagal']);
        $this->assertCount(1, $result['errors']);
    }
}
