<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\BackupDirectory;
use App\Services\Navigation\CommandPaletteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminOpsEnhancementTest extends TestCase
{
    use RefreshDatabase;

    private function buatSekolah(string $nama, string $npsn): Tenant
    {
        return Tenant::create([
            'nama_sekolah' => $nama,
            'npsn' => $npsn,
            'subdomain' => 'sd-'.$npsn,
            'paket' => 'enterprise',
            'aktif' => true,
            'status_pendaftaran' => 'disetujui',
            'email_verified_at' => now(),
        ]);
    }

    public function test_pencarian_case_insensitive_dan_command_palette_superadmin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolah = $this->buatSekolah('UPT SPF SD NEGERI UNGGULAN MONGISIDI 1', '40313912');
        $adminSekolah = User::factory()->admin()->create([
            'tenant_id' => $sekolah->id,
            'nama_lengkap' => 'Amir Operator',
            'nama_pengguna' => 'admin_mongisidi',
        ]);

        // Pencarian huruf kecil 'mongisidi' wajib menemukan 'MONGISIDI'
        $this->actingAs($superAdmin)
            ->get(route('superadmin.tenants.index', ['q' => 'mongisidi']))
            ->assertOk()
            ->assertSee('UPT SPF SD NEGERI UNGGULAN MONGISIDI 1');

        // Pencarian huruf kecil 'amir' dan huruf besar 'AMIR' wajib menemukan 'Amir Operator'
        $this->actingAs($superAdmin)
            ->get(route('superadmin.users.index', ['q' => 'amir']))
            ->assertOk()
            ->assertSee('Amir Operator');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.users.index', ['q' => 'AMIR']))
            ->assertOk()
            ->assertSee('Amir Operator');

        // Command Palette mengindeks menu baru & sekolah terdaftar
        $palette = app(CommandPaletteService::class);
        $items = collect($palette->itemsFor($superAdmin));
        $titles = $items->pluck('title')->implode(' | ');
        $this->assertStringContainsString('Monitoring Kesiapan & Backup Lintas Sekolah', $titles);
        $this->assertStringContainsString('Audit Log & Kesehatan Sistem', $titles);
        $this->assertStringContainsString('UPT SPF SD NEGERI UNGGULAN MONGISIDI 1', $titles);
        $this->assertStringNotContainsString('CP/TP/ATP', $palette->placeholderFor($superAdmin));
    }

    public function test_monitoring_backup_terpusat_feature_flags_dan_pemulihan_akses(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $sekolah = $this->buatSekolah('SDN Percontohan Backup', '40319988');
        $guru = User::factory()->guru()->create([
            'tenant_id' => $sekolah->id,
            'nama_lengkap' => 'Guru Kehilangan HP',
            'aktif' => true,
        ]);
        $guru->forceFill([
            'mfa_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
            'mfa_confirmed_at' => now(),
        ])->save();

        // 1. Halaman Monitoring tampil & Trigger Backup Terpusat membuat file di folder isolasi tenant
        $this->actingAs($superAdmin)
            ->get(route('superadmin.monitoring.index'))
            ->assertOk()
            ->assertSee('SDN Percontohan Backup');

        config(['backup.signing_key' => 'simantap-test-backup-signing-key-32bytes']);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.monitoring.backup', $sekolah->uuid))
            ->assertRedirect();

        $files = BackupDirectory::disk()->files(BackupDirectory::forTenant($sekolah->id));
        $this->assertNotEmpty($files, 'Backup terpusat harus menyimpan file JSON di folder tenant.');

        // 2. Feature Flags per sekolah tersimpan di meta->features
        $this->actingAs($superAdmin)
            ->put(route('superadmin.tenants.features.update', $sekolah->uuid), [
                'feat_erapor' => '1',
                'feat_ai' => '1',
                // feat_cbt & feat_presensi tidak dicentang -> false
            ])
            ->assertRedirect();

        $sekolah->refresh();
        $this->assertTrue($sekolah->meta['features']['erapor']);
        $this->assertFalse($sekolah->meta['features']['cbt']);

        // 3. Pemulihan Akses Pengguna: Reset Sandi JSON, Reset MFA Darurat, Toggle Aktif, & Halaman Sistem
        $resPass = $this->actingAs($superAdmin)
            ->postJson(route('superadmin.users.reset-password', $guru->id))
            ->assertOk()
            ->assertJson(['success' => true]);
        $this->assertNotEmpty($resPass->json('password_baru'));

        $this->actingAs($superAdmin)
            ->post(route('superadmin.users.reset-mfa', $guru->id))
            ->assertRedirect();
        $this->assertNull($guru->fresh()->mfa_secret);

        $this->actingAs($superAdmin)
            ->post(route('superadmin.users.toggle-active', $guru->id))
            ->assertRedirect();
        $this->assertFalse((bool) $guru->fresh()->aktif);

        $this->actingAs($superAdmin)
            ->get(route('superadmin.tenants.show', $sekolah->uuid))
            ->assertOk()
            ->assertSee('Kontrol Modul Layanan Sekolah')
            ->assertSee('Buat Backup Sekolah');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.notifications.index'))
            ->assertOk()
            ->assertSee('pakaiTemplateSiaran');

        $this->actingAs($superAdmin)
            ->get(route('superadmin.system.index'))
            ->assertOk()
            ->assertSee('Kesehatan Infrastruktur & Layanan Server')
            ->assertSee('Reset MFA Darurat oleh Super Admin');
    }
}
