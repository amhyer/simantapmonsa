<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminObjectPolicyAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_menolak_akses_lintas_tenant_dan_mutasi_super_admin(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Policy A',
            'npsn' => '40330001',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Policy B',
            'npsn' => '40330002',
            'aktif' => true,
        ]);

        $adminA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Admin A',
            'nama_pengguna' => 'admin_pol_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $guruA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Guru A',
            'nama_pengguna' => 'guru_pol_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $guruB = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantB->id,
            'nama_lengkap' => 'Guru B',
            'nama_pengguna' => 'guru_pol_b',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $superAdmin = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'nama_lengkap' => 'Super Admin',
            'nama_pengguna' => 'sa_pol',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'super_admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $siswaA = TenantContext::run($tenantA->id, fn (): Siswa => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'nis' => 'POL-A1',
            'nama_peserta_didik' => 'Siswa Policy A',
            'kelas' => '5A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]));

        $siswaB = TenantContext::run($tenantB->id, fn (): Siswa => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'nis' => 'POL-B1',
            'nama_peserta_didik' => 'Siswa Policy B',
            'kelas' => '5A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]));

        $semesterA = TenantContext::run($tenantA->id, fn (): Semester => Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]));

        $semesterB = TenantContext::run($tenantB->id, fn (): Semester => Semester::create([
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]));

        $apiKeyA = TenantContext::run($tenantA->id, fn (): ApiKey => ApiKey::forceCreate([
            'user_id' => $adminA->id,
            'name' => 'Key A',
            'key' => Str::random(64),
            'abilities' => ['dapodik:import'],
            'active' => true,
        ]));

        $apiKeyB = TenantContext::run($tenantB->id, fn (): ApiKey => ApiKey::forceCreate([
            'user_id' => $guruB->id,
            'name' => 'Key B',
            'key' => Str::random(64),
            'abilities' => ['dapodik:import'],
            'active' => true,
        ]));

        // UserPolicy: sama-tenant OK, lintas-tenant & super_admin DITOLAK
        $this->assertTrue(Gate::forUser($adminA)->allows('manage', $guruA));
        $this->assertFalse(Gate::forUser($adminA)->allows('manage', $guruB));
        $this->assertFalse(Gate::forUser($adminA)->allows('manage', $superAdmin));
        $this->assertFalse(Gate::forUser($guruA)->allows('manage', $guruA));

        // SiswaPolicy (SiswaFotoPolicy::manage & viewAkademik): sama-tenant OK, lintas-tenant DITOLAK
        $this->assertTrue(Gate::forUser($adminA)->allows('manage', $siswaA));
        $this->assertTrue(Gate::forUser($adminA)->allows('viewAkademik', $siswaA));
        $this->assertFalse(Gate::forUser($adminA)->allows('manage', $siswaB));
        $this->assertFalse(Gate::forUser($adminA)->allows('viewAkademik', $siswaB));
        $this->assertFalse(Gate::forUser($guruA)->allows('manage', $siswaA));

        // SemesterPolicy: sama-tenant OK, lintas-tenant DITOLAK
        $this->assertTrue(Gate::forUser($adminA)->allows('manage', $semesterA));
        $this->assertFalse(Gate::forUser($adminA)->allows('manage', $semesterB));
        $this->assertFalse(Gate::forUser($guruA)->allows('manage', $semesterA));

        // ApiKeyPolicy: sama-tenant OK, lintas-tenant DITOLAK
        $this->assertTrue(Gate::forUser($adminA)->allows('manage', $apiKeyA));
        $this->assertFalse(Gate::forUser($adminA)->allows('manage', $apiKeyB));
        $this->assertFalse(Gate::forUser($guruA)->allows('manage', $apiKeyA));

        // Verifikasi HTTP 403 langsung saat admin A mencoba mengedit/menghapus User lintas-tenant atau super_admin
        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->get(route('admin.users.edit', $guruB))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->delete(route('admin.users.destroy', $superAdmin))
            ->assertForbidden();

        $this->actingAs($adminA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('admin.users.toggle-aktif', $guruB))
            ->assertForbidden();
    }
}
