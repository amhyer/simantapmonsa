<?php

namespace Tests\Feature;

use App\Models\Dimensi;
use App\Models\Kebiasaan;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class IntraTenantAuthorizationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    private User $ortuA1;

    private Siswa $siswaA2;

    private User $guruA2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();

        TenantContext::set($this->tenantA['tenant']->id);

        // Guru kedua di Tenant A (kelas berbeda)
        $this->guruA2 = User::factory()->guru()->create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'nama_pengguna' => 'guru_iso_a2',
            'email' => 'guru.iso.a2@example.test',
            'nama_lengkap' => 'Guru Kedua Tenant A',
        ]);

        // Siswa kedua di Tenant A (anak orang lain & milik guruA2)
        $this->siswaA2 = Siswa::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'guru_id' => $this->guruA2->id,
            'semester_id' => $this->tenantA['semester']->id,
            'nama_guru' => $this->guruA2->nama_lengkap,
            'nis' => 'NISA002',
            'nama_peserta_didik' => 'Siswa Lain Tenant A',
            'kelas' => '6B',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        // Orang tua 1 di Tenant A, hanya tertaut ke siswaA1 (BUKAN siswaA2)
        $this->ortuA1 = User::factory()->ortu()->create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'nama_pengguna' => 'ortu_iso_a1',
            'email' => 'ortu.iso.a1@example.test',
            'nama_lengkap' => 'Orang Tua Satu Tenant A',
            'terhubung_dengan' => [$this->tenantA['siswa']->id],
        ]);

        TenantContext::clear();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_ortu_kebiasaan_store_status_menolak_siswa_anak_orang_lain_di_tenant_sama(): void
    {
        $response = $this->actingAs($this->ortuA1)
            ->postJson(route('ortu.kebiasaan.store'), [
                'siswa_id' => $this->siswaA2->id,
                'tanggal' => now()->toDateString(),
                'bangun_pagi' => 4,
                'catatan' => 'Kebiasaan Lintas Anak',
            ]);

        // (a) Status respons harus ditolak (403/422)
        $this->assertContains($response->status(), [403, 422]);
    }

    public function test_ortu_kebiasaan_store_tidak_menulis_db_dan_index_tidak_bocor_anak_orang_lain(): void
    {
        TenantContext::set($this->tenantA['tenant']->id);
        Kebiasaan::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantA['tenant']->id,
            'siswa_id' => $this->siswaA2->id,
            'tanggal' => now()->toDateString(),
            'bangun_pagi' => 3,
            'catatan_orang_tua' => 'Catatan Kebiasaan Rahasia Anak Lain',
        ]);
        TenantContext::clear();

        $beforeCount = Kebiasaan::withoutGlobalScopes()->count();

        $this->actingAs($this->ortuA1)
            ->postJson(route('ortu.kebiasaan.store'), [
                'siswa_id' => $this->siswaA2->id,
                'tanggal' => now()->toDateString(),
                'bangun_pagi' => 4,
                'catatan' => 'Kebiasaan Lintas Anak',
            ]);

        // (b) Tidak ada record baru/berubah di DB
        $this->assertSame($beforeCount, Kebiasaan::withoutGlobalScopes()->count());
        $this->assertSame(0, Kebiasaan::withoutGlobalScopes()->where('catatan_orang_tua', 'Kebiasaan Lintas Anak')->count());

        // (c) Data anak orang lain tidak muncul di index Ortu 1
        $this->actingAs($this->ortuA1)
            ->get(route('ortu.kebiasaan.index'))
            ->assertOk()
            ->assertDontSee('Catatan Kebiasaan Rahasia Anak Lain');
    }

    #[Group('tenant-leak-known')]
    public function test_ortu_kebiasaan_store_cross_tenant_menolak_siswa_tenant_b(): void
    {
        $missingResp = $this->actingAs($this->ortuA1)
            ->postJson(route('ortu.kebiasaan.store'), [
                'siswa_id' => 999999,
                'tanggal' => now()->toDateString(),
                'bangun_pagi' => 4,
            ]);

        $crossTenantResp = $this->actingAs($this->ortuA1)
            ->postJson(route('ortu.kebiasaan.store'), [
                'siswa_id' => $this->tenantB['siswa']->id,
                'tanggal' => now()->toDateString(),
                'bangun_pagi' => 4,
            ]);

        // Status harus identik dengan ID tidak ada (422), bukan 403 oracle
        $this->assertSame($missingResp->status(), $crossTenantResp->status());
    }

    #[Group('tenant-leak-known')]
    public function test_guru_tka_store_status_saat_mengirim_siswa_di_luar_kelas_sendiri_dan_tenant_lain(): void
    {
        $guruA1 = $this->tenantA['guru'];

        // Intra-tenant: siswaA2 milik guruA2 (di luar kelas guruA1)
        $intraResp = $this->actingAs($guruA1)
            ->postJson(route('guru.tka.store'), [
                'siswa_id' => $this->siswaA2->id,
                'no_dimensi' => 1,
                'dimensi' => 'Penalaran Kritis',
                'skor' => 3,
            ]);

        // Cross-tenant: siswaB milik Tenant B
        $crossResp = $this->actingAs($guruA1)
            ->postJson(route('guru.tka.store'), [
                'siswa_id' => $this->tenantB['siswa']->id,
                'no_dimensi' => 1,
                'dimensi' => 'Penalaran Kritis',
                'skor' => 3,
            ]);

        $this->assertContains(
            $intraResp->status(),
            [403, 404, 422],
            "Guru\\TKAController::store mengembalikan {$intraResp->status()} untuk siswa di luar kelas guru (intra-tenant)."
        );
        $this->assertContains(
            $crossResp->status(),
            [403, 404, 422],
            "Guru\\TKAController::store mengembalikan {$crossResp->status()} untuk siswa Tenant B (cross-tenant)."
        );
    }

    public function test_guru_tka_store_tidak_menulis_db_untuk_siswa_di_luar_kelas_atau_tenant_lain(): void
    {
        $beforeCount = Dimensi::withoutGlobalScopes()->count();
        $guruA1 = $this->tenantA['guru'];

        $this->actingAs($guruA1)
            ->postJson(route('guru.tka.store'), [
                'siswa_id' => $this->siswaA2->id,
                'no_dimensi' => 1,
                'dimensi' => 'TKA Intra Tidak Sah',
                'skor' => 3,
            ]);

        $this->actingAs($guruA1)
            ->postJson(route('guru.tka.store'), [
                'siswa_id' => $this->tenantB['siswa']->id,
                'no_dimensi' => 1,
                'dimensi' => 'TKA Cross Tidak Sah',
                'skor' => 3,
            ]);

        // (b) Tidak ada record baru tertulis di DB untuk siswa luar kelas maupun Tenant B
        $this->assertSame($beforeCount, Dimensi::withoutGlobalScopes()->count());
        $this->assertSame(0, Dimensi::withoutGlobalScopes()->where('dimensi', 'TKA Intra Tidak Sah')->count());
        $this->assertSame(0, Dimensi::withoutGlobalScopes()->where('dimensi', 'TKA Cross Tidak Sah')->count());
    }
}
