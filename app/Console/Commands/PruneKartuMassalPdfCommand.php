<?php

namespace App\Console\Commands;

use App\Services\Presensi\CetakKartuMassalBatchStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneKartuMassalPdfCommand extends Command
{
    public const BASE_DIRECTORY = 'kartu-cetak-pdf';

    public const DEFAULT_MARGIN_SECONDS = 600;

    protected $signature = 'presensi:kartu-pdf-prune
        {--dry-run : Simulasikan penghapusan tanpa menghapus berkas}
        {--ttl= : Batas umur berkas dalam detik (bawaan: TTL batch 7200 + margin 600)}';

    protected $description = 'Hapus berkas PDF sementara cetak kartu massal yang telah melewati TTL batch';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $ttlOption = $this->option('ttl');
        $maxAgeSeconds = is_numeric($ttlOption) && (int) $ttlOption > 0
            ? (int) $ttlOption
            : CetakKartuMassalBatchStore::TTL_SECONDS + self::DEFAULT_MARGIN_SECONDS;

        $disk = Storage::disk('local');
        if (! $disk->exists(self::BASE_DIRECTORY)) {
            $this->info('Direktori '.self::BASE_DIRECTORY.'/ belum ada. Tidak ada berkas yang dibersihkan.');

            return self::SUCCESS;
        }

        $cutoff = now()->getTimestamp() - $maxAgeSeconds;
        $files = $disk->allFiles(self::BASE_DIRECTORY);
        $matched = 0;
        $deleted = 0;

        foreach ($files as $path) {
            if (! str_starts_with($path, self::BASE_DIRECTORY.'/') || str_contains($path, '..')) {
                continue;
            }

            $lastModified = $disk->lastModified($path);
            if ($lastModified >= $cutoff) {
                continue;
            }

            $matched++;

            if ($dryRun) {
                $this->line("[dry-run] Akan menghapus: {$path}");

                continue;
            }

            if ($disk->delete($path)) {
                $deleted++;
            }
        }

        if ($dryRun) {
            $this->info("Dry-run selesai: {$matched} berkas PDF melewati batas {$maxAgeSeconds} detik (tidak ada yang dihapus).");
        } else {
            $this->info("Menghapus {$deleted} dari {$matched} berkas PDF kartu massal yang melewati batas {$maxAgeSeconds} detik.");
        }

        return self::SUCCESS;
    }
}
