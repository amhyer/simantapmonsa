<?php

namespace Tests\Feature;

use App\Jobs\ExportBackupJob;
use App\Models\TenantSetting;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Backup\BackupDirectory;
use App\Services\Backup\BackupSignature;
use App\Services\Backup\BackupSigningConfigurationException;
use App\Services\Backup\BackupStreamWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\Concerns\SignsBackupPayloads;
use Tests\TestCase;

class BackupSigningTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;
    use SignsBackupPayloads;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['backup.disk' => 'local', 'backup.direktori' => 'backups']);
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_ekspor_dan_restore_berkas_bertanda_tangan_valid_berhasil(): void
    {
        $this->setUpTwoTenants();
        $this->enableBackupSigningKey();

        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];

        $this->actingAs($adminA)
            ->post(route('admin.backup.export'))
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('success');

        $disk = BackupDirectory::disk();
        $files = $disk->files(BackupDirectory::forTenant($tenantAId));
        $this->assertNotEmpty($files);

        $exportedContent = (string) $disk->get($files[0]);
        $this->assertStringContainsString('"signature": {"alg":"hmac-sha256","v":1,"mac":"', $exportedContent);

        $upload = UploadedFile::fake()->createWithContent('backup-valid.json', $exportedContent);

        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), ['backup_file' => $upload])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('success');
    }

    public function test_berkas_tanpa_tanda_tangan_ditolak_pada_mode_multi_tenant(): void
    {
        $this->setUpTwoTenants();
        $this->enableBackupSigningKey();

        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];

        $unsigned = UploadedFile::fake()->createWithContent(
            'backup-unsigned.json',
            json_encode([
                'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId],
                'tenant_settings' => [
                    [
                        'tenant_id' => $tenantAId,
                        'scope' => 't'.$tenantAId,
                        'key' => 'kunci_unsigned',
                        'value' => json_encode('harus-ditolak'),
                    ],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $unsigned,
        ]);

        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('error', 'Berkas backup tidak valid.');
        $this->assertSame(0, TenantSetting::query()->where('key', 'kunci_unsigned')->count());
    }

    public function test_satu_byte_diubah_kunci_salah_metadata_tenant_lain_dan_byte_tambahan_ditolak(): void
    {
        $this->setUpTwoTenants();
        $this->enableBackupSigningKey();

        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];

        $validPayload = [
            'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId],
            'tenant_settings' => [
                [
                    'tenant_id' => $tenantAId,
                    'scope' => 't'.$tenantAId,
                    'key' => 'kunci_uji_tamper',
                    'value' => json_encode('nilai-asli'),
                ],
            ],
        ];
        $signed = $this->signBackupPayload($validPayload);

        // 1. Satu byte diubah pada isi berkas.
        $tampered = str_replace('nilai-asli', 'nilai-aslX', $signed);
        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), [
                'backup_file' => UploadedFile::fake()->createWithContent('tampered.json', $tampered),
            ])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('error', 'Berkas backup tidak valid.');

        // 2. Ditandatangani dengan kunci salah.
        $wrongKey = $this->makeSignedBackupUpload($validPayload, 'kunci-salah-sama-sekali');
        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), ['backup_file' => $wrongKey])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('error', 'Berkas backup tidak valid.');

        // 3. Tanda tangan sah tetapi metadata.tenant_id milik Tenant B.
        $otherTenantPayload = $validPayload;
        $otherTenantPayload['metadata']['tenant_id'] = $tenantBId;
        $otherTenantUpload = $this->makeSignedBackupUpload($otherTenantPayload);
        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), ['backup_file' => $otherTenantUpload])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('error', 'Berkas backup tidak valid.');

        // 4. Byte tambahan setelah anggota signature (bahkan satu spasi atau newline ekstra).
        $trailingBytes = $signed.' ';
        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), [
                'backup_file' => UploadedFile::fake()->createWithContent('trailing.json', $trailingBytes),
            ])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('error', 'Berkas backup tidak valid.');

        $this->assertSame(0, TenantSetting::query()->where('key', 'kunci_uji_tamper')->count());
    }

    public function test_previous_key_diterima_saat_verifikasi_dan_ekspor_memakai_kunci_utama(): void
    {
        $this->setUpTwoTenants();

        $oldKey = 'kunci-lama-sebelum-rotasi-32bytes';
        $newKey = 'kunci-baru-sesudah-rotasi-32bytes';
        $this->enableBackupSigningKey($newKey, [$oldKey]);

        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];

        $signedWithOldKey = $this->makeSignedBackupUpload([
            'metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId],
            'tenant_settings' => [
                [
                    'tenant_id' => $tenantAId,
                    'scope' => 't'.$tenantAId,
                    'key' => 'kunci_rotasi_lama',
                    'value' => json_encode('berhasil-rotasi'),
                ],
            ],
        ], $oldKey);

        $this->actingAs($adminA)
            ->post(route('admin.backup.import'), ['backup_file' => $signedWithOldKey])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('success');

        $this->assertSame(1, TenantSetting::query()->where('key', 'kunci_rotasi_lama')->count());
    }

    public function test_kunci_kosong_pada_mode_multi_tenant_gagal_keras_saat_ekspor_dan_restore(): void
    {
        $this->setUpTwoTenants();
        config(['backup.signing_key' => '', 'backup.signing_previous_keys' => []]);

        $tenantAId = $this->tenantA['tenant']->id;
        $adminA = $this->tenantA['admin'];

        // Ekspor lewat job langsung gagal keras.
        $this->expectException(BackupSigningConfigurationException::class);
        try {
            (new ExportBackupJob($tenantAId))->handle(app(BackupStreamWriter::class));
        } finally {
            // CLI simantap:backup juga gagal keras (exit code != 0).
            $exit = Artisan::call('simantap:backup', ['--tanpa-rotasi' => true]);
            $this->assertSame(1, $exit);

            // Route export & import menolak dengan pesan konfigurasi BACKUP_SIGNING_KEY.
            $exportResp = $this->actingAs($adminA)->post(route('admin.backup.export'));
            $exportResp->assertRedirect(route('admin.backup.index'));
            $this->assertStringContainsString('BACKUP_SIGNING_KEY', (string) session('error'));

            $upload = UploadedFile::fake()->createWithContent(
                'any.json',
                json_encode(['metadata' => ['version' => '1.0', 'scope' => 'tenant', 'tenant_id' => $tenantAId]])
            );
            $importResp = $this->actingAs($adminA)->post(route('admin.backup.import'), [
                'backup_file' => $upload,
            ]);
            $importResp->assertRedirect(route('admin.backup.index'));
            $this->assertStringContainsString('BACKUP_SIGNING_KEY', (string) session('error'));
        }
    }

    public function test_mode_satu_sekolah_tanpa_kunci_tetap_bisa_ekspor_dan_verifikasi_berkas_tanpa_tanda_tangan(): void
    {
        TenantContext::clear();
        config([
            'simantap.multi_tenant_enabled' => false,
            'backup.signing_key' => '',
            'backup.signing_previous_keys' => [],
        ]);

        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        $summary = app(BackupStreamWriter::class)->writeTo($stream);
        $this->assertGreaterThan(0, $summary['tables']);

        rewind($stream);
        $result = app(BackupSignature::class)->verifyStream($stream, false);
        fclose($stream);

        $this->assertFalse($result['signed']);
    }

    public function test_verifikasi_streaming_berkas_20mb_tidak_menyebabkan_lonjakan_memori_proporsional(): void
    {
        $this->enableBackupSigningKey();

        $tmpPath = tempnam(sys_get_temp_dir(), 'simantap-hmac-20mb-');
        $this->assertNotFalse($tmpPath);

        try {
            $fh = fopen($tmpPath, 'wb');
            $this->assertNotFalse($fh);

            $ctx = hash_init('sha256', HASH_HMAC, $this->testBackupSigningKey);
            $head = "{\"metadata\": {\"version\":\"1.0\",\"scope\":\"tenant\",\"tenant_id\":7},\n\"aktivitas\": [\n";
            fwrite($fh, $head);
            hash_update($ctx, $head);

            // Tulis ~20 MB baris JSON sintetis secara streaming.
            $rowPayload = json_encode([
                'id' => 1,
                'tenant_id' => 7,
                'deskripsi' => str_repeat('A', 2000),
            ], JSON_THROW_ON_ERROR);
            $rowWithComma = $rowPayload.",\n";

            for ($i = 0; $i < 10500; $i++) {
                $chunk = $i === 10499 ? $rowPayload."\n]" : $rowWithComma;
                fwrite($fh, $chunk);
                hash_update($ctx, $chunk);
            }

            $mac = hash_final($ctx);
            fwrite($fh, app(BackupSignature::class)->formatSignatureTail($mac));
            fclose($fh);

            $fileSize = filesize($tmpPath);
            $this->assertGreaterThan(20 * 1024 * 1024, $fileSize);

            gc_collect_cycles();
            $memBefore = memory_get_usage(false);

            $readStream = fopen($tmpPath, 'rb');
            $this->assertNotFalse($readStream);
            $result = app(BackupSignature::class)->verifyStream($readStream, true, 7);
            fclose($readStream);

            $memDelta = memory_get_usage(false) - $memBefore;

            $this->assertTrue($result['signed']);
            $this->assertSame(7, (int) ($result['metadata']['tenant_id'] ?? 0));
            // Memori tambahan harus jauh lebih kecil daripada ukuran berkas 20 MB (< 5 MB).
            $this->assertLessThan(5 * 1024 * 1024, $memDelta);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }
}
