<?php

namespace Tests\Feature;

use App\Mail\SchoolRegistrationVerificationMail;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegisterSekolahTest extends TestCase
{
    use RefreshDatabase;

    public function test_pendaftaran_sekolah_aktif_secara_default_tanpa_registrasi_perorangan(): void
    {
        $this->assertTrue((bool) config('simantap.school_registration_enabled'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('sekolah.register'))
            ->assertSee('Akun Guru, Siswa, dan Orang Tua dibuat oleh Administrator Sekolah');

        $this->get(route('sekolah.register'))
            ->assertOk()
            ->assertSee('Pendaftaran Akun Sekolah Baru')
            ->assertSee('Pendaftaran mandiri untuk');
    }

    public function test_pendaftaran_sekolah_ditutup_dengan_404_saat_dinonaktifkan(): void
    {
        config(['simantap.school_registration_enabled' => false]);

        $this->get(route('sekolah.register'))->assertNotFound();

        $this->post(route('sekolah.register.store'), [
            'nama_sekolah' => 'Sekolah Iseng',
            'npsn' => '40318888',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepala Iseng',
            'subdomain' => 'sekolah-iseng',
            'nama_lengkap' => 'Operator Iseng',
            'nama_pengguna' => 'operator_iseng',
            'email' => 'iseng@example.test',
            'kata_sandi' => 'PasswordSuper123!',
            'kata_sandi_confirmation' => 'PasswordSuper123!',
            'setuju_syarat' => true,
        ])->assertNotFound();

        $this->assertSame(0, Tenant::query()->count());

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee(route('sekolah.register'));

        $this->get(route('landing'))
            ->assertOk()
            ->assertDontSee(route('sekolah.register'));
    }

    public function test_halaman_daftar_sekolah_dapat_dibuka_oleh_tamu(): void
    {
        $response = $this->get(route('sekolah.register'));
        $response->assertStatus(200);
        $response->assertSee('Pendaftaran Akun Sekolah Baru');
    }

    public function test_sekolah_dan_admin_baru_berhasil_didaftarkan(): void
    {
        Mail::fake();
        config(['simantap.school_registration_require_approval' => true]);

        $payload = [
            'nama_sekolah' => 'SMP Negeri 55 Makassar',
            'npsn' => '40319999',
            'jenjang' => 'SMP',
            'kepala_sekolah' => 'Dr. H. Muhammad Ilyas, M.Pd.',
            'subdomain' => 'smpn55mks',
            'kota' => 'Kota Makassar',
            'alamat' => 'Jl. Pendidikan No. 55',
            'nama_lengkap' => 'Muhammad Akbar (Operator Sekolah)',
            'nama_pengguna' => 'operator_smpn55',
            'email' => 'operator@smpn55.sch.id',
            'telepon' => '081234567890',
            'kata_sandi' => 'PasswordSuper123!',
            'kata_sandi_confirmation' => 'PasswordSuper123!',
            'setuju_syarat' => true,
        ];

        $response = $this->post(route('sekolah.register.store'), $payload);

        $tenant = Tenant::where('npsn', '40319999')->first();
        $this->assertNotNull($tenant);

        // Pendaftaran baru nonaktif & menunggu verifikasi email + persetujuan, tanpa auto-login
        $response->assertRedirect(route('sekolah.status', $tenant->uuid));
        $this->assertGuest();
        $this->assertNull(session('email_verification_url'));

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'npsn' => '40319999',
            'subdomain' => 'smpn55mks',
            'nama_sekolah' => 'SMP Negeri 55 Makassar',
            'aktif' => 0,
        ]);
        $this->assertTrue($tenant->isPendingApproval());
        $this->assertFalse($tenant->isEmailVerified());
        $this->assertFalse($tenant->isNpsnVerified());
        $this->assertTrue((bool) ($tenant->meta['npsn_format_valid'] ?? false));

        // Cek Admin User (Operator Sekolah) berhasil dibuat dan terikat ke tenant dalam keadaan nonaktif
        $admin = User::where('nama_pengguna', 'operator_smpn55')->first();
        $this->assertNotNull($admin);
        $this->assertDatabaseHas('users', [
            'nama_pengguna' => 'operator_smpn55',
            'email' => 'operator@smpn55.sch.id',
            'peran' => 'admin',
            'tenant_id' => $tenant->id,
            'aktif' => 0,
        ]);
        $this->assertNull($admin->email_verified_at);

        // Cek SekolahSettings terbuat dengan Kepala Sekolah
        $this->assertDatabaseHas('sekolah_settings', [
            'tenant_id' => $tenant->id,
            'npsn' => '40319999',
            'nama_sekolah' => 'SMP Negeri 55 Makassar',
            'kepala_sekolah' => 'Dr. H. Muhammad Ilyas, M.Pd.',
        ]);

        Mail::assertSent(SchoolRegistrationVerificationMail::class, function (SchoolRegistrationVerificationMail $mail): bool {
            return $mail->hasTo('operator@smpn55.sch.id') && $mail->requireApproval;
        });
    }

    public function test_verifikasi_email_tidak_mengaktifkan_sekolah_sebelum_persetujuan_superadmin(): void
    {
        Mail::fake();
        config(['simantap.school_registration_require_approval' => true]);

        $this->post(route('sekolah.register.store'), [
            'nama_sekolah' => 'SDN Verifikasi Email',
            'npsn' => '40318881',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepsek Verifikasi',
            'subdomain' => 'sdn-verifikasi',
            'nama_lengkap' => 'Operator Verifikasi',
            'nama_pengguna' => 'operator_verifikasi',
            'email' => 'operator@verifikasi.sch.id',
            'kata_sandi' => 'PasswordSuper123!',
            'kata_sandi_confirmation' => 'PasswordSuper123!',
            'setuju_syarat' => true,
        ]);

        $tenant = Tenant::where('npsn', '40318881')->firstOrFail();
        $admin = User::where('nama_pengguna', 'operator_verifikasi')->firstOrFail();

        $verifyUrl = null;
        Mail::assertSent(SchoolRegistrationVerificationMail::class, function (SchoolRegistrationVerificationMail $mail) use (&$verifyUrl): bool {
            $verifyUrl = $mail->verifyUrl;

            return $mail->hasTo('operator@verifikasi.sch.id');
        });
        $this->assertNotEmpty($verifyUrl);

        $this->get($verifyUrl)->assertRedirect(route('sekolah.status', $tenant->uuid));

        $tenant->refresh();
        $this->assertTrue($tenant->isEmailVerified());
        $this->assertTrue($tenant->isPendingApproval());
        $this->assertFalse($tenant->aktif);
        $this->assertFalse((bool) $admin->fresh()->aktif);
        $this->assertNotNull($admin->fresh()->email_verified_at);
        $this->assertGuest();
    }

    public function test_tanpa_wajib_persetujuan_akun_baru_tetap_nonaktif_sampai_email_terverifikasi(): void
    {
        Mail::fake();
        config(['simantap.school_registration_require_approval' => false]);

        $this->post(route('sekolah.register.store'), [
            'nama_sekolah' => 'SDN Verifikasi Otomatis',
            'npsn' => '40318882',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepsek Otomatis',
            'subdomain' => 'sdn-verifikasi-otomatis',
            'nama_lengkap' => 'Operator Otomatis',
            'nama_pengguna' => 'operator_otomatis',
            'email' => 'operator@otomatis.sch.id',
            'kata_sandi' => 'PasswordSuper123!',
            'kata_sandi_confirmation' => 'PasswordSuper123!',
            'setuju_syarat' => true,
        ]);

        $tenant = Tenant::where('npsn', '40318882')->firstOrFail();
        $admin = User::where('nama_pengguna', 'operator_otomatis')->firstOrFail();
        $this->assertFalse($tenant->aktif);
        $this->assertTrue($tenant->isPendingApproval());
        $this->assertFalse((bool) $admin->aktif);
        $this->assertGuest();

        $verifyUrl = null;
        Mail::assertSent(SchoolRegistrationVerificationMail::class, function (SchoolRegistrationVerificationMail $mail) use (&$verifyUrl): bool {
            $verifyUrl = $mail->verifyUrl;

            return $mail->hasTo('operator@otomatis.sch.id');
        });
        $this->assertNotEmpty($verifyUrl);

        $this->get($verifyUrl)->assertRedirect(route('login'));

        $tenant->refresh();
        $this->assertTrue($tenant->aktif);
        $this->assertSame('approved', $tenant->approvalStatus());
        $this->assertTrue((bool) $admin->fresh()->aktif);
        $this->assertGuest();
    }

    public function test_is_npsn_verified_hanya_percaya_flag_meta_bukan_format(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40318883',
            'nama_sekolah' => 'SDN Cek NPSN',
            'subdomain' => 'sdn-cek-npsn',
            'aktif' => false,
            'meta' => [
                'npsn_format_valid' => true,
                'npsn_verified' => false,
            ],
        ]);

        $this->assertFalse($tenant->isNpsnVerified());

        $tenant->update(['meta' => array_merge($tenant->meta, ['npsn_verified' => true])]);

        $this->assertTrue($tenant->fresh()->isNpsnVerified());
    }

    public function test_status_pendaftaran_dibatasi_throttle(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40318884',
            'nama_sekolah' => 'SDN Status Throttle',
            'subdomain' => 'sdn-status-throttle',
            'aktif' => false,
            'meta' => ['approval_status' => 'pending'],
        ]);

        for ($i = 0; $i < 30; $i++) {
            $this->get(route('sekolah.status', $tenant->uuid))->assertOk();
        }

        $this->get(route('sekolah.status', $tenant->uuid))->assertStatus(429);
    }

    public function test_validasi_npsn_duplikat_ditolak(): void
    {
        Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40319999',
            'nama_sekolah' => 'Sekolah Sudah Ada',
            'subdomain' => 'sekolah-lama',
            'aktif' => true,
        ]);

        $payload = [
            'nama_sekolah' => 'Sekolah Mencoba Duplikat',
            'npsn' => '40319999',
            'jenjang' => 'SD',
            'kepala_sekolah' => 'Kepsek Uji Coba',
            'subdomain' => 'sekolah-baru',
            'nama_lengkap' => 'Admin Baru',
            'nama_pengguna' => 'admin_baru',
            'email' => 'adminbaru@sekolah.sch.id',
            'kata_sandi' => 'Password123!',
            'kata_sandi_confirmation' => 'Password123!',
            'setuju_syarat' => true,
        ];

        $response = $this->post(route('sekolah.register.store'), $payload);
        $response->assertSessionHasErrors(['npsn']);
    }

    public function test_validasi_nama_kepala_sekolah_wajib_diisi(): void
    {
        $payload = [
            'nama_sekolah' => 'SD Negeri Contoh',
            'npsn' => '40318888',
            'jenjang' => 'SD',
            'kepala_sekolah' => '', // kosong
            'subdomain' => 'sdncontoh',
            'nama_lengkap' => 'Operator Sekolah',
            'nama_pengguna' => 'operator_contoh',
            'email' => 'operator@sdcontoh.sch.id',
            'kata_sandi' => 'Password123!',
            'kata_sandi_confirmation' => 'Password123!',
            'setuju_syarat' => true,
        ];

        $response = $this->post(route('sekolah.register.store'), $payload);
        $response->assertSessionHasErrors(['kepala_sekolah']);
    }

    public function test_toggle_aktif_menolak_sekolah_pending_maupun_rejected_tanpa_verifikasi_npsn(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        foreach (['pending', 'rejected'] as $idx => $status) {
            $tenant = Tenant::create([
                'uuid' => (string) Str::uuid(),
                'npsn' => '4039990'.$idx,
                'nama_sekolah' => 'Sekolah '.ucfirst($status),
                'subdomain' => 'sekolah-'.$status.'-'.$idx,
                'aktif' => false,
                'meta' => [
                    'approval_status' => $status,
                    'npsn_verified' => false,
                ],
            ]);

            $this->actingAs($superAdmin)
                ->post(route('superadmin.tenants.toggle', $tenant->uuid))
                ->assertRedirect()
                ->assertSessionHas('error');

            $this->assertFalse($tenant->fresh()->aktif, "Status {$status} tanpa verifikasi NPSN tidak boleh bisa diaktifkan lewat toggle.");
        }
    }
}
