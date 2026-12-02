<?php

namespace Tests\Feature;

use App\Models\Siswa;
use App\Models\TenantSetting;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\TenantSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\Concerns\SignsBackupPayloads;
use Tests\TestCase;

class BackupRestoreTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;
    use SignsBackupPayloads;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableBackupSigningKey();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    private function makeBackupUpload(array $payload): UploadedFile
    {
        $payload['metadata'] = array_merge([
            'version' => '1.0',
            'scope' => 'tenant',
            'tenant_id' => $this->tenantA['tenant']->id,
        ], $payload['metadata'] ?? []);

        return $this->makeSignedBackupUpload($payload, null, 'backup-modifikasi.json');
    }

    public function test_restore_menolak_baris_dengan_tenant_id_milik_tenant_lain(): void
    {
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $siswaB = $this->tenantB['siswa'];

        $file = $this->makeBackupUpload([
            'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantBId],
            'siswa' => [
                [
                    'id' => $siswaB->id,
                    'tenant_id' => $tenantBId,
                    'guru_id' => $this->tenantB['guru']->id,
                    'rombel_id' => $this->tenantB['rombel']->id,
                    'semester_id' => $this->tenantB['semester']->id,
                    'nis' => $siswaB->nis,
                    'nama_peserta_didik' => 'Diubah Oleh Tenant A',
                    'kelas' => '6A',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                ],
            ],
        ]);

        // Status assertion
        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $file,
        ]);
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('error');

        // Data assertion
        $siswaBFresh = Siswa::withoutGlobalScopes()->find($siswaB->id);
        $this->assertSame('Siswa Isolasi B', $siswaBFresh->nama_peserta_didik);
        $this->assertFalse(TenantContext::check());
    }

    public function test_restore_tenant_settings_dengan_scope_tenant_b_tidak_mengubah_setting_tenant_b(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];

        app(TenantSettingService::class)->put(['nama_instansi' => 'Asli Tenant B'], $tenantBId);
        // Hangatkan cache Tenant A sebelum restore untuk menguji invalidasi cache otomatis.
        $this->assertNull(TenantContext::run($tenantAId, fn () => setting('kunci_injeksi_lintas_tenant')));

        $file = $this->makeBackupUpload([
            'metadata' => ['version' => '1.0'],
            'tenant_settings' => [
                [
                    'tenant_id' => null,
                    'scope' => 't'.$tenantBId,
                    'key' => 'kunci_injeksi_lintas_tenant',
                    'value' => json_encode('Disusupi Tenant A'),
                ],
            ],
        ]);

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $file,
        ]);

        // Status assertion
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('success');

        // Data assertion: Tenant B tidak berubah dan tidak terbaca; baris dinormalkan ke scope Tenant A & cache ter-invalidasi.
        Cache::forget('app_settings:t'.$tenantBId);
        $nilaiInjeksiDiB = TenantContext::run($tenantBId, fn () => setting('kunci_injeksi_lintas_tenant'));
        $nilaiAsliDiB = TenantContext::run($tenantBId, fn () => setting('nama_instansi'));
        $nilaiDiA = TenantContext::run($tenantAId, fn () => setting('kunci_injeksi_lintas_tenant'));

        $this->assertNull($nilaiInjeksiDiB);
        $this->assertSame('Asli Tenant B', $nilaiAsliDiB);
        $this->assertSame('Disusupi Tenant A', $nilaiDiA);
        $this->assertSame(
            0,
            TenantSetting::query()
                ->where('scope', 't'.$tenantBId)
                ->where('key', 'kunci_injeksi_lintas_tenant')
                ->count()
        );
        $this->assertSame(
            1,
            TenantSetting::query()
                ->where('scope', 't'.$tenantAId)
                ->where('tenant_id', $tenantAId)
                ->where('key', 'kunci_injeksi_lintas_tenant')
                ->count()
        );
        $this->assertFalse(TenantContext::check());
    }

    public function test_restore_tenant_settings_dengan_scope_single_dan_tenant_id_null_ditolak_atau_dinormalkan(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];

        $file = $this->makeBackupUpload([
            'metadata' => ['version' => '1.0'],
            'tenant_settings' => [
                [
                    'tenant_id' => null,
                    'scope' => 'single',
                    'key' => 'kunci_single_injeksi',
                    'value' => json_encode('Nilai Single Palsu'),
                ],
            ],
        ]);

        // Status assertion
        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $file,
        ]);
        $response->assertRedirect(route('admin.backup.index'));

        // Data assertion: tidak boleh ada baris tersimpan pada scope 'single'; dinormalkan ke scope Tenant A.
        $this->assertSame(
            0,
            TenantSetting::query()
                ->where('scope', 'single')
                ->where('key', 'kunci_single_injeksi')
                ->count()
        );
        $this->assertSame(
            1,
            TenantSetting::query()
                ->where('scope', 't'.$tenantAId)
                ->where('tenant_id', $tenantAId)
                ->where('key', 'kunci_single_injeksi')
                ->count()
        );
        $this->assertFalse(TenantContext::check());
    }

    public function test_restore_siswa_dengan_rombel_id_dan_guru_id_milik_tenant_b_ditolak(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $rombelB = $this->tenantB['rombel'];
        $guruB = $this->tenantB['guru'];

        $file = $this->makeBackupUpload([
            'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId],
            'tenant_settings' => [
                [
                    'tenant_id' => $tenantAId,
                    'scope' => 't'.$tenantAId,
                    'key' => 'kunci_seharusnya_rollback',
                    'value' => json_encode('harus-batal'),
                ],
            ],
            'siswa' => [
                [
                    'uuid' => (string) Str::uuid(),
                    'tenant_id' => $tenantAId,
                    'guru_id' => $guruB->id,
                    'rombel_id' => $rombelB->id,
                    'semester_id' => $this->tenantA['semester']->id,
                    'nama_guru' => $guruB->nama_lengkap,
                    'nis' => 'NISA-CROSS-01',
                    'nama_peserta_didik' => 'Siswa Tautan Lintas Tenant',
                    'kelas' => '6A',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                ],
            ],
        ]);

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $file,
        ]);

        // Status assertion: ditolak dengan pesan error generik.
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('error', 'Berkas backup tidak valid.');

        // Data assertion: seluruh transaksi di-rollback (siswa lintas tenant maupun tenant_settings tidak tersimpan).
        $this->assertSame(
            0,
            Siswa::withoutGlobalScopes()
                ->where('tenant_id', $tenantAId)
                ->where(function ($q) use ($rombelB, $guruB): void {
                    $q->where('rombel_id', $rombelB->id)
                        ->orWhere('guru_id', $guruB->id);
                })
                ->count()
        );
        $this->assertSame(
            0,
            TenantSetting::query()
                ->where('scope', 't'.$tenantAId)
                ->where('key', 'kunci_seharusnya_rollback')
                ->count()
        );
        $this->assertFalse(TenantContext::check());
    }

    public function test_tenant_audit_integrity_bersih_setelah_restore_lintas_tenant_di_rollback(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $rombelB = $this->tenantB['rombel'];
        $guruB = $this->tenantB['guru'];

        $file = $this->makeBackupUpload([
            'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId],
            'siswa' => [
                [
                    'uuid' => (string) Str::uuid(),
                    'tenant_id' => $tenantAId,
                    'guru_id' => $guruB->id,
                    'rombel_id' => $rombelB->id,
                    'semester_id' => $this->tenantA['semester']->id,
                    'nama_guru' => $guruB->nama_lengkap,
                    'nis' => 'NISA-AUDIT-01',
                    'nama_peserta_didik' => 'Siswa Uji Audit Integritas',
                    'kelas' => '6A',
                    'jenis_kelamin' => 'L',
                    'aktif' => true,
                ],
            ],
        ]);

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $file,
        ]);
        $response->assertSessionHas('error', 'Berkas backup tidak valid.');

        $exitCode = Artisan::call('tenant:audit-integrity', ['--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, (int) ($report['total_mismatches'] ?? -1));
        $this->assertFalse(TenantContext::check());
    }
}
