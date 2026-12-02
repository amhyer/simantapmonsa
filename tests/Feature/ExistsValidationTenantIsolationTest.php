<?php

namespace Tests\Feature;

use App\Models\Catatan;
use App\Models\Dimensi;
use App\Models\Kehadiran;
use App\Models\PengaturanGuru;
use App\Models\PresensiPegawai;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class ExistsValidationTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_peta_kelas_store_dan_pindah_dan_keluarkan_menolak_id_tenant_b(): void
    {
        $adminA = $this->tenantA['admin'];
        $guruB = $this->tenantB['guru'];
        $siswaB = $this->tenantB['siswa'];

        $this->actingAs($adminA)
            ->postJson(route('admin.peta-kelas.store'), [
                'guru_id' => $guruB->id,
                'kelas' => '6Z',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['guru_id']);

        $this->assertSame(0, PengaturanGuru::where('guru_id', $guruB->id)->where('kelas', '6Z')->count());

        $this->actingAs($adminA)
            ->postJson(route('admin.peta-kelas.pindah'), [
                'siswa_id' => $siswaB->id,
                'guru_id' => $this->tenantA['guru']->id,
                'kelas' => '6A',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['siswa_id']);

        $this->actingAs($adminA)
            ->postJson(route('admin.peta-kelas.keluarkan'), [
                'siswa_id' => $siswaB->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['siswa_id']);

        $siswaBFresh = Siswa::withoutGlobalScopes()->find($siswaB->id);
        $this->assertSame($guruB->id, $siswaBFresh->guru_id);
    }

    public function test_peta_kelas_get_kelas_options_harus_menolak_guru_id_tenant_b(): void
    {
        $adminA = $this->tenantA['admin'];
        $guruB = $this->tenantB['guru'];

        $missingResponse = $this->actingAs($adminA)
            ->getJson(route('admin.peta-kelas.kelas-options', ['guru_id' => 999999]));

        $tenantBResponse = $this->actingAs($adminA)
            ->getJson(route('admin.peta-kelas.kelas-options', ['guru_id' => $guruB->id]));

        // (a) Status respons harus menolak ID Tenant B sama seperti ID tidak ada (422/404)
        $this->assertContains(
            $tenantBResponse->status(),
            [404, 422],
            "getKelasOptions mengembalikan {$tenantBResponse->status()} untuk guru_id milik Tenant B (seharusnya 404/422 dan identik dengan ID tidak ada)."
        );
        $this->assertSame($missingResponse->status(), $tenantBResponse->status());
    }

    public function test_peta_kelas_get_kelas_options_tidak_membocorkan_data_dan_tidak_mengubah_db(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        PengaturanGuru::create([
            'guru_id' => $this->tenantB['guru']->id,
            'nama_guru' => $this->tenantB['guru']->nama_lengkap,
            'kelas' => 'Kelas Rahasia B',
            'kkm' => 75,
            'semester' => 'Ganjil',
            'tahun_pelajaran' => '2026/2027',
        ]);
        TenantContext::clear();

        $beforeCount = PengaturanGuru::count();

        $response = $this->actingAs($this->tenantA['admin'])
            ->getJson(route('admin.peta-kelas.kelas-options', ['guru_id' => $this->tenantB['guru']->id]));

        // (b) Tidak ada record baru/berubah di DB (Tenant A maupun B)
        $this->assertSame($beforeCount, PengaturanGuru::count());

        // (c) Data Tenant B tidak muncul di respons
        $this->assertStringNotContainsString('Kelas Rahasia B', (string) $response->getContent());
    }

    public function test_guru_kehadiran_store_menolak_jadwal_dan_siswa_tenant_b(): void
    {
        $guruA = $this->tenantA['guru'];
        $jadwalB = $this->tenantB['jadwal'];
        $siswaB = $this->tenantB['siswa'];

        $response = $this->actingAs($guruA)
            ->postJson(route('guru.kehadiran.store'), [
                'jadwal_pelajaran_id' => $jadwalB->id,
                'siswa_id' => $siswaB->id,
                'status' => 'H',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['jadwal_pelajaran_id', 'siswa_id']);
        $this->assertSame(0, Kehadiran::withoutGlobalScopes()->where('siswa_id', $siswaB->id)->count());
    }

    public function test_guru_catatan_store_status_menolak_siswa_tenant_b(): void
    {
        $guruA = $this->tenantA['guru'];
        $siswaB = $this->tenantB['siswa'];

        $response = $this->actingAs($guruA)
            ->postJson(route('guru.catatan.store'), [
                'siswa_id' => $siswaB->id,
                'tanggal' => now()->toDateString(),
                'jenis' => 'umum',
                'catatan' => 'Catatan Lintas Tenant',
            ]);

        // (a) Status respons harus menolak secara eksplisit (422/403/404)
        $this->assertContains(
            $response->status(),
            [403, 404, 422],
            "CatatanController::store mengembalikan {$response->status()} untuk siswa_id Tenant B (seharusnya 403/404/422)."
        );
    }

    public function test_guru_catatan_store_tidak_menulis_db_dan_index_tidak_bocor_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        Catatan::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => $this->tenantB['guru']->id,
            'siswa_id' => $this->tenantB['siswa']->id,
            'nama_guru' => $this->tenantB['guru']->nama_lengkap,
            'nama_siswa' => $this->tenantB['siswa']->nama_peserta_didik,
            'tanggal' => now()->toDateString(),
            'jenis' => 'umum',
            'catatan' => 'Catatan Rahasia Tenant B',
        ]);
        TenantContext::clear();

        $beforeCountAll = Catatan::withoutGlobalScopes()->count();
        $guruA = $this->tenantA['guru'];
        $siswaB = $this->tenantB['siswa'];

        $this->actingAs($guruA)
            ->postJson(route('guru.catatan.store'), [
                'siswa_id' => $siswaB->id,
                'tanggal' => now()->toDateString(),
                'jenis' => 'umum',
                'catatan' => 'Catatan Lintas Tenant',
            ]);

        // (b) Tidak ada record baru/berubah di DB pada Tenant A maupun Tenant B
        $this->assertSame($beforeCountAll, Catatan::withoutGlobalScopes()->count());
        $this->assertSame(0, Catatan::withoutGlobalScopes()->where('catatan', 'Catatan Lintas Tenant')->count());

        // (c) Data Tenant B tidak muncul di daftar index Tenant A
        $this->actingAs($guruA)
            ->get(route('guru.catatan.index'))
            ->assertOk()
            ->assertDontSee('Catatan Rahasia Tenant B');
    }

    public function test_guru_dimensi_store_status_menolak_siswa_tenant_b(): void
    {
        $guruA = $this->tenantA['guru'];
        $siswaB = $this->tenantB['siswa'];

        $response = $this->actingAs($guruA)
            ->postJson(route('guru.dimensi.store'), [
                'siswa_id' => $siswaB->id,
                'no_dimensi' => 2,
                'dimensi' => 'Dimensi Lintas Tenant',
                'skor' => 3,
            ]);

        // (a) Status respons harus menolak secara eksplisit (422/403/404)
        $this->assertContains(
            $response->status(),
            [403, 404, 422],
            "DimensiController::store mengembalikan {$response->status()} untuk siswa_id Tenant B (seharusnya 403/404/422)."
        );
    }

    public function test_guru_dimensi_store_tidak_menulis_db_dan_index_tidak_bocor_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        Dimensi::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => $this->tenantB['guru']->id,
            'siswa_id' => $this->tenantB['siswa']->id,
            'nama_guru' => $this->tenantB['guru']->nama_lengkap,
            'nama_siswa' => $this->tenantB['siswa']->nama_peserta_didik,
            'no_dimensi' => 1,
            'dimensi' => 'Dimensi Rahasia Tenant B',
            'skor' => 4,
        ]);
        TenantContext::clear();

        $beforeCountAll = Dimensi::withoutGlobalScopes()->count();
        $guruA = $this->tenantA['guru'];
        $siswaB = $this->tenantB['siswa'];

        $this->actingAs($guruA)
            ->postJson(route('guru.dimensi.store'), [
                'siswa_id' => $siswaB->id,
                'no_dimensi' => 2,
                'dimensi' => 'Dimensi Lintas Tenant',
                'skor' => 3,
            ]);

        // (b) Tidak ada record baru/berubah di DB pada Tenant A maupun Tenant B
        $this->assertSame($beforeCountAll, Dimensi::withoutGlobalScopes()->count());
        $this->assertSame(0, Dimensi::withoutGlobalScopes()->where('dimensi', 'Dimensi Lintas Tenant')->count());

        // (c) Data Tenant B tidak muncul di daftar index Tenant A
        $this->actingAs($guruA)
            ->get(route('guru.dimensi.index'))
            ->assertOk()
            ->assertDontSee('Dimensi Rahasia Tenant B');
    }

    public function test_admin_presensi_koreksi_menolak_user_id_tenant_b(): void
    {
        $adminA = $this->tenantA['admin'];
        $guruB = $this->tenantB['guru'];

        $response = $this->actingAs($adminA)
            ->postJson(route('admin.presensi.pegawai.koreksi'), [
                'user_id' => $guruB->id,
                'tanggal' => now()->toDateString(),
                'status' => 'hadir',
                'jam_masuk' => '07:00',
                'alasan_koreksi' => 'Uji lintas tenant',
            ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
        $this->assertSame(
            0,
            PresensiPegawai::withoutGlobalScopes()->where('user_id', $guruB->id)->count()
        );
    }
}
