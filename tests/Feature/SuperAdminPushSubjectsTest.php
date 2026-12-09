<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminPushSubjectsTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        return User::create([
            'nama_lengkap' => 'Super Admin Test',
            'nama_pengguna' => 'superadmin_ref_test',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'super_admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
    }

    private function createTenant(): Tenant
    {
        return Tenant::create([
            'npsn' => '40301234',
            'nama_sekolah' => 'SD Negeri Uji Referensi',
            'slug' => 'sdn-uji-referensi',
            'subdomain' => 'sdn-uji-referensi',
            'aktif' => true,
            'status' => 'active',
        ]);
    }

    public function test_push_subjects_tidak_500_saat_sekolah_sudah_punya_mapel_dengan_kode_berbeda(): void
    {
        $superAdmin = $this->createSuperAdmin();
        $tenant = $this->createTenant();

        // Mapel bawaan sekolah dengan kode berbeda dari paket pusat (BIND vs BIN, PP vs PPKN, MLBD vs MULOK)
        MataPelajaran::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'kode' => 'BIND',
            'nama' => 'Bahasa Indonesia',
            'jenjang' => 'SD',
            'kelompok' => 'Wajib',
            'urutan' => 1,
            'masuk_transkrip' => false,
            'aktif' => true,
        ]);
        MataPelajaran::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'kode' => 'PP',
            'nama' => 'Pendidikan Pancasila',
            'jenjang' => 'SD',
            'kelompok' => 'Wajib',
            'urutan' => 2,
            'masuk_transkrip' => true,
            'aktif' => true,
        ]);
        MataPelajaran::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'kode' => 'MLBD',
            'nama' => 'Muatan Lokal Bahasa Daerah',
            'jenjang' => 'SD',
            'kelompok' => 'Muatan Lokal',
            'urutan' => 9,
            'masuk_transkrip' => true,
            'aktif' => true,
        ]);

        $response = $this->actingAs($superAdmin)
            ->from(route('superadmin.references.index'))
            ->post(route('superadmin.references.push-subjects'), [
                'target_scope' => 'selected',
                'tenant_ids' => [$tenant->id],
                'jenjang' => 'SD',
            ]);

        $response->assertRedirect(route('superadmin.references.index'));
        $response->assertSessionHas('success');

        // Kode milik sekolah tetap dipertahankan (tidak ditimpa oleh kode pusat)
        $bind = MataPelajaran::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('nama', 'Bahasa Indonesia')
            ->where('jenjang', 'SD')
            ->firstOrFail();
        $this->assertSame('BIND', $bind->kode);
        $this->assertTrue($bind->masuk_transkrip);

        $pp = MataPelajaran::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('nama', 'Pendidikan Pancasila')
            ->where('jenjang', 'SD')
            ->firstOrFail();
        $this->assertSame('PP', $pp->kode);

        // Mapel lain dari paket pusat ikut ditambahkan
        $this->assertDatabaseHas('mata_pelajaran', [
            'tenant_id' => $tenant->id,
            'kode' => 'MTK',
            'nama' => 'Matematika',
            'jenjang' => 'SD',
        ]);

        // Total 9 mapel Kurmer SD tanpa duplikat
        $this->assertSame(
            9,
            MataPelajaran::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenant->id)
                ->where('jenjang', 'SD')
                ->count()
        );
    }

    public function test_get_superadmin_referensi_mapel_redirect_ke_halaman_referensi(): void
    {
        $superAdmin = $this->createSuperAdmin();

        $response = $this->actingAs($superAdmin)
            ->get('/superadmin/referensi/mapel');

        $response->assertRedirect(route('superadmin.references.index'));
    }

    public function test_halaman_error_405_tersedia(): void
    {
        $this->assertFileExists(resource_path('views/errors/405.blade.php'));
    }
}
