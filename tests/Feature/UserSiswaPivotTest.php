<?php

namespace Tests\Feature;

use App\Http\Controllers\Ortu\HasAnakLookup;
use App\Http\Controllers\Siswa\HasSiswaLookup;
use App\Jobs\ProsesAkunMassalJob;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\UserSiswaLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class UserSiswaPivotTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $npsn, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$npsn,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    private function siswa(Tenant $tenant, User $guru, string $nis): Siswa
    {
        return Siswa::factory()->forGuru($guru)->create([
            'tenant_id' => $tenant->id,
            'nis' => $nis,
            'nisn' => '9'.$nis,
            'nama_peserta_didik' => 'Siswa '.$nis,
        ]);
    }

    public function test_backfill_membuat_pivot_dari_json_dan_nis_tanpa_melewati_sekolah(): void
    {
        $sekolahA = $this->tenant('80100001', 'pivot-a');
        $sekolahB = $this->tenant('80100002', 'pivot-b');

        $guruA = User::factory()->guru()->create(['tenant_id' => $sekolahA->id]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $sekolahB->id]);

        $siswaA = $this->siswa($sekolahA, $guruA, '3001');
        $siswaB = $this->siswa($sekolahB, $guruB, '3002');

        $akunSiswa = User::factory()->siswa()->create([
            'tenant_id' => $sekolahA->id,
            'nama_pengguna' => '3001',
            'terhubung_dengan' => [],
        ]);

        $akunOrtu = User::factory()->ortu()->create([
            'tenant_id' => $sekolahA->id,
            'terhubung_dengan' => [$siswaA->id, $siswaB->id],
        ]);

        $pengawas = User::factory()->create([
            'tenant_id' => $sekolahA->id,
            'peran' => 'pengawas',
            'terhubung_dengan' => [$sekolahA->id],
        ]);

        $this->artisan('siswa:backfill-user-pivot', ['--tenant' => $sekolahA->id])
            ->assertSuccessful();

        $this->assertDatabaseHas('user_siswa', [
            'user_id' => $akunSiswa->id,
            'siswa_id' => $siswaA->id,
            'peran_hubungan' => 'siswa',
        ]);
        $this->assertDatabaseHas('user_siswa', [
            'user_id' => $akunOrtu->id,
            'siswa_id' => $siswaA->id,
            'peran_hubungan' => 'ortu',
        ]);
        $this->assertDatabaseMissing('user_siswa', [
            'user_id' => $akunOrtu->id,
            'siswa_id' => $siswaB->id,
        ]);
        $this->assertDatabaseMissing('user_siswa', ['user_id' => $pengawas->id]);

        // Idempoten: dijalankan ulang tidak menggandakan tautan.
        $sebelum = DB::table('user_siswa')->count();
        $this->artisan('siswa:backfill-user-pivot', ['--tenant' => $sekolahA->id])
            ->assertSuccessful();
        $this->assertSame($sebelum, DB::table('user_siswa')->count());
    }

    public function test_lookup_siswa_memakai_pivot_walau_username_bukan_nis(): void
    {
        $tenant = $this->tenant('80100003', 'pivot-c');
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $siswa = $this->siswa($tenant, $guru, '4001');

        $user = User::factory()->siswa()->create([
            'tenant_id' => $tenant->id,
            'nama_pengguna' => 'akun-khusus-4001',
            'terhubung_dengan' => [],
        ]);

        TenantContext::run($tenant->id, fn () => app(UserSiswaLinkService::class)->attach($user, $siswa, 'siswa'));

        $this->actingAs($user);

        $controller = new class
        {
            use HasSiswaLookup;

            public function siswa(): ?Siswa
            {
                return $this->getSiswa();
            }
        };

        $hasil = TenantContext::run($tenant->id, fn (): ?Siswa => $controller->siswa());

        $this->assertNotNull($hasil);
        $this->assertSame($siswa->id, $hasil->id);
    }

    public function test_lookup_anak_memakai_pivot_dan_mempertahankan_urutan(): void
    {
        $tenant = $this->tenant('80100004', 'pivot-d');
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $anakA = $this->siswa($tenant, $guru, '5001');
        $anakB = $this->siswa($tenant, $guru, '5002');

        $ortu = User::factory()->ortu()->create([
            'tenant_id' => $tenant->id,
            'terhubung_dengan' => [],
        ]);

        TenantContext::run($tenant->id, function () use ($ortu, $anakA, $anakB): void {
            $link = app(UserSiswaLinkService::class);
            $link->attach($ortu, $anakA, 'ortu');
            $link->attach($ortu, $anakB, 'ortu');
        });

        $this->actingAs($ortu);

        $controller = new class
        {
            use HasAnakLookup;

            public function ids(): array
            {
                return $this->anakIds();
            }

            public function daftar(): \Illuminate\Support\Collection
            {
                return $this->anakList();
            }
        };

        [$ids, $daftar] = TenantContext::run($tenant->id, fn (): array => [$controller->ids(), $controller->daftar()]);

        $this->assertSame([$anakA->id, $anakB->id], $ids);
        $this->assertSame([$anakA->id, $anakB->id], $daftar->pluck('id')->all());
    }

    public function test_proses_akun_massal_langsung_menulis_pivot(): void
    {
        $tenant = $this->tenant('80100005', 'pivot-e');
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $siswa = $this->siswa($tenant, $guru, '6001');

        (new ProsesAkunMassalJob([
            'siswa_ids' => [$siswa->id],
            'buat_siswa' => true,
            'buat_ortu' => true,
        ], $tenant->id))->handle();

        $akunSiswa = User::where('tenant_id', $tenant->id)->where('nama_pengguna', 'siswa6001')->first();
        $akunOrtu = User::where('tenant_id', $tenant->id)->where('nama_pengguna', 'ortu6001')->first();

        $this->assertNotNull($akunSiswa);
        $this->assertNotNull($akunOrtu);
        $this->assertDatabaseHas('user_siswa', [
            'user_id' => $akunSiswa->id,
            'siswa_id' => $siswa->id,
            'peran_hubungan' => 'siswa',
        ]);
        $this->assertDatabaseHas('user_siswa', [
            'user_id' => $akunOrtu->id,
            'siswa_id' => $siswa->id,
            'peran_hubungan' => 'ortu',
        ]);
    }

    public function test_pivot_menolak_tautan_lintas_sekolah(): void
    {
        $sekolahA = $this->tenant('80100006', 'pivot-f');
        $sekolahB = $this->tenant('80100007', 'pivot-g');
        $guruB = User::factory()->guru()->create(['tenant_id' => $sekolahB->id]);
        $siswaB = $this->siswa($sekolahB, $guruB, '7001');
        $ortuA = User::factory()->ortu()->create(['tenant_id' => $sekolahA->id]);

        $this->expectException(InvalidArgumentException::class);

        app(UserSiswaLinkService::class)->attach($ortuA, $siswaB, 'ortu');
    }

    public function test_semua_peran_tetap_dapat_login_setelah_pivot_ditambahkan(): void
    {
        $peran = ['admin', 'guru', 'siswa', 'ortu', 'kepsek', 'pengawas', 'tendik'];

        foreach ($peran as $role) {
            $user = User::factory()->create([
                'peran' => $role,
                'nama_pengguna' => 'login-'.$role,
                'kata_sandi' => bcrypt('password'),
                'aktif' => true,
            ]);

            $this->post('/login', [
                'nama_pengguna' => $user->nama_pengguna,
                'kata_sandi' => 'password',
            ])->assertRedirect();

            $this->assertAuthenticatedAs($user);

            $this->post('/logout');
            $this->assertGuest();
        }
    }
}
