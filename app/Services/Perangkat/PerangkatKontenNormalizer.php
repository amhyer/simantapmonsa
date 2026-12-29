<?php

namespace App\Services\Perangkat;

use App\Models\Perangkat\PerangkatPembelajaran;

/**
 * Ekstraksi dan sanitasi struktur konten JSON untuk setiap jenis perangkat ajar
 * (CP, TP, ATP, Prota, Promes, Modul Ajar/RPP, KKM/KKTP).
 */
final class PerangkatKontenNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public static function extract(mixed $raw, string $jenis): array
    {
        if (! is_array($raw)) {
            $raw = [];
        }

        // Jika textarea baris-per-baris dipakai untuk daftar (TP/ATP/Prota/Promes)
        return match ($jenis) {
            PerangkatPembelajaran::JENIS_CP => [
                'elemen' => trim((string) ($raw['elemen'] ?? '')),
                'capaian_pembelajaran' => trim((string) ($raw['capaian_pembelajaran'] ?? '')),
                'kompetensi_inti' => trim((string) ($raw['kompetensi_inti'] ?? '')),
                'konten_materi' => trim((string) ($raw['konten_materi'] ?? '')),
                'catatan_fase' => trim((string) ($raw['catatan_fase'] ?? '')),
            ],
            PerangkatPembelajaran::JENIS_TP => [
                'elemen' => trim((string) ($raw['elemen'] ?? '')),
                'capaian_rujukan' => trim((string) ($raw['capaian_rujukan'] ?? '')),
                'daftar_tp' => self::normalizeRows($raw['daftar_tp'] ?? [], ['kode', 'deskripsi', 'materi', 'jp']),
                'indikator_ketercapaian' => trim((string) ($raw['indikator_ketercapaian'] ?? '')),
            ],
            PerangkatPembelajaran::JENIS_ATP => [
                'elemen' => trim((string) ($raw['elemen'] ?? '')),
                'prasyarat' => trim((string) ($raw['prasyarat'] ?? '')),
                'alur_item' => self::normalizeRows($raw['alur_item'] ?? [], ['urutan', 'kode_tp', 'tujuan_pembelajaran', 'materi_pokok', 'alokasi_jp', 'semester', 'dimensi_profil']),
            ],
            PerangkatPembelajaran::JENIS_PROTA => [
                'daftar_unit' => self::normalizeRows($raw['daftar_unit'] ?? [], ['semester', 'nomor_unit', 'materi_topik', 'alokasi_jp', 'keterangan']),
                'catatan_tahunan' => trim((string) ($raw['catatan_tahunan'] ?? '')),
            ],
            PerangkatPembelajaran::JENIS_PROMES => [
                'bulan_efektif' => trim((string) ($raw['bulan_efektif'] ?? '')),
                'daftar_minggu' => self::normalizeRows($raw['daftar_minggu'] ?? [], ['bulan', 'minggu_ke', 'materi_topik', 'alokasi_jp', 'keterangan']),
                'catatan_kalender' => trim((string) ($raw['catatan_kalender'] ?? '')),
            ],
            PerangkatPembelajaran::JENIS_MODUL_AJAR => [
                'tujuan_pembelajaran' => trim((string) ($raw['tujuan_pembelajaran'] ?? '')),
                'pm' => [
                    'berkesadaran' => ! empty($raw['pm']['berkesadaran']),
                    'bermakna' => ! empty($raw['pm']['bermakna']),
                    'menggembirakan' => ! empty($raw['pm']['menggembirakan']),
                ],
                'dimensi' => array_values(array_filter(
                    is_array($raw['dimensi'] ?? null) ? $raw['dimensi'] : [],
                    fn ($v) => is_string($v) && trim($v) !== ''
                )),
                'pengalaman' => [
                    'memahami' => trim((string) ($raw['pengalaman']['memahami'] ?? '')),
                    'mengaplikasi' => trim((string) ($raw['pengalaman']['mengaplikasi'] ?? '')),
                    'merefleksi' => trim((string) ($raw['pengalaman']['merefleksi'] ?? '')),
                ],
                'pendahuluan' => trim((string) ($raw['pendahuluan'] ?? '')),
                'kegiatan_inti' => trim((string) ($raw['kegiatan_inti'] ?? '')),
                'penutup' => trim((string) ($raw['penutup'] ?? '')),
                'kesiapan_murid' => trim((string) ($raw['kesiapan_murid'] ?? '')),
                'karakteristik_materi' => trim((string) ($raw['karakteristik_materi'] ?? '')),
                'model_pembelajaran' => trim((string) ($raw['model_pembelajaran'] ?? '')),
                'asesmen' => trim((string) ($raw['asesmen'] ?? '')),
                'lkpd' => trim((string) ($raw['lkpd'] ?? '')),
                'rubrik' => trim((string) ($raw['rubrik'] ?? '')),
                'media_sumber' => trim((string) ($raw['media_sumber'] ?? '')),
                'refleksi_guru' => trim((string) ($raw['refleksi_guru'] ?? '')),
            ],
            PerangkatPembelajaran::JENIS_KKM => [
                'kompleksitas' => is_numeric($raw['kompleksitas'] ?? null) ? (int) $raw['kompleksitas'] : 75,
                'daya_dukung' => is_numeric($raw['daya_dukung'] ?? null) ? (int) $raw['daya_dukung'] : 75,
                'intake' => is_numeric($raw['intake'] ?? null) ? (int) $raw['intake'] : 75,
                'nilai_kkm' => is_numeric($raw['nilai_kkm'] ?? null) ? (int) $raw['nilai_kkm'] : 75,
                'interval_perlu_bimbingan' => trim((string) ($raw['interval_perlu_bimbingan'] ?? '')),
                'interval_cukup' => trim((string) ($raw['interval_cukup'] ?? '')),
                'interval_baik' => trim((string) ($raw['interval_baik'] ?? '')),
                'interval_sangat_baik' => trim((string) ($raw['interval_sangat_baik'] ?? '')),
                'catatan_penilaian' => trim((string) ($raw['catatan_penilaian'] ?? '')),
            ],
            default => [],
        };
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, array<string, string>>
     */
    public static function normalizeRows(mixed $rows, array $keys): array
    {
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = [];
            $hasValue = false;
            foreach ($keys as $k) {
                $val = trim((string) ($row[$k] ?? ''));
                $item[$k] = $val;
                if ($val !== '') {
                    $hasValue = true;
                }
            }
            if ($hasValue) {
                $clean[] = $item;
            }
        }

        return $clean;
    }
}
