<?php

namespace Tests\Feature;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Backup\BackupDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\Concerns\SignsBackupPayloads;
use Tests\TestCase;

class BackupTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;
    use SignsBackupPayloads;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['backup.disk' => 'local', 'backup.direktori' => 'backups']);
        $this->enableBackupSigningKey();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_admin_tenant_a_export_hanya_berisi_data_tenant_a_dan_tidak_melihat_atau_mengunduh_backup_tenant_b_atau_global(): void
    {
        $adminA = $this->tenantA['admin'];
        $adminB = $this->tenantB['admin'];

        // 1. Jalankan backup global via CLI (simantap:backup)
        $exit = Artisan::call('simantap:backup', ['--tanpa-rotasi' => true]);
        $this->assertSame(0, $exit);

        $disk = BackupDirectory::disk();
        $globalFiles = $disk->files(BackupDirectory::base());
        $this->assertNotEmpty($globalFiles, 'Backup global simantap:backup seharusnya tersimpan.');
        $globalFileName = basename($globalFiles[0]);

        // 2. Admin Tenant B membuat backup miliknya
        $this->actingAs($adminB)
            ->post(route('admin.backup.export'))
            ->assertRedirect(route('admin.backup.index'));

        $tenantBDir = BackupDirectory::forTenant($this->tenantB['tenant']->id);
        $tenantBFiles = $disk->files($tenantBDir);
        $this->assertNotEmpty($tenantBFiles);
        $tenantBFileName = basename($tenantBFiles[0]);

        // 3. Admin Tenant A membuat backup miliknya
        $this->actingAs($adminA)
            ->post(route('admin.backup.export'))
            ->assertRedirect(route('admin.backup.index'));

        $tenantADir = BackupDirectory::forTenant($this->tenantA['tenant']->id);
        $tenantAFiles = $disk->files($tenantADir);
        $this->assertNotEmpty($tenantAFiles);

        // Isi backup Tenant A TIDAK boleh mengandung data Tenant B
        $contentA = (string) $disk->get($tenantAFiles[0]);
        $this->assertStringContainsString($this->tenantA['siswa']->nama_peserta_didik, $contentA);
        $this->assertStringNotContainsString($this->tenantB['siswa']->nama_peserta_didik, $contentA);

        // 4. Halaman index Admin Tenant A tidak menampilkan nama file backup global maupun Tenant B
        $this->actingAs($adminA)
            ->get(route('admin.backup.index'))
            ->assertOk()
            ->assertDontSee($tenantBFileName)
            ->assertDontSee($globalFileName);

        // 5. Admin Tenant A tidak bisa mengunduh file Tenant B, file global, maupun path traversal
        $this->actingAs($adminA)
            ->get(route('admin.backup.download', ['filename' => $tenantBFileName]))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->get(route('admin.backup.download', ['filename' => $globalFileName]))
            ->assertNotFound();

        $this->actingAs($adminA)
            ->get('/admin/backup/download/..%2F'.$globalFileName)
            ->assertNotFound();

        $this->actingAs($adminA)
            ->get('/admin/backup/download/..%2Ftenant-'.$this->tenantB['tenant']->id.'%2F'.$tenantBFileName)
            ->assertNotFound();
    }

    public function test_admin_tenant_a_tidak_bisa_merestore_backup_berisi_data_tenant_b(): void
    {
        $adminA = $this->tenantA['admin'];
        $siswaB = $this->tenantB['siswa'];
        $originalNameB = $siswaB->nama_peserta_didik;

        $maliciousBackup = json_encode([
            'meta' => ['version' => '1.0', 'tenant_id' => $this->tenantB['tenant']->id],
            'data' => [
                'siswa' => [
                    [
                        'id' => $siswaB->id,
                        'tenant_id' => $this->tenantB['tenant']->id,
                        'nis' => $siswaB->nis,
                        'nama_peserta_didik' => 'Siswa B Dibajak Restore A',
                        'kelas' => '6A',
                        'jenis_kelamin' => 'L',
                        'aktif' => true,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $file = UploadedFile::fake()->createWithContent('backup-tenant-b.json', $maliciousBackup);

        $response = $this->actingAs($adminA)
            ->post(route('admin.backup.import'), [
                'backup_file' => $file,
            ]);

        // (a) Status/flash error menolak restore lintas tenant
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('error');

        // (b) Data Tenant B di DB tetap utuh (tidak berubah)
        $siswaBFresh = Siswa::withoutGlobalScopes()->find($siswaB->id);
        $this->assertSame($originalNameB, $siswaBFresh->nama_peserta_didik);
    }

    public function test_superadmin_tidak_terblokir_di_route_superadmin_sementara_admin_sekolah_ditolak(): void
    {
        $adminA = $this->tenantA['admin'];
        $superAdmin = User::factory()->superAdmin()->create([
            'tenant_id' => null,
            'nama_pengguna' => 'sa_backup_iso',
            'email' => 'sa.backup.iso@example.test',
        ]);

        TenantContext::clear();

        $this->actingAs($adminA)
            ->get(route('superadmin.dashboard'))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('superadmin.dashboard'))
            ->assertOk();
    }
}
