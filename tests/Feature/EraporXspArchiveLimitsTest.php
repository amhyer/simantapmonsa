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

    public function test_menolak_arsip_xsp_dengan_header_ukuran_palsu_lebih_kecil_dari_isi_aktual(): void
    {
        config([
            'backup.xsp_max_entries' => 10,
            'backup.xsp_max_entry_bytes' => 1024,
            'backup.xsp_max_total_bytes' => 4096,
            'backup.xsp_max_json_bytes' => 4096,
        ]);

        // Buat ZIP tunggal (langsung berisi .enc terkompresi > 2 KB), lalu palsukan
        // field uncompressed_size di Local File Header & Central Directory menjadi 100 byte.
        $base = tempnam(sys_get_temp_dir(), 'xsp-spoof-');
        $this->assertNotFalse($base);
        $spoofedPath = $base.'.xsp';
        @unlink($base);
        $this->tempFiles[] = $spoofedPath;

        $payload = $this->makeEncryptedEnvelope('public.tabel_spoof', str_repeat('Z', 2200));
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($spoofedPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('bcke_1.enc', $payload);
        $zip->close();

        $raw = (string) file_get_contents($spoofedPath);
        $fakeSize = pack('V', 100);

        // Patch uncompressed_size pada Local File Header (offset +22 dari PK\x03\x04)
        $lfhPos = strpos($raw, "PK\x03\x04");
        $this->assertNotFalse($lfhPos);
        $raw = substr_replace($raw, $fakeSize, $lfhPos + 22, 4);

        // Patch uncompressed_size pada Central Directory Header (offset +24 dari PK\x01\x02)
        $cdPos = strpos($raw, "PK\x01\x02");
        $this->assertNotFalse($cdPos);
        $raw = substr_replace($raw, $fakeSize, $cdPos + 24, 4);

        file_put_contents($spoofedPath, $raw);

        // Pastikan header ZIP benar-benar melaporkan 100 byte (< 1024) sehingga lolos statIndex().
        $check = new ZipArchive;
        $this->assertSame(true, $check->open($spoofedPath));
        $stat = $check->statIndex(0);
        $check->close();
        $this->assertSame(100, (int) ($stat['size'] ?? -1));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($spoofedPath);
    }

    public function test_default_xsp_max_total_bytes_40_mib_serta_tolak_di_atas_dan_terima_di_bawah_batas_total(): void
    {
        $this->assertSame(41943040, (int) config('backup.xsp_max_total_bytes'));

        // Batas total diturunkan lewat config untuk menguji arsip sintetis kecil.
        config([
            'backup.xsp_max_entries' => 10,
            'backup.xsp_max_entry_bytes' => 2048,
            'backup.xsp_max_total_bytes' => 3072,
            'backup.xsp_max_json_bytes' => 4096,
        ]);

        // 1. Arsip sah dengan 2 entri kecil (total Base64 ~2.0 KB < 3.0 KB) berhasil diekstrak.
        $validXsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_satu', str_repeat('S', 600)),
            'bcke_2.enc' => $this->makeEncryptedEnvelope('public.tabel_dua', str_repeat('D', 600)),
        ]);

        $tables = app(EraporXspArchive::class)->extractTablesFromXsp($validXsp);
        $this->assertArrayHasKey('public.tabel_satu', $tables);
        $this->assertArrayHasKey('public.tabel_dua', $tables);

        // 2. Arsip dengan 3 entri yang masing-masing < 2 KB tetapi total > 3 KB ditolak.
        $oversizedXsp = $this->buildNestedXsp([
            'bcke_1.enc' => $this->makeEncryptedEnvelope('public.tabel_1', str_repeat('A', 800)),
            'bcke_2.enc' => $this->makeEncryptedEnvelope('public.tabel_2', str_repeat('B', 800)),
            'bcke_3.enc' => $this->makeEncryptedEnvelope('public.tabel_3', str_repeat('C', 800)),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(EraporXspArchive::GENERIC_LIMIT_ERROR);

        app(EraporXspArchive::class)->extractTablesFromXsp($oversizedXsp);
    }
}
