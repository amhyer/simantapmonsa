<?php

namespace App\Services\Cetak;

use App\Models\SekolahSettings;
use App\Services\PembelajaranMendalam\TandaTanganPdfService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Pengelolaan konfigurasi cetak/tampilan rapor serta penyimpanan aset media
 * privat (TTD Kepala Sekolah, TTD Wali Kelas, Watermark) pada disk `local`
 * dengan fallback kompatibilitas mundur untuk data URI Base64 lama di DB.
 */
class RaporMediaConfigService
{
    public function __construct(
        private readonly TandaTanganPdfService $ttdPdf,
    ) {}

    public function storePrivateImage(UploadedFile $file, string $subdir, ?int $tenantId, ?string $oldValue = null): string
    {
        $this->deletePrivateImage($oldValue);

        $safeSubdir = trim(preg_replace('/[^a-z0-9_\-\/]/i', '', $subdir) ?? '', '/');
        $baseDir = $tenantId !== null
            ? "private/identitas/tenant-{$tenantId}"
            : 'private/identitas';
        $targetDir = $safeSubdir !== '' ? "{$baseDir}/{$safeSubdir}" : $baseDir;

        return (string) $file->store($targetDir, 'local');
    }

    public function deletePrivateImage(?string $value): void
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, 'data:image/')) {
            return;
        }

        $normalized = str_replace('\\', '/', $value);
        if (! str_starts_with($normalized, 'private/identitas/') || str_contains($normalized, '..')) {
            return;
        }

        if (Storage::disk('local')->exists($normalized)) {
            Storage::disk('local')->delete($normalized);
        }
    }

    public function resolveImageDataUri(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (str_starts_with($value, 'data:image/')) {
            return $value;
        }

        return $this->ttdPdf->toDataUri($value);
    }

    /**
     * @return array<int|string, string>
     */
    public function resolveTtdWaliMap(?SekolahSettings $sekolah): array
    {
        $pengaturan = is_array($sekolah?->pengaturan) ? $sekolah->pengaturan : [];
        $rawMap = is_array($pengaturan['ttd_wali_kelas'] ?? null) ? $pengaturan['ttd_wali_kelas'] : [];

        $resolved = [];
        foreach ($rawMap as $guruId => $storedValue) {
            if (! is_string($storedValue)) {
                continue;
            }
            $uri = $this->resolveImageDataUri($storedValue);
            if ($uri !== null) {
                $resolved[(string) $guruId] = $uri;
            }
        }

        return $resolved;
    }

    /**
     * @return array<string, mixed>
     */
    public function ambilConfigRapor(?SekolahSettings $sekolah): array
    {
        $pengaturan = is_array($sekolah?->pengaturan) ? $sekolah->pengaturan : [];
        $saved = is_array($pengaturan['rapor'] ?? null) ? $pengaturan['rapor'] : [];

        $config = array_merge([
            'kementerian' => 'Kemendikdasmen',
            'ukuran_kertas' => 'A4',
            'margin_atas_cm' => 1.5,
            'kapitalisasi_nama' => 'asli',
            'format_desimal' => '0',
            'page_break_catatan' => false,
            'ttd_kepsek_data_uri' => null,
        ], $saved);

        // Prioritaskan berkas TTD Kepala Sekolah terpusat (disk local privat) dari Logo & TTD,
        // lalu path baru rapor.ttd_kepsek_path, lalu fallback data URI lama di DB.
        $rawKepsek = null;
        if (! empty($pengaturan['ttd_kepsek']) && is_string($pengaturan['ttd_kepsek'])) {
            $rawKepsek = $pengaturan['ttd_kepsek'];
        } elseif (! empty($saved['ttd_kepsek_path']) && is_string($saved['ttd_kepsek_path'])) {
            $rawKepsek = $saved['ttd_kepsek_path'];
        } elseif (! empty($saved['ttd_kepsek_data_uri']) && is_string($saved['ttd_kepsek_data_uri'])) {
            $rawKepsek = $saved['ttd_kepsek_data_uri'];
        }

        $config['ttd_kepsek_data_uri'] = $this->resolveImageDataUri($rawKepsek);

        return $config;
    }

    /**
     * @return array<string, mixed>
     */
    public function ambilTampilanRapor(?SekolahSettings $sekolah): array
    {
        $pengaturan = is_array($sekolah?->pengaturan) ? $sekolah->pengaturan : [];
        $saved = is_array($pengaturan['tampilan_rapor'] ?? null) ? $pengaturan['tampilan_rapor'] : [];

        $namaSekolah = ($sekolah !== null && $sekolah->nama_sekolah !== '')
            ? (string) $sekolah->nama_sekolah
            : (string) config('app.name', 'SEKOLAH DASAR');
        $alamatSekolah = $sekolah !== null ? trim((string) $sekolah->alamat) : '';
        $npsnSekolah = ($sekolah !== null && $sekolah->npsn !== null && $sekolah->npsn !== '')
            ? (string) $sekolah->npsn
            : '-';
        $teleponSekolah = ($sekolah !== null && $sekolah->telepon !== null && $sekolah->telepon !== '')
            ? ' • Telp: '.$sekolah->telepon
            : '';

        $defaultKopBaris = [
            1 => ['bold' => true, 'size' => 12, 'color' => '#000000', 'text' => 'PEMERINTAH KOTA / KABUPATEN'],
            2 => ['bold' => true, 'size' => 13, 'color' => '#000000', 'text' => 'DINAS PENDIDIKAN'],
            3 => ['bold' => true, 'size' => 16, 'color' => '#000000', 'text' => strtoupper($namaSekolah)],
            4 => ['bold' => false, 'size' => 11, 'color' => '#000000', 'text' => $alamatSekolah],
            5 => ['bold' => false, 'size' => 11, 'color' => '#000000', 'text' => 'NPSN: '.$npsnSekolah.$teleponSekolah],
            6 => ['bold' => false, 'size' => 11, 'color' => '#000000', 'text' => ''],
        ];

        $savedBaris = is_array($saved['kop_baris'] ?? null) ? $saved['kop_baris'] : [];
        $kopBaris = [];
        for ($i = 1; $i <= 6; $i++) {
            $kopBaris[$i] = array_merge($defaultKopBaris[$i], is_array($savedBaris[$i] ?? null) ? $savedBaris[$i] : []);
        }

        $ptsKolom = [];
        $savedPtsKolom = is_array($saved['pts_kolom_kelas'] ?? null) ? $saved['pts_kolom_kelas'] : [];
        for ($k = 1; $k <= 12; $k++) {
            $key = (string) $k;
            $ptsKolom[$key] = max(1, min(12, (int) ($savedPtsKolom[$key] ?? 5)));
        }

        $rawWatermark = null;
        if (! empty($saved['watermark_path']) && is_string($saved['watermark_path'])) {
            $rawWatermark = $saved['watermark_path'];
        } elseif (! empty($saved['watermark_data_uri']) && is_string($saved['watermark_data_uri'])) {
            $rawWatermark = $saved['watermark_data_uri'];
        }

        return [
            'terapkan_semester' => ! empty($saved) && (bool) ($saved['terapkan_semester'] ?? false),
            'terapkan_pts' => (bool) ($saved['terapkan_pts'] ?? false),
            'font_family' => (string) ($saved['font_family'] ?? 'Arial'),
            'size_judul_rapor' => (float) ($saved['size_judul_rapor'] ?? 18),
            'size_judul_tabel' => (float) ($saved['size_judul_tabel'] ?? 13),
            'size_isi_tabel' => (float) ($saved['size_isi_tabel'] ?? 12),
            'warna_template' => (string) ($saved['warna_template'] ?? 'default'),
            'warna_bg_header' => (string) ($saved['warna_bg_header'] ?? '#f0f0f0'),
            'warna_bg_cell' => (string) ($saved['warna_bg_cell'] ?? '#ffffff'),
            'table_opacity' => max(0, min(100, (int) ($saved['table_opacity'] ?? 0))),
            'warna_text_header' => (string) ($saved['warna_text_header'] ?? '#000000'),
            'warna_text_cell' => (string) ($saved['warna_text_cell'] ?? '#000000'),
            'warna_border' => (string) ($saved['warna_border'] ?? '#000000'),
            'show_watermark' => (bool) ($saved['show_watermark'] ?? false),
            'watermark_path' => is_string($saved['watermark_path'] ?? null) ? $saved['watermark_path'] : null,
            'watermark_data_uri' => $this->resolveImageDataUri($rawWatermark),
            'watermark_opacity' => max(0, min(100, (int) ($saved['watermark_opacity'] ?? 75))),
            'watermark_size' => max(10, min(150, (float) ($saved['watermark_size'] ?? 65))),
            'kop_preset' => (string) ($saved['kop_preset'] ?? 'set_1'),
            'kop_baris' => $kopBaris,
            'pts_kolom_kelas' => $ptsKolom,
            'pts_formatif_masuk' => (bool) ($saved['pts_formatif_masuk'] ?? false),
            'pts_ttd_kepsek' => array_key_exists('pts_ttd_kepsek', $saved) ? (bool) $saved['pts_ttd_kepsek'] : true,
            'pts_tabel_ekskul' => array_key_exists('pts_tabel_ekskul', $saved) ? (bool) $saved['pts_tabel_ekskul'] : true,
        ];
    }
}
