<?php

namespace Tests\Feature;

use App\Jobs\DapodikAutoSyncJob;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityHardeningBatch1Test extends TestCase
{
    use RefreshDatabase;

    public function test_cors_config_membatasi_origin_dan_method_api(): void
    {
        $cors = config('cors');

        $this->assertIsArray($cors);
        $this->assertSame(['api/*'], $cors['paths']);
        $this->assertNotContains('*', $cors['allowed_origins']);
        $this->assertNotEmpty($cors['allowed_origins']);
        $this->assertNotContains('*', $cors['allowed_methods']);
        $this->assertFalse($cors['supports_credentials']);
    }

    public function test_dapodik_auto_sync_job_memiliki_proteksi_unique_dan_without_overlapping(): void
    {
        $jobTenant1 = new DapodikAutoSyncJob(1);
        $jobTenant2 = new DapodikAutoSyncJob(2);
        $jobSingle = new DapodikAutoSyncJob(null);

        $this->assertInstanceOf(ShouldBeUnique::class, $jobTenant1);
        $this->assertSame('dapodik-auto-sync:1', $jobTenant1->uniqueId());
        $this->assertSame('dapodik-auto-sync:2', $jobTenant2->uniqueId());
        $this->assertSame('dapodik-auto-sync:single', $jobSingle->uniqueId());

        $middleware = $jobTenant1->middleware();
        $this->assertCount(1, $middleware);
        $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0]);
        $this->assertSame('dapodik-auto-sync:1', $middleware[0]->key);
    }

    public function test_import_presensi_mesin_menolak_file_berkonten_php_atau_gambar_yang_disamarkan(): void
    {
        $admin = User::factory()->admin()->create();

        $fakePhpAsCsv = UploadedFile::fake()->createWithContent(
            'karyawan.csv',
            "<?php\necho 'malicious';\n"
        );

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.import'), ['file' => $fakePhpAsCsv])
            ->assertSessionHasErrors('file');

        $pngBinary = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xde";
        $fakePngAsXlsx = UploadedFile::fake()->createWithContent('karyawan.xlsx', $pngBinary);

        $this->actingAs($admin)
            ->post(route('admin.presensi.mesin.karyawan.import'), ['file' => $fakePngAsXlsx])
            ->assertSessionHasErrors('file');
    }

    public function test_migrasi_menambahkan_index_pada_sepuluh_kolom_guru_dan_siswa(): void
    {
        $targets = [
            ['cbt_question_banks', 'guru_id'],
            ['cbt_results', 'siswa_id'],
            ['exam_attempts', 'siswa_id'],
            ['exam_banks', 'guru_id'],
            ['jurnal_mengajar', 'guru_id'],
            ['kelas_digital', 'guru_id'],
            ['kelas_digital_pengumpulan', 'siswa_id'],
            ['kelas_digital_progress', 'siswa_id'],
            ['nilai_mapel', 'guru_id'],
            ['perangkat_pembelajaran', 'guru_id'],
        ];

        foreach ($targets as [$table, $column]) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ditemukan.");

            $hasLeadingIndex = collect(Schema::getIndexes($table))
                ->contains(fn (array $index): bool => ($index['columns'][0] ?? null) === $column);

            $this->assertTrue($hasLeadingIndex, "Leading index untuk {$table}.{$column} tidak ditemukan.");
        }
    }
}
