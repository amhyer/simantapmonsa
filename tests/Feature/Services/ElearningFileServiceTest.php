<?php

namespace Tests\Feature\Services;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Elearning\ElearningFileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ElearningFileServiceTest extends TestCase
{
    private ElearningFileService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ElearningFileService::DISK);
        $this->service = app(ElearningFileService::class);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_store_dan_download_mengisolasi_path_per_tenant_dan_menambah_header_nosniff(): void
    {
        $file = UploadedFile::fake()->createWithContent('Materi Bab 1 (Revisi).txt', 'Ringkasan materi pembelajaran.');

        $stored = $this->service->store($file, 'Materi Kelas!', 42, 'lampiran');

        $this->assertStringStartsWith('elearning/tenant-42/materikelas/', $stored['path']);
        $this->assertStringEndsWith('.txt', $stored['path']);
        $this->assertSame('Materi Bab 1 (Revisi).txt', $stored['original_name']);
        $this->assertSame('text/plain', $stored['mime']);
        $this->assertGreaterThan(0, $stored['size']);
        Storage::disk(ElearningFileService::DISK)->assertExists($stored['path']);

        $response = $this->service->download($stored['path'], $stored['original_name']);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_store_menolak_ekstensi_berbahaya_dan_mime_palsu(): void
    {
        $phpFile = UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1; ?>');
        try {
            $this->service->store($phpFile, 'materi', 1, 'lampiran');
            $this->fail('Seharusnya menolak ekstensi .php.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lampiran', $e->errors());
        }

        $svgFile = UploadedFile::fake()->createWithContent('xss.svg', '<svg onload="alert(1)"></svg>');
        try {
            $this->service->store($svgFile, 'materi', 1, 'lampiran');
            $this->fail('Seharusnya menolak ekstensi .svg.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lampiran', $e->errors());
        }

        // File HTML nyata disamarkan dengan ekstensi .pdf -> finfo mendeteksi text/html (ditolak)
        $tmpPath = tempnam(sys_get_temp_dir(), 'spoof_');
        file_put_contents($tmpPath, '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');
        try {
            $spoofedPdf = new UploadedFile($tmpPath, 'palsu.pdf', 'application/pdf', null, true);
            $this->service->store($spoofedPdf, 'materi', 1, 'lampiran');
            $this->fail('Seharusnya menolak file HTML yang disamarkan sebagai .pdf.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lampiran', $e->errors());
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_delete_quietly_dan_download_404_untuk_berkas_hilang(): void
    {
        $file = UploadedFile::fake()->createWithContent('catatan.txt', 'Isi catatan');
        $stored = $this->service->store($file, 'tugas', 7);

        Storage::disk(ElearningFileService::DISK)->assertExists($stored['path']);

        $this->service->deleteQuietly($stored['path']);
        Storage::disk(ElearningFileService::DISK)->assertMissing($stored['path']);

        // Tidak boleh melempar exception untuk null atau path yang tidak ada
        $this->service->deleteQuietly(null);
        $this->service->deleteQuietly('elearning/tenant-7/tidak-ada.txt');

        $this->expectException(NotFoundHttpException::class);
        $this->service->download('elearning/tenant-7/tidak-ada.txt');
    }
}
