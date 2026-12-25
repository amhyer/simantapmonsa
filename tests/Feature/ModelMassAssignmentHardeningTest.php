<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\CbtResult;
use App\Models\DapodikConfig;
use App\Models\DapodikImportLog;
use App\Models\DapodikSyncLog;
use App\Models\Nilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModelMassAssignmentHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_kolom_sensitif_tidak_bisa_diisi_lewat_mass_assignment(): void
    {
        $nilai = new Nilai;
        $nilai->fill(['tenant_id' => 999, 'nilai' => 85]);
        $this->assertNull($nilai->tenant_id);
        $this->assertEquals(85, (float) $nilai->nilai);

        $semester = new Semester;
        $semester->fill([
            'tenant_id' => 999,
            'semester_id' => '20261',
            'dikunci_at' => now(),
            'dikunci_oleh' => 1,
            'alasan_buka_kunci' => 'bypass',
        ]);
        $this->assertNull($semester->tenant_id);
        $this->assertNull($semester->dikunci_at);
        $this->assertNull($semester->dikunci_oleh);
        $this->assertNull($semester->alasan_buka_kunci);

        $cbtResult = new CbtResult;
        $cbtResult->fill([
            'id' => 9999,
            'tenant_id' => 999,
            'score' => 100.0,
            'correct_count' => 50,
            'submitted_at' => now(),
        ]);
        $this->assertNull($cbtResult->id);
        $this->assertNull($cbtResult->tenant_id);
        $this->assertNull($cbtResult->score);
        $this->assertNull($cbtResult->correct_count);
        $this->assertNull($cbtResult->submitted_at);

        $config = new DapodikConfig;
        $config->fill([
            'id' => 'tenant-999',
            'tenant_id' => 999,
            'tenant_owned' => true,
            'allow_insecure_in_production' => true,
            'host' => '127.0.0.1',
        ]);
        $this->assertNull($config->id);
        $this->assertNull($config->tenant_id);
        $this->assertNull($config->tenant_owned);
        $this->assertNull($config->allow_insecure_in_production);
        $this->assertSame('127.0.0.1', $config->host);

        $importLog = new DapodikImportLog;
        $importLog->fill([
            'tenant_id' => 999,
            'tenant_owned' => true,
            'nama_sekolah' => 'SDN Uji',
        ]);
        $this->assertNull($importLog->tenant_id);
        $this->assertNull($importLog->tenant_owned);
        $this->assertSame('SDN Uji', $importLog->nama_sekolah);

        $syncLog = new DapodikSyncLog;
        $syncLog->fill([
            'tenant_id' => 999,
            'tenant_owned' => true,
            'tipe' => 'siswa',
        ]);
        $this->assertNull($syncLog->tenant_id);
        $this->assertNull($syncLog->tenant_owned);
        $this->assertSame('siswa', $syncLog->tipe);

        $apiKey = new ApiKey;
        $apiKey->fill([
            'name' => 'Bridge Uji',
            'key' => 'plaintext-injected',
            'key_hash' => hash('sha256', 'injected'),
        ]);
        $this->assertSame('Bridge Uji', $apiKey->name);
        $this->assertNull($apiKey->key);
        $this->assertNull($apiKey->key_hash);

        $user = new User;
        $user->fill(['email_verified_at' => now(), 'nama_lengkap' => 'Uji']);
        $this->assertNull($user->email_verified_at);
    }

    public function test_http_store_nilai_mengabaikan_tenant_id_palsu_dan_tetap_memakai_tenant_aktif(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tenant A',
            'npsn' => '40320001',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Tenant B',
            'npsn' => '40320002',
            'aktif' => true,
        ]);

        $guruA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Guru A',
            'nama_pengguna' => 'guru_ma_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $siswaA = TenantContext::run($tenantA->id, function () use ($guruA): Siswa {
            Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            return Siswa::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guruA->id,
                'nis' => 'MA-001',
                'nama_peserta_didik' => 'Siswa A',
                'kelas' => '5A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
        });

        $this->actingAs($guruA)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->post(route('guru.nilai.store'), [
                'siswa_id' => $siswaA->id,
                'tanggal' => '2026-08-15',
                'jenis' => 'Tugas',
                'judul_penilaian' => 'Uji Mass Assignment',
                'mata_pelajaran' => 'Matematika',
                'nilai' => 88,
                'tenant_id' => $tenantB->id,
            ])
            ->assertRedirect();

        $nilai = Nilai::withoutGlobalScopes()->where('judul_penilaian', 'Uji Mass Assignment')->first();
        $this->assertNotNull($nilai);
        $this->assertSame($tenantA->id, (int) $nilai->tenant_id);
    }

    public function test_http_update_profil_tidak_bisa_eskalasi_peran_atau_tenant_id(): void
    {
        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Profil A',
            'npsn' => '40320003',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Profil B',
            'npsn' => '40320004',
            'aktif' => true,
        ]);

        $guru = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Guru Profil',
            'nama_pengguna' => 'guru_profil_ma',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $this->actingAs($guru)
            ->withSession(['active_tenant_id' => $tenantA->id])
            ->put(route('account.profile.update'), [
                'nama_lengkap' => 'Guru Profil Baru',
                'peran' => 'super_admin',
                'tenant_id' => $tenantB->id,
                'email_verified_at' => now()->toDateTimeString(),
            ]);

        $guru->refresh();
        $this->assertSame('guru', $guru->peran);
        $this->assertSame($tenantA->id, (int) $guru->tenant_id);
        $this->assertNull($guru->email_verified_at);
    }

    public function test_dapodik_dan_api_key_tetap_bekerja_setelah_hardening_fillable(): void
    {
        $singleton1 = DapodikConfig::getInstance();
        $singleton2 = DapodikConfig::getInstance();
        $this->assertSame('singleton', $singleton1->id);
        $this->assertSame($singleton1->id, $singleton2->id);
        $this->assertSame(1, DapodikConfig::withoutGlobalScopes()->whereKey('singleton')->count());

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Dapodik Hardening A',
            'npsn' => '40320011',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Dapodik Hardening B',
            'npsn' => '40320012',
            'aktif' => true,
        ]);

        $adminA = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nama_lengkap' => 'Admin Dapodik A',
            'nama_pengguna' => 'admin_dapo_ma_a',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        TenantContext::run($tenantA->id, function () use ($tenantA, $tenantB, $adminA): void {
            $cfg1 = DapodikConfig::getInstance();
            $cfg2 = DapodikConfig::getInstance();
            $this->assertSame('tenant-'.$tenantA->id, $cfg1->id);
            $this->assertSame($cfg1->id, $cfg2->id);
            $this->assertSame($tenantA->id, (int) $cfg1->tenant_id);

            $importLog = DapodikImportLog::create([
                'tenant_id' => $tenantB->id,
                'tenant_owned' => false,
                'user_id' => $adminA->id,
                'nama_sekolah' => 'Log Import A',
                'total_siswa' => 10,
                'berhasil' => 10,
                'gagal' => 0,
            ]);
            $this->assertSame($tenantA->id, (int) $importLog->tenant_id);
            $this->assertTrue((bool) $importLog->tenant_owned);

            $syncLog = DapodikSyncLog::create([
                'tenant_id' => $tenantB->id,
                'tenant_owned' => false,
                'user_id' => $adminA->id,
                'tipe' => 'siswa',
                'nama_sekolah' => 'Log Sync A',
            ]);
            $this->assertSame($tenantA->id, (int) $syncLog->tenant_id);
            $this->assertTrue((bool) $syncLog->tenant_owned);

            $generated = ApiKey::generate($adminA->id, 'Bridge A');
            /** @var ApiKey $apiKey */
            $apiKey = $generated['model'];
            $plaintext = $generated['plaintext_key'];

            $this->assertNull($apiKey->key);
            $this->assertSame(hash('sha256', $plaintext), $apiKey->key_hash);
            $this->assertTrue($apiKey->verifyKey($plaintext));
            $this->assertFalse($apiKey->verifyKey('salah-kunci'));
        });
    }
}
