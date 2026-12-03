<?php

namespace Tests\Feature;

use App\Services\Backup\EraporXspArchive;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class EraporXspArchiveLimitsTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $rawEntries
     */
    private function buildNestedXsp(array $rawEntries): string
    {
        $inner = tempnam(sys_get_temp_dir(), 'xsp-lim-in-');
        $outerBase = tempnam(sys_get_temp_dir(), 'xsp-lim-out-');
        $this->assertNotFalse($inner);
        $this->assertNotFalse($outerBase);
        $outer = $outerBase.'.xsp';
        @unlink($outerBase);
        $this->tempFiles[] = $inner;
        $this->tempFiles[] = $outer;

        $zIn = new ZipArchive;
        $this->assertSame(true, $zIn->open($inner, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($rawEntries as $name => $content) {
            $zIn->addFromString($name, $content);
        }
        $zIn->close();

        $zOut = new ZipArchive;
        $this->assertSame(true, $zOut->open($outer, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zOut->addFile($inner, 'file_hasilbackuprsp.xsp');
        $zOut->close();

        return $outer;
    }

    private function makeEncryptedEnvelope(string $table, string $filler = 'ok'): string
    {
        $archive = app(EraporXspArchive::class);
        $plain = json_encode([[
            'tabel' => $table,
            'data' => [['id' => (string) Str::uuid(), 'v' => $filler]],
        ]], JSON_THROW_ON_ERROR);

        return $archive->encryptEntry($plain);
    }

    public function test_menolak_arsip_xsp_jika_jumlah_entri_melebihi_batas(): void
    {
        config([
            'backup.xsp_max_entries' => 2,
            'backup.xsp_max_entry_bytes' => 1024 * 1024,
            'backup.xsp_max_total_bytes' => 1024 * 1024,
            'backup.xsp_max_json_bytes' => 1024 * 1024,
        ]);

        $xsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_a'),
            'bcke_2.enc' => $this->makeEncryptedEnvelope('public.tabel_b'),
            'bcke_3.enc' => $this->makeEncryptedEnvelope('public.tabel_c'),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($xsp);
    }

    public function test_menolak_arsip_xsp_jika_ukuran_dekompresi_per_entri_melebihi_batas(): void
    {
        config([
            'backup.xsp_max_entries' => 10,
            'backup.xsp_max_entry_bytes' => 1024,
            'backup.xsp_max_total_bytes' => 1024 * 1024,
            'backup.xsp_max_json_bytes' => 1024 * 1024,
        ]);

        $xsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_besar', str_repeat('X', 2048)),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($xsp);
    }

    public function test_menolak_arsip_xsp_jika_ukuran_dekompresi_total_melebihi_batas(): void
    {
        config([
            'backup.xsp_max_entries' => 10,
            'backup.xsp_max_entry_bytes' => 2048,
            'backup.xsp_max_total_bytes' => 2048,
            'backup.xsp_max_json_bytes' => 1024 * 1024,
        ]);

        $xsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_1', str_repeat('A', 900)),
            'bcke_2.enc' => $this->makeEncryptedEnvelope('public.tabel_2', str_repeat('B', 900)),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($xsp);
    }

    public function test_menolak_arsip_xsp_jika_ukuran_json_hasil_dekripsi_melebihi_batas(): void
    {
        config([
            'backup.xsp_max_entries' => 10,
            'backup.xsp_max_entry_bytes' => 1024 * 1024,
            'backup.xsp_max_total_bytes' => 1024 * 1024,
            'backup.xsp_max_json_bytes' => 512,
        ]);

        $xsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_json', str_repeat('J', 700)),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($xsp);
    }

    public function test_arsip_xsp_valid_di_bawah_batas_berhasil_diekstrak(): void
    {
        config([
            'backup.xsp_max_entries' => 5,
            'backup.xsp_max_entry_bytes' => 4096,
            'backup.xsp_max_total_bytes' => 8192,
            'backup.xsp_max_json_bytes' => 2048,
        ]);

        $xsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_ok', 'aman'),
        ]);

        $tables = app(EraporXspArchive::class)->extractTablesFromXsp($xsp);

        $this->assertArrayHasKey('public.tabel_ok', $tables);
        $this->assertCount(1, $tables['public.tabel_ok']['rows']);
    }
}
