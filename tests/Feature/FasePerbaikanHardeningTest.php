<?php

namespace Tests\Feature;

use App\Jobs\DapodikAutoSyncJob;
use App\Models\DapodikConfig;
use App\Models\SchoolSupportTicket;
use App\Models\SekolahSettings;
use App\Models\TenantInvoice;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\BackupStreamWriter;
use App\Services\Dapodik\DapodikClient;
use App\Services\GoogleSheetsService;
use App\Support\SpreadsheetGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Regresi perbaikan bertahap Fase 0–3:
 * route /register tanpa closure, validasi tenant lengkap, isolasi
 * tenant pada model yang sebelumnya unscoped, hardening SSRF
 * Dapodik, guard impor spreadsheet, checksum cadangan, dan jaminan
 * kolom Kata Sandi Sheets selalu kosong.
 */
class FasePerbaikanHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $nama, string $npsn, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => $nama,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    public function test_register_dialihkan_ke_pendaftaran_sekolah(): void
    {
        config(['simantap.school_registration_enabled' => true]);

        $this->get('/register')->assertRedirect(route('sekolah.register'));
    }

    public function test_superadmin_menyimpan_identitas_lengkap_dari_form_tenant(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->post(route('superadmin.tenants.store'), [
            'npsn' => '40301112',
            'nama_sekolah' => 'SMPN 12 Makassar',
            'subdomain' => 'smpn12uji',
            'jenjang' => 'SMP',
            'kepala_sekolah' => 'Dr. Hj. Aminah, M.Pd.',
            'alamat' => 'Jl. Pendidikan No. 12',
            'kota' => 'Makassar',
            'telepon' => '0411-555010',
            'admin_nama' => 'Operator SMPN 12',
            'admin_user' => 'admin_smpn12uji',
            'admin_email' => 'admin@smpn12uji.sch.id',
            'admin_password' => 'Password123!',
        ])->assertRedirect(route('superadmin.tenants.index'));

        $tenant = Tenant::where('subdomain', 'smpn12uji')->firstOrFail();
        $this->assertSame('SMP', $tenant->meta['jenjang'] ?? null);

        $settings = SekolahSettings::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->firstOrFail();
        $this->assertSame('Dr. Hj. Aminah, M.Pd.', $settings->kepala_sekolah);
        $this->assertSame('Jl. Pendidikan No. 12', $settings->alamat);
        $this->assertSame('Makassar', $settings->kota);
        $this->assertSame('0411-555010', $settings->telepon);
    }

    public function test_model_tiket_dan_invoice_terisolasi_antar_tenant(): void
    {
        $a = $this->buatTenant('Sekolah A', '10000011', 'sekolah-a11');
        $b = $this->buatTenant('Sekolah B', '10000012', 'sekolah-b12');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);

        TenantContext::run($a->id, function () use ($a, $adminA) {
            SchoolSupportTicket::create([
                'tenant_id' => $a->id,
                'user_id' => $adminA->id,
                'kategori' => 'kuota',
                'subjek' => 'Tiket rahasia A',
                'pesan' => 'Isi tiket A',
                'status' => 'menunggu',
            ]);
            TenantInvoice::create([
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $a->id,
                'nomor_invoice' => 'INV/UJI/A',
                'judul' => 'Invoice A',
                'status' => 'unpaid',
                'tgl_terbit' => now()->toDateString(),
                'tgl_jatuh_tempo' => now()->addDays(14)->toDateString(),
            ]);
        });

        TenantContext::run($b->id, function () {
            $this->assertSame(0, SchoolSupportTicket::query()->count());
            $this->assertSame(0, TenantInvoice::query()->count());
        });

        TenantContext::run($a->id, function () {
            $this->assertSame(1, SchoolSupportTicket::query()->count());
            $this->assertSame(1, TenantInvoice::query()->count());
        });
    }

    public function test_host_privat_ditolak_di_mode_multi_sekolah(): void
    {
        $this->assertNotNull(DapodikClient::validateHostSafety('10.0.0.1', true));
        $this->assertNotNull(DapodikClient::validateHostSafety('192.168.1.5', true));
        $this->assertNotNull(DapodikClient::validateHostSafety('172.16.0.9', true));
        $this->assertNotNull(DapodikClient::validateHostSafety('127.0.0.1', true));
        $this->assertNotNull(DapodikClient::validateHostSafety('169.254.169.254', true));
        $this->assertNull(DapodikClient::validateHostSafety('203.0.113.10', true));
        $this->assertNull(DapodikClient::validateHostSafety('10.0.0.1', false));
    }

    public function test_sanitize_cf_access_membuang_header_terlarang(): void
    {
        $clean = DapodikClient::sanitizeCfAccess([
            'CF-Access-Client-Id' => 'id-123',
            'Authorization' => 'Bearer dicuri',
            'Host' => 'evil.example',
            'X-Nama Buruk' => 'x',
            '' => 'y',
        ]);

        $this->assertSame(['CF-Access-Client-Id' => 'id-123'], $clean);
    }

    public function test_spreadsheet_guard_menolak_zip_besar(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'guard_').'.xlsx';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('x', 4096));
        $zip->close();

        try {
            SpreadsheetGuard::assertZipWithinLimit($path, 1024);
            $this->fail('Guard seharusnya menolak arsip dengan ukuran terurai melebihi batas.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('terlalu besar', $e->getMessage());
        } finally {
            @unlink($path);
        }
    }

    public function test_checksum_stream_backup_dihitung_tanpa_memuat_semua_isi(): void
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, 'isi-cadangan-uji');

        $hash = BackupStreamWriter::sha256OfStream($stream);

        $this->assertSame(hash('sha256', 'isi-cadangan-uji'), $hash);
        // Stream dikembalikan ke posisi awal agar siap diunggah pemanggil.
        $this->assertSame('isi-cadangan-uji', stream_get_contents($stream));
        fclose($stream);
    }

    public function test_kolom_kata_sandi_sheets_selalu_kosong(): void
    {
        $service = (new \ReflectionClass(GoogleSheetsService::class))->newInstanceWithoutConstructor();
        $model = (object) [
            'uuid' => 'uuid-uji',
            'nama_lengkap' => 'Guru Uji',
            'nama_pengguna' => 'guru.uji',
            'kata_sandi' => '$2y$12$hashrahasia',
            'peran' => 'guru',
            'terhubung_dengan' => [],
            'kelas_mata_pelajaran' => '6A',
            'aktif' => true,
            'terakhir_masuk' => null,
        ];

        $row = $service->buildRow('pengguna', $model);

        $this->assertSame('', $row[3]);
        $this->assertNotContains('$2y$12$hashrahasia', $row);
    }

    public function test_isdue_auto_sync_berdasarkan_interval(): void
    {
        $config = new DapodikConfig;
        $config->forceFill([
            'auto_sync_enabled' => true,
            'auto_sync_interval_hours' => 24,
            'auto_sync_last_run_at' => null,
        ]);
        $this->assertTrue(DapodikAutoSyncJob::isDue($config));

        $config->forceFill(['auto_sync_last_run_at' => now()]);
        $this->assertFalse(DapodikAutoSyncJob::isDue($config));

        $config->forceFill(['auto_sync_last_run_at' => now()->subDays(2)]);
        $this->assertTrue(DapodikAutoSyncJob::isDue($config));

        $config->forceFill(['auto_sync_enabled' => false, 'auto_sync_last_run_at' => null]);
        $this->assertFalse(DapodikAutoSyncJob::isDue($config));
    }
}
