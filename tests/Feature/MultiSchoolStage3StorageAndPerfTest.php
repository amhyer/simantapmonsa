<?php

namespace Tests\Feature;

use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\BackupDirectory;
use App\Services\SuperAdmin\TenantDataDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiSchoolStage3StorageAndPerfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        Cache::flush();
        parent::tearDown();
    }

    private function createTenant(string $npsn, string $name, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => $name,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    public function test_unggah_logo_dan_ttd_disimpan_di_subdirektori_per_tenant(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['simantap.multi_tenant_enabled' => true]);

        $tenant = $this->createTenant('72000001', 'SDN Storage A', 'sdn-storage-a');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        SekolahSettings::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $admin->id,
            'nama_sekolah' => 'SDN Storage A',
            'npsn' => '72000001',
            'pengaturan' => [],
        ]);

        $response = $this->actingAs($admin)->post(route('admin.referensi.logo-ttd.store'), [
            'logo_sekolah' => UploadedFile::fake()->image('logo.png', 100, 100),
            'ttd_kepsek' => UploadedFile::fake()->image('ttd.png', 100, 100),
        ]);

        $response->assertRedirect(route('admin.referensi.logo-ttd'));

        $settings = SekolahSettings::withoutGlobalScopes()->where('tenant_id', $tenant->id)->first();
        $pengaturan = $settings?->pengaturan ?? [];

        $this->assertStringStartsWith("identitas/tenant-{$tenant->id}/", (string) ($pengaturan['logo_sekolah'] ?? ''));
        $this->assertStringStartsWith("private/identitas/tenant-{$tenant->id}/", (string) ($pengaturan['ttd_kepsek'] ?? ''));
        Storage::disk('public')->assertExists($pengaturan['logo_sekolah']);
        Storage::disk('local')->assertExists($pengaturan['ttd_kepsek']);
    }

    public function test_hapus_tenant_membersihkan_berkas_dan_direktori_penyimpanan_tenant(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config([
            'simantap.multi_tenant_enabled' => true,
            'backup.disk' => 'local',
            'backup.direktori' => 'backups',
        ]);

        $tenantA = $this->createTenant('72000002', 'SDN Hapus A', 'sdn-hapus-a');
        $tenantB = $this->createTenant('72000003', 'SDN Aman B', 'sdn-aman-b');

        $adminA = User::factory()->admin()->create(['tenant_id' => $tenantA->id]);
        TenantContext::run($tenantA->id, fn () => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nis' => 'S-DEL-1',
            'nama_peserta_didik' => 'Siswa Dihapus',
            'kelas' => '4A',
            'jenis_kelamin' => 'L',
            'foto' => 'foto-siswa/siswa-a-del.jpg',
        ]));
        SekolahSettings::create([
            'tenant_id' => $tenantA->id,
            'guru_id' => $adminA->id,
            'nama_sekolah' => 'SDN Hapus A',
            'pengaturan' => [
                'logo_sekolah' => "identitas/tenant-{$tenantA->id}/logo.png",
                'ttd_kepsek' => "private/identitas/tenant-{$tenantA->id}/ttd.png",
            ],
        ]);

        // Berkas milik Tenant A (harus hilang)
        Storage::disk('local')->put('foto-siswa/siswa-a-del.jpg', 'img-a');
        Storage::disk('local')->put("elearning/tenant-{$tenantA->id}/materi.pdf", 'pdf-a');
        Storage::disk('local')->put("private/identitas/tenant-{$tenantA->id}/ttd.png", 'ttd-a');
        Storage::disk('public')->put("identitas/tenant-{$tenantA->id}/logo.png", 'logo-a');
        Storage::disk('local')->put(BackupDirectory::forTenant($tenantA->id).'/backup-simantap-sekolah-a.json', '{}');

        // Berkas milik Tenant B (harus tetap utuh)
        Storage::disk('local')->put("elearning/tenant-{$tenantB->id}/materi.pdf", 'pdf-b');
        Storage::disk('public')->put("identitas/tenant-{$tenantB->id}/logo.png", 'logo-b');

        app(TenantDataDeletionService::class)->deleteTenantData($tenantA);

        Storage::disk('local')->assertMissing('foto-siswa/siswa-a-del.jpg');
        Storage::disk('local')->assertMissing("elearning/tenant-{$tenantA->id}/materi.pdf");
        Storage::disk('local')->assertMissing("private/identitas/tenant-{$tenantA->id}/ttd.png");
        Storage::disk('public')->assertMissing("identitas/tenant-{$tenantA->id}/logo.png");
        Storage::disk('local')->assertMissing(BackupDirectory::forTenant($tenantA->id).'/backup-simantap-sekolah-a.json');

        Storage::disk('local')->assertExists("elearning/tenant-{$tenantB->id}/materi.pdf");
        Storage::disk('public')->assertExists("identitas/tenant-{$tenantB->id}/logo.png");
    }

    public function test_identify_tenant_cache_resolve_by_id_dan_langsung_invalidasi_saat_dinonaktifkan(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenant = $this->createTenant('72000004', 'SDN Cache ID', 'sdn-cache-id');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertNotNull(Cache::get("tenant:id:{$tenant->id}"));
        $this->assertTrue((bool) Cache::get("tenant:id:{$tenant->id}")['aktif']);

        // Menonaktifkan tenant harus segera mengosongkan cache dan menolak request berikutnya
        $tenant->update(['aktif' => false]);
        $this->assertNull(Cache::get("tenant:id:{$tenant->id}"));

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_command_simantap_backup_per_tenant_membuat_arsip_terpisah_tiap_sekolah_aktif(): void
    {
        Storage::fake('local');
        config([
            'simantap.multi_tenant_enabled' => true,
            'backup.disk' => 'local',
            'backup.direktori' => 'backups',
            'backup.salinan_disk' => '',
        ]);

        $tenantA = $this->createTenant('72000005', 'SDN Backup A', 'sdn-backup-a');
        $tenantB = $this->createTenant('72000006', 'SDN Backup B', 'sdn-backup-b');
        $tenantNonaktif = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '72000007',
            'nama_sekolah' => 'SDN Nonaktif',
            'subdomain' => 'sdn-nonaktif',
            'aktif' => false,
        ]);

        TenantContext::run($tenantA->id, fn () => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantA->id,
            'nis' => 'BA-01',
            'nama_peserta_didik' => 'Murid Backup A',
            'kelas' => '4A',
            'jenis_kelamin' => 'L',
        ]));
        TenantContext::run($tenantB->id, fn () => Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenantB->id,
            'nis' => 'BB-01',
            'nama_peserta_didik' => 'Murid Backup B',
            'kelas' => '5A',
            'jenis_kelamin' => 'P',
        ]));

        $exitCode = Artisan::call('simantap:backup', ['--per-tenant' => true]);
        $this->assertSame(0, $exitCode);

        $filesA = collect(Storage::disk('local')->files(BackupDirectory::forTenant($tenantA->id)))
            ->filter(fn (string $f) => str_ends_with($f, '.json'))
            ->values();
        $filesB = collect(Storage::disk('local')->files(BackupDirectory::forTenant($tenantB->id)))
            ->filter(fn (string $f) => str_ends_with($f, '.json'))
            ->values();
        $filesOff = Storage::disk('local')->files(BackupDirectory::forTenant($tenantNonaktif->id));

        $this->assertCount(1, $filesA);
        $this->assertCount(1, $filesB);
        $this->assertSame([], $filesOff);

        $contentA = (string) Storage::disk('local')->get($filesA->first());
        $this->assertStringContainsString('Murid Backup A', $contentA);
        $this->assertStringNotContainsString('Murid Backup B', $contentA);
    }
}
