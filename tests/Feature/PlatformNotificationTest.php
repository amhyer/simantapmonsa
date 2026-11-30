<?php

namespace Tests\Feature;

use App\Models\PlatformNotification;
use App\Models\SchoolSupportTicket;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Navigation\RoleTaskSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $nama, string $npsn): Tenant
    {
        return Tenant::create([
            'nama_sekolah' => $nama,
            'npsn' => $npsn,
            'subdomain' => 'sd-'.$npsn,
            'paket' => 'standar',
            'aktif' => true,
            'status_pendaftaran' => 'disetujui',
            'email_verified_at' => now(),
        ]);
    }

    public function test_superadmin_kirim_siaran_dan_isolasi_antar_sekolah(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolahA = $this->buatTenant('UPT SPF SDN A Makassar', '40310001');
        $sekolahB = $this->buatTenant('UPT SPF SDN B Makassar', '40310002');

        $adminA = User::factory()->admin()->create(['tenant_id' => $sekolahA->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $sekolahB->id]);
        $siswaA = User::factory()->siswa()->create(['tenant_id' => $sekolahA->id]);

        // 1. Kirim siaran (broadcast) ke semua sekolah
        $this->actingAs($superAdmin)
            ->post(route('superadmin.notifications.store'), [
                'target_mode' => 'broadcast',
                'judul' => 'Pemeliharaan Terjadwal Akhir Pekan',
                'pesan' => 'Server akan diperbarui Sabtu pukul 22.00 WITA.',
                'tingkat' => 'info',
            ])
            ->assertRedirect();

        // 2. Kirim pesan khusus hanya ke Sekolah A (Mendesak / Wajib Tindak Lanjut)
        $this->actingAs($superAdmin)
            ->post(route('superadmin.notifications.store'), [
                'target_mode' => 'single',
                'tenant_id' => $sekolahA->id,
                'judul' => 'Segera Aktifkan MFA Akun Operator',
                'pesan' => 'Demi keamanan data rapor, harap aktifkan MFA hari ini.',
                'tingkat' => 'critical',
                'tautan_aksi' => '/akun/keamanan/mfa',
                'label_aksi' => 'Aktifkan MFA',
                'batas_waktu' => now()->addDays(3)->toDateString(),
            ])
            ->assertRedirect();

        $khususA = PlatformNotification::query()->where('tenant_id', $sekolahA->id)->firstOrFail();

        // Admin A melihat keduanya di halaman pemberitahuan & lonceng
        $this->actingAs($adminA)
            ->get(route('admin.pemberitahuan.index'))
            ->assertOk()
            ->assertSee('Pemeliharaan Terjadwal Akhir Pekan')
            ->assertSee('Segera Aktifkan MFA Akun Operator');

        $bellService = app(RoleTaskSummaryService::class);
        $bellAdminA = collect($bellService->notificationsFor($adminA))->pluck('teks')->implode(' | ');
        $this->assertStringContainsString('Pemeliharaan Terjadwal Akhir Pekan', $bellAdminA);
        $this->assertStringContainsString('[WAJIB TINDAK LANJUT] Segera Aktifkan MFA Akun Operator', $bellAdminA);

        // Admin B HANYA melihat siaran umum, TIDAK boleh melihat pesan khusus Sekolah A
        $this->actingAs($adminB)
            ->get(route('admin.pemberitahuan.index'))
            ->assertOk()
            ->assertSee('Pemeliharaan Terjadwal Akhir Pekan')
            ->assertDontSee('Segera Aktifkan MFA Akun Operator');

        // Admin B ditolak (403) bila mencoba mengonfirmasi pesan khusus Sekolah A
        $this->actingAs($adminB)
            ->post(route('admin.pemberitahuan.acknowledge', $khususA->uuid), [
                'tanggapan_sekolah' => 'Coba lintas tenant',
            ])
            ->assertForbidden();

        // Siswa A tidak pernah menerima pemberitahuan tata kelola platform di lonceng maupun rute admin
        $bellSiswaA = collect($bellService->notificationsFor($siswaA))->pluck('teks')->implode(' | ');
        $this->assertStringNotContainsString('Pemeliharaan Terjadwal', $bellSiswaA);
        $this->assertStringNotContainsString('MFA', $bellSiswaA);
    }

    public function test_aturan_perlakuan_info_vs_wajib_tindak_lanjut_dan_balasan_ke_superadmin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolah = $this->buatTenant('UPT SPF SDN Percontohan', '40310099');
        $adminSekolah = User::factory()->admin()->create([
            'tenant_id' => $sekolah->id,
            'nama_lengkap' => 'Operator SDN Percontohan',
        ]);

        // Validasi anti open-redirect pada tautan_aksi
        $this->actingAs($superAdmin)
            ->post(route('superadmin.notifications.store'), [
                'target_mode' => 'single',
                'tenant_id' => $sekolah->id,
                'judul' => 'Uji Tautan Eksternal',
                'pesan' => 'Tidak boleh lolos',
                'tingkat' => 'info',
                'tautan_aksi' => 'https://evil.example.com',
            ])
            ->assertSessionHasErrors('tautan_aksi');

        $notifInfo = PlatformNotification::create([
            'tenant_id' => $sekolah->id,
            'sender_id' => $superAdmin->id,
            'judul' => 'Info Pembaruan Fitur Rapor',
            'pesan' => 'Fitur cetak rapor sudah diperbarui.',
            'tingkat' => 'info',
            'wajib_tindak_lanjut' => false,
            'aktif' => true,
        ]);

        $notifWajib = PlatformNotification::create([
            'tenant_id' => $sekolah->id,
            'sender_id' => $superAdmin->id,
            'judul' => 'Verifikasi Data Kepala Sekolah',
            'pesan' => 'Mohon periksa NIP Kepala Sekolah sebelum cetak rapor.',
            'tingkat' => 'critical',
            'tautan_aksi' => '/admin/sekolah',
            'label_aksi' => 'Cek Profil Sekolah',
            'wajib_tindak_lanjut' => true,
            'aktif' => true,
        ]);

        // Keduanya tampil di banner Dasbor Admin Sekolah sebelum dikonfirmasi
        $this->actingAs($adminSekolah)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Info Pembaruan Fitur Rapor')
            ->assertSee('Verifikasi Data Kepala Sekolah');

        // 1. Tingkat Info: cukup klik "Saya Mengerti" tanpa wajib isi tanggapan
        $this->actingAs($adminSekolah)
            ->post(route('admin.pemberitahuan.acknowledge', $notifInfo->uuid))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Info hilang dari banner dasbor, sedangkan yang Wajib Tindak Lanjut masih menempel
        $this->actingAs($adminSekolah)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Info Pembaruan Fitur Rapor')
            ->assertSee('Verifikasi Data Kepala Sekolah');

        // 2. Tingkat Critical / Wajib Tindak Lanjut: ditolak jika tanggapan kosong
        $this->actingAs($adminSekolah)
            ->post(route('admin.pemberitahuan.acknowledge', $notifWajib->uuid), [
                'tanggapan_sekolah' => '   ',
            ])
            ->assertSessionHasErrors('tanggapan_sekolah');

        // Berhasil setelah Admin Sekolah mengisi laporan tindak lanjut tertulis
        $this->actingAs($adminSekolah)
            ->post(route('admin.pemberitahuan.acknowledge', $notifWajib->uuid), [
                'tanggapan_sekolah' => 'NIP dan gelar Kepala Sekolah sudah kami perbarui sesuai SK terbaru.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Kini banner wajib tindak lanjut sudah bersih dari Dasbor Admin Sekolah
        $this->actingAs($adminSekolah)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Verifikasi Data Kepala Sekolah');

        // 3. Super Admin dapat melihat tanda baca & isi laporan tindak lanjut sekolah
        $this->actingAs($superAdmin)
            ->get(route('superadmin.notifications.index'))
            ->assertOk()
            ->assertSee('UPT SPF SDN Percontohan')
            ->assertSee('Operator SDN Percontohan')
            ->assertSee('NIP dan gelar Kepala Sekolah sudah kami perbarui sesuai SK terbaru.');

        $bellSuperAdmin = collect(app(RoleTaskSummaryService::class)->notificationsFor($superAdmin))
            ->pluck('teks')
            ->implode(' | ');
        $this->assertStringContainsString('Tindak lanjut UPT SPF SDN Percontohan: Verifikasi Data Kepala Sekolah', $bellSuperAdmin);
    }

    public function test_tiket_bantuan_dua_arah_dan_command_center_dasbor_admin_tenant(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolahA = $this->buatTenant('UPT SPF SDN Mongisidi Uji', '40313912');
        $sekolahB = $this->buatTenant('UPT SPF SDN Lainnya', '40313999');

        $adminA = User::factory()->admin()->create(['tenant_id' => $sekolahA->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $sekolahB->id]);

        // 1. Dasbor Admin Multi-Tenant menampilkan Command Center Emerald, Aksi Cepat, Wizard 5 Langkah, & Kesehatan Kuota
        $this->actingAs($adminA)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Aksi Cepat')
            ->assertSee('Alur Persiapan & Kesiapan Sekolah')
            ->assertSee('Kesehatan Kuota & Layanan Sekolah');

        // 2. Admin A mengajukan tiket bantuan kuota ke Super Admin
        $this->actingAs($adminA)
            ->post(route('admin.pemberitahuan.ticket.store'), [
                'kategori' => 'kuota',
                'subjek' => 'Mohon tambah kuota siswa kelas 1 baru',
                'pesan' => 'Jumlah siswa PPDB tahun ini naik menjadi 560 siswa.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Admin B tidak melihat tiket milik Sekolah A
        $this->actingAs($adminB)
            ->get(route('admin.pemberitahuan.index'))
            ->assertOk()
            ->assertDontSee('Mohon tambah kuota siswa kelas 1 baru');

        // Super Admin melihat tiket di lonceng & halaman pemberitahuan, lalu membalasnya
        $bellSuper = collect(app(RoleTaskSummaryService::class)->notificationsFor($superAdmin))->pluck('teks')->implode(' | ');
        $this->assertStringContainsString('[TIKET] UPT SPF SDN Mongisidi Uji: Mohon tambah kuota siswa kelas 1 baru', $bellSuper);

        $ticket = SchoolSupportTicket::query()->where('tenant_id', $sekolahA->id)->firstOrFail();

        $this->actingAs($superAdmin)
            ->post(route('superadmin.notifications.reply-ticket', $ticket->uuid), [
                'status' => 'selesai',
                'balasan_pusat' => 'Kuota siswa sekolah Anda telah kami naikkan menjadi 600 siswa.',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Admin A melihat jawaban resmi Super Admin beserta status Selesai
        $this->actingAs($adminA)
            ->get(route('admin.pemberitahuan.index'))
            ->assertOk()
            ->assertSee('Kuota siswa sekolah Anda telah kami naikkan menjadi 600 siswa.')
            ->assertSee('Selesai');
    }
}
