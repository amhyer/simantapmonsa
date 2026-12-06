<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use ZipArchive;

/**
 * Pengaman impor spreadsheet dari berkas tidak tepercaya.
 *
 * Batas ukuran berkas terkompresi (mis. 2–5 MB pada rule validasi)
 * tidak cukup: XLSX adalah ZIP yang dapat mengembang menjadi XML
 * ratusan MB di memori (zip bomb) saat `IOFactory::load()` membaca
 * sharedStrings/sheet XML. Guard ini menolak berkas yang ukuran
 * terurai (uncompressed) totalnya melebihi batas sebelum parser
 * spreadsheet menyentuhnya, dan membatasi dimensi sheet yang dibaca.
 */
class SpreadsheetGuard
{
    /** Batas total ukuran terurai semua entri ZIP XLSX (50 MB). */
    public const MAX_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;

    /**
     * Tolak arsip ZIP (XLSX) yang total ukuran terurainya melebihi batas.
     * Berkas non-ZIP (XLS/CSV) dilewati — pemeriksaan dimensi sheet
     * tetap berlaku setelah dimuat.
     */
    public static function assertZipWithinLimit(string $path, int $maxBytes = self::MAX_UNCOMPRESSED_BYTES): void
    {
        if (! is_file($path)) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return;
        }

        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $total += (int) ($stat['size'] ?? 0);
                if ($total > $maxBytes) {
                    throw new RuntimeException(
                        'File Excel terlalu besar setelah dibuka (melebihi '.round($maxBytes / 1024 / 1024).' MB). File kemungkinan rusak atau berbahaya.'
                    );
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * Tolak sheet yang dimensi datanya melebihi batas baris/kolom.
     */
    public static function assertSheetWithinLimit(Worksheet $sheet, int $maxRows, int $maxColumns = 40): void
    {
        $rows = (int) $sheet->getHighestDataRow();
        $columns = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($rows > $maxRows || $columns > $maxColumns) {
            throw new RuntimeException(
                "File Excel melebihi batas {$maxRows} baris / {$maxColumns} kolom (terbaca {$rows} baris / {$columns} kolom)."
            );
        }
    }
}
