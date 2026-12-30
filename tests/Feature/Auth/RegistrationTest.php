<?php

namespace Tests\Feature\Auth;

use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_pendaftaran_umum_diarahkan_ke_pendaftaran_akun_sekolah(): void
    {
        $this->get('/register')
            ->assertRedirect(route('sekolah.register'));

        config(['simantap.school_registration_enabled' => false]);

        $this->get('/register')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');
    }

    public function test_pendaftaran_publik_ditolak_untuk_guru_siswa_dan_orang_tua(): void
    {
        foreach (['guru', 'siswa', 'ortu'] as $peran) {
            $namaPengguna = 'calon_'.$peran.'_'.rand(1000, 9999);

            $this->post('/register', [
                'nama_lengkap' => 'Calon '.ucfirst($peran),
                'nama_pengguna' => $namaPengguna,
                'peran' => $peran,
                'kata_sandi' => 'Password123!',
                'kata_sandi_confirmation' => 'Password123!',
            ])->assertStatus(405);

            $this->assertDatabaseMissing('users', ['nama_pengguna' => $namaPengguna]);
        }
    }

    public function test_pendaftaran_sekolah_mengabaikan_injeksi_peran_guru_siswa_atau_ortu(): void
    {
        foreach (['guru' => '40310001', 'siswa' => '40310002', 'ortu' => '40310003'] as $peran => $npsn) {
            if (auth()->check()) {
                $this->post('/logout');
            }

            $response = $this->post(route('sekolah.register.store'), [
                'nama_sekolah' => 'SD Negeri Uji '.$peran,
                'npsn' => $npsn,
                'jenjang' => 'SD',
                'kepala_sekolah' => 'Kepala Uji',
                'subdomain' => 'sdnuji-'.$peran,
                'nama_lengkap' => 'Operator '.$peran,
                'nama_pengguna' => 'op_sekolah_'.$peran,
                'email' => "op.{$peran}@sekolah.sch.id",
                'peran' => $peran,
                'kata_sandi' => 'PasswordSuper123!',
                'kata_sandi_confirmation' => 'PasswordSuper123!',
            ]);

            $tenant = Tenant::where('npsn', $npsn)->firstOrFail();
            $response->assertRedirect(route('sekolah.status', $tenant->uuid));
            $this->assertGuest();
            $this->assertFalse($tenant->aktif);
            $this->assertTrue($tenant->isPendingApproval());

            $this->assertDatabaseMissing('users', [
                'nama_pengguna' => 'op_sekolah_'.$peran,
                'peran' => $peran,
            ]);
            $this->assertDatabaseHas('users', [
                'nama_pengguna' => 'op_sekolah_'.$peran,
                'peran' => 'admin',
                'aktif' => 0,
            ]);
        }
    }

    public function test_login_page_hides_demo_credentials_outside_local(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        if (! app()->environment('local')) {
            $response->assertDontSee('admin / admin123');
        } else {
            $this->assertTrue(true);
        }
    }
}
