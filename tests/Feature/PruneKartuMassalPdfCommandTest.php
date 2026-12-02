<?php

namespace Tests\Feature;

use App\Console\Commands\PruneKartuMassalPdfCommand;
use App\Services\Presensi\CetakKartuMassalBatchStore;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneKartuMassalPdfCommandTest extends TestCase
{
    public function test_dry_run_tidak_menghapus_berkas_pdf_lama_maupun_baru(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');

        $oldTimestamp = now()->getTimestamp() - (CetakKartuMassalBatchStore::TTL_SECONDS + PruneKartuMassalPdfCommand::DEFAULT_MARGIN_SECONDS + 120);
        $freshTimestamp = now()->getTimestamp() - 300;

        $oldTenantA = 'kartu-cetak-pdf/t10/batch-lama-a.pdf';
        $freshTenantA = 'kartu-cetak-pdf/t10/batch-baru-a.pdf';
        $oldTenantB = 'kartu-cetak-pdf/t20/batch-lama-b.pdf';
        $outsideOld = 'dokumen-lain/penting.pdf';

        foreach ([$oldTenantA, $freshTenantA, $oldTenantB, $outsideOld] as $path) {
            $disk->put($path, '%PDF-1.4 dummy');
        }

        touch($disk->path($oldTenantA), $oldTimestamp);
        touch($disk->path($freshTenantA), $freshTimestamp);
        touch($disk->path($oldTenantB), $oldTimestamp);
        touch($disk->path($outsideOld), $oldTimestamp);

        $this->artisan('presensi:kartu-pdf-prune', ['--dry-run' => true])
            ->assertSuccessful();

        $disk->assertExists($oldTenantA);
        $disk->assertExists($freshTenantA);
        $disk->assertExists($oldTenantB);
        $disk->assertExists($outsideOld);
    }

    public function test_hanya_menghapus_berkas_lama_di_dalam_kartu_cetak_pdf_semua_scope(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');

        $oldTimestamp = now()->getTimestamp() - (CetakKartuMassalBatchStore::TTL_SECONDS + PruneKartuMassalPdfCommand::DEFAULT_MARGIN_SECONDS + 120);
        $freshTimestamp = now()->getTimestamp() - 600;

        $oldTenantA = 'kartu-cetak-pdf/t10/batch-lama-a.pdf';
        $freshTenantA = 'kartu-cetak-pdf/t10/batch-baru-a.pdf';
        $oldTenantB = 'kartu-cetak-pdf/t20/batch-lama-b.pdf';
        $freshTenantB = 'kartu-cetak-pdf/t20/batch-baru-b.pdf';
        $oldSingle = 'kartu-cetak-pdf/single/batch-lama-single.pdf';
        $outsideOld = 'dokumen-lain/arsip-lama.pdf';

        foreach ([$oldTenantA, $freshTenantA, $oldTenantB, $freshTenantB, $oldSingle, $outsideOld] as $path) {
            $disk->put($path, '%PDF-1.4 dummy');
        }

        touch($disk->path($oldTenantA), $oldTimestamp);
        touch($disk->path($freshTenantA), $freshTimestamp);
        touch($disk->path($oldTenantB), $oldTimestamp);
        touch($disk->path($freshTenantB), $freshTimestamp);
        touch($disk->path($oldSingle), $oldTimestamp);
        touch($disk->path($outsideOld), $oldTimestamp);

        $this->artisan('presensi:kartu-pdf-prune')
            ->assertSuccessful();

        // Berkas lama di seluruh scope kartu-cetak-pdf/ terhapus.
        $disk->assertMissing($oldTenantA);
        $disk->assertMissing($oldTenantB);
        $disk->assertMissing($oldSingle);

        // Berkas baru dan berkas di luar kartu-cetak-pdf/ tetap utuh.
        $disk->assertExists($freshTenantA);
        $disk->assertExists($freshTenantB);
        $disk->assertExists($outsideOld);
    }
}
