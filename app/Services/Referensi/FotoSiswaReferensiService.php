<?php

namespace App\Services\Referensi;

use App\Models\Siswa;
use App\Services\Media\SiswaFotoStorage;
use Illuminate\Http\UploadedFile;

class FotoSiswaReferensiService
{
    public function __construct(
        private readonly SiswaFotoStorage $fotoStorage,
    ) {}

    /**
     * Proses unggah massal foto siswa dari arsip ZIP dan/atau daftar file gambar.
     *
     * @param  array<int, UploadedFile>  $fotoFiles
     * @return array{cocok: int, tidak_cocok: array<int, string>}
     */
    public function importMassal(
        ?UploadedFile $zipFile,
        array $fotoFiles,
        bool $resetSemua = false,
    ): array {
        if ($resetSemua) {
            $this->resetSemua();
        }

        $cocok = 0;
        $tidakCocok = [];
        $siswaByKey = $this->buildSiswaLookup();

        if ($zipFile !== null && class_exists(\ZipArchive::class)) {
            $this->processZipArchive($zipFile, $siswaByKey, $cocok, $tidakCocok);
        }

        foreach ($fotoFiles as $file) {
            $kunci = trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
            $siswa = $siswaByKey[$kunci] ?? null;

            if (! $siswa) {
                $tidakCocok[] = $file->getClientOriginalName();

                continue;
            }

            $newPath = $this->fotoStorage->storeUploadedFile($file);
            if ($newPath === null) {
                $tidakCocok[] = $file->getClientOriginalName();

                continue;
            }

            $this->fotoStorage->deleteFromAllDisks($siswa->foto);
            $siswa->update(['foto' => $newPath]);
            $cocok++;
        }

        return [
            'cocok' => $cocok,
            'tidak_cocok' => $tidakCocok,
        ];
    }

    public function resetSemua(): int
    {
        $berfoto = Siswa::whereNotNull('foto')->get();
        $jumlah = 0;

        foreach ($berfoto as $siswa) {
            $this->fotoStorage->deleteFromAllDisks($siswa->foto);
            $siswa->update(['foto' => null]);
            $jumlah++;
        }

        return $jumlah;
    }

    /**
     * @return array<string, Siswa>
     */
    private function buildSiswaLookup(): array
    {
        $siswaByKey = [];
        $allSiswa = Siswa::query()->get(['id', 'tenant_id', 'nisn', 'nis', 'foto']);

        foreach ($allSiswa as $s) {
            if (! empty($s->nisn)) {
                $siswaByKey[(string) $s->nisn] = $s;
            }
            if (! empty($s->nis)) {
                $siswaByKey[(string) $s->nis] = $s;
            }
        }

        return $siswaByKey;
    }

    /**
     * @param  array<string, Siswa>  $siswaByKey
     * @param  array<int, string>  $tidakCocok
     */
    private function processZipArchive(
        UploadedFile $zipFile,
        array $siswaByKey,
        int &$cocok,
        array &$tidakCocok,
    ): void {
        $maxZipEntries = max(1, (int) config('simantap.foto_zip_max_entries', 200));
        $maxZipBytes = max(1, (int) config('simantap.foto_zip_max_uncompressed_bytes', 100 * 1024 * 1024));

        $zip = new \ZipArchive;
        if ($zip->open($zipFile->getRealPath()) !== true) {
            return;
        }

        $processedEntries = 0;
        $totalUncompressedBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (! $entryName || str_ends_with($entryName, '/') || str_starts_with(basename($entryName), '.')) {
                continue;
            }

            $processedEntries++;
            if ($processedEntries > $maxZipEntries) {
                $tidakCocok[] = 'Batas maksimal entri ZIP terlampaui.';

                break;
            }

            $kunci = trim(pathinfo($entryName, PATHINFO_FILENAME));
            $siswa = $siswaByKey[$kunci] ?? null;
            if (! $siswa) {
                $tidakCocok[] = basename($entryName);

                continue;
            }

            // Baca stream secara terbatas terhadap byte nyata (tidak hanya percaya header/stat ZIP)
            $remainingBudget = $maxZipBytes - $totalUncompressedBytes;
            if ($remainingBudget <= 0) {
                $tidakCocok[] = 'Batas total ukuran terdekompresi ZIP terlampaui.';

                break;
            }

            $entryLimit = min(SiswaFotoStorage::MAX_IMAGE_BYTES, $remainingBudget);
            $stream = $zip->getStream($entryName);
            if ($stream === false) {
                $tidakCocok[] = basename($entryName);

                continue;
            }

            $contents = '';
            $exceededEntry = false;
            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    break;
                }
                $contents .= $chunk;
                if (strlen($contents) > $entryLimit) {
                    $exceededEntry = true;

                    break;
                }
            }
            fclose($stream);

            $totalUncompressedBytes += strlen($contents);
            if ($exceededEntry) {
                if ($totalUncompressedBytes > $maxZipBytes) {
                    $tidakCocok[] = 'Batas total ukuran terdekompresi ZIP terlampaui.';

                    break;
                }
                $tidakCocok[] = basename($entryName);

                continue;
            }

            $targetPath = $this->fotoStorage->storeRawBytes($contents);
            if ($targetPath === null) {
                $tidakCocok[] = basename($entryName);

                continue;
            }

            $this->fotoStorage->deleteFromAllDisks($siswa->foto);
            $siswa->update(['foto' => $targetPath]);
            $cocok++;
        }

        $zip->close();
    }
}
