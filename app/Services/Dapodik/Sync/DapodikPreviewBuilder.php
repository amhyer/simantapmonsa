<?php

namespace App\Services\Dapodik\Sync;

use App\Models\DapodikConfig;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;

use function App\Services\Dapodik\normalize_string;

class DapodikPreviewBuilder
{
    public function buildDryRun(array $raw, Semester $semester, DapodikConfig $config, string $semesterId): array
    {
        $seenRombel = [];
        $seenNip = [];

        $rombelResult = $this->previewRombel($raw['rombongan_belajar'], $semester, $seenRombel);
        $gtkResult = $this->previewGtk($raw['gtk'], $seenNip);
        $siswaResult = $this->previewSiswa($raw['peserta_didik'], $semester);
        $archiveResult = $this->previewArchive(
            $siswaResult['existing_dapodik_ids'] ?? [],
            $gtkResult['existing_dapodik_ids'] ?? [],
            $config,
        );

        return [
            'mode' => 'dry-run',
            'semester_id' => $semesterId,
            'rombel' => $rombelResult['summary'],
            'gtk' => $gtkResult['summary'],
            'siswa' => $siswaResult['summary'],
            'archive' => $archiveResult,
            'errors' => array_merge(
                $rombelResult['errors'],
                $gtkResult['errors'],
                $siswaResult['errors'],
            ),
        ];
    }

    /**
     * @param  array<int|string, bool>  $seenRombel
     */
    private function previewRombel(array $rows, Semester $semester, array &$seenRombel): array
    {
        $result = [
            'summary' => ['baru' => 0, 'update' => 0, 'dilewati' => 0],
            'valid_ids' => [],
            'errors' => [],
        ];

        foreach ($rows as $row) {
            $dapodikId = $row['rombongan_belajar_id'] ?? null;
            $namaRombel = normalize_string($row['nama'] ?? $row['nama_rombel'] ?? null);

            if (! $dapodikId || ! $namaRombel) {
                $result['summary']['dilewati']++;

                continue;
            }

            if (isset($seenRombel[$dapodikId])) {
                $result['summary']['dilewati']++;

                continue;
            }
            $seenRombel[$dapodikId] = true;

            $existing = Rombel::where('semester_id', $semester->id)
                ->where(function ($query) use ($dapodikId, $namaRombel) {
                    $query->where('dapodik_id', $dapodikId)
                        ->orWhere('nama_rombel', $namaRombel);
                })
                ->first();

            if ($existing) {
                $result['summary']['update']++;
            } else {
                $result['summary']['baru']++;
            }

            $result['valid_ids'][] = $dapodikId;
        }

        return $result;
    }

    /**
     * @param  array<int|string, bool>  $seenNip
     */
    private function previewGtk(array $rows, array &$seenNip): array
    {
        $result = [
            'summary' => ['baru' => 0, 'update' => 0, 'dilewati' => 0],
            'guru_count' => 0,
            'tendik_count' => 0,
            'existing_ids' => [],
            'existing_dapodik_ids' => [],
            'errors' => [],
        ];

        foreach ($rows as $row) {
            $dapodikId = $row['ptk_id'] ?? null;
            $nuptk = normalize_string($row['nuptk'] ?? null);
            $nip = normalize_string($row['nip'] ?? null);
            $nik = normalize_string($row['nik'] ?? null);

            if (empty($nuptk) && empty($nip) && empty($nik) && empty($dapodikId)) {
                $result['summary']['dilewati']++;

                continue;
            }

            $effectiveNip = $nuptk ?? ($nip ?? ($nik ?? $dapodikId));
            if (isset($seenNip[$effectiveNip])) {
                $result['summary']['dilewati']++;

                continue;
            }
            $seenNip[$effectiveNip] = true;

            $nama = normalize_string($row['nama'] ?? null);
            if (! $nama) {
                $result['summary']['dilewati']++;

                continue;
            }

            // Determine if guru or tendik
            $jenisPtk = strtolower(trim($row['jenis_ptk_id'] ?? $row['jenis_ptk'] ?? ''));
            $isTendik = false;
            if (! empty($jenisPtk)) {
                if (in_array($jenisPtk, ['3', '4', 'tendik', 'tenaga kependidikan', 'tenaga'], true)) {
                    $isTendik = true;
                }
                if (str_contains($jenisPtk, 'tendik') || str_contains($jenisPtk, 'tenaga')) {
                    $isTendik = true;
                }
            }
            if ($isTendik) {
                $result['tendik_count']++;
            } else {
                $result['guru_count']++;
            }

            $existing = null;
            if ($dapodikId) {
                $existing = User::forSchool()->where('dapodik_id', $dapodikId)->first();
            }
            if (! $existing && $nip) {
                $existing = User::forSchool()->where('nama_pengguna', $nip)->first();
            }
            if (! $existing && $nuptk) {
                $existing = User::forSchool()->where('nama_pengguna', $nuptk)->first();
            }
            if (! $existing && $nik) {
                $existing = User::forSchool()->where('nama_pengguna', $nik)->first();
            }

            if ($existing) {
                $result['summary']['update']++;
                $result['existing_ids'][] = $existing->id;
            } else {
                $result['summary']['baru']++;
            }

            if ($dapodikId) {
                $result['existing_dapodik_ids'][] = $dapodikId;
            }
        }

        return $result;
    }

    private function previewSiswa(array $rows, Semester $semester): array
    {
        $result = [
            'summary' => ['baru' => 0, 'update' => 0, 'dilewati' => 0, 'error_rombel' => 0],
            'existing_ids' => [],
            'existing_dapodik_ids' => [],
            'errors' => [],
        ];

        foreach ($rows as $index => $row) {
            $dapodikId = $row['peserta_didik_id'] ?? null;
            $nisn = normalize_string($row['nisn'] ?? null);
            $nipd = normalize_string($row['nipd'] ?? $row['nis'] ?? null);

            if (empty($dapodikId) && empty($nisn) && empty($nipd)) {
                $result['summary']['dilewati']++;

                continue;
            }

            $rombelId = $row['rombongan_belajar_id'] ?? null;
            $namaRombel = normalize_string($row['nama_rombel'] ?? $row['rombel'] ?? $row['kelas'] ?? null);

            if (empty($rombelId) && empty($namaRombel)) {
                $result['summary']['error_rombel']++;
                $result['errors'][] = 'Siswa '.($row['nama'] ?? $dapodikId ?? 'baris '.($index + 1)).': rombel tidak valid';

                continue;
            }

            $existing = Siswa::where('semester_id', $semester->id)
                ->where(function ($query) use ($dapodikId, $nisn, $nipd) {
                    $hasCondition = false;
                    if (! empty($dapodikId)) {
                        $query->where('dapodik_id', $dapodikId);
                        $hasCondition = true;
                    }
                    if (! empty($nisn)) {
                        $hasCondition ? $query->orWhere('nisn', $nisn) : $query->where('nisn', $nisn);
                        $hasCondition = true;
                    }
                    if (! empty($nipd)) {
                        $hasCondition ? $query->orWhere('nis', $nipd) : $query->where('nis', $nipd);
                    }
                })
                ->first();

            if ($existing) {
                $result['summary']['update']++;
                $result['existing_ids'][] = $existing->id;
            } else {
                $result['summary']['baru']++;
            }

            if ($dapodikId) {
                $result['existing_dapodik_ids'][] = $dapodikId;
            }
        }

        return $result;
    }

    private function previewArchive(
        array $siswaExistingDapodikIds,
        array $gtkExistingDapodikIds,
        DapodikConfig $config,
    ): array {
        if (! $config->archive_unlisted) {
            return ['enabled' => false, 'siswa_to_archive' => 0, 'gtk_to_archive' => 0];
        }

        $siswaDapodikIdSet = array_flip($siswaExistingDapodikIds);
        $gtkDapodikIdSet = array_flip($gtkExistingDapodikIds);

        $siswaToArchive = Siswa::where('aktif', true)
            ->whereNotNull('dapodik_id')
            ->whereNull('archived_at')
            ->pluck('dapodik_id')
            ->filter()
            ->filter(fn ($id) => ! isset($siswaDapodikIdSet[$id]))
            ->count();

        $gtkToArchive = User::forSchool()->where('aktif', true)
            ->whereNotNull('dapodik_id')
            ->whereNull('archived_at')
            ->where(function ($q) {
                $q->whereNotNull('nama_pengguna')
                    ->where('nama_pengguna', '!=', '');
            })
            ->pluck('dapodik_id')
            ->filter()
            ->filter(fn ($id) => ! isset($gtkDapodikIdSet[$id]))
            ->count();

        return [
            'enabled' => true,
            'siswa_to_archive' => $siswaToArchive,
            'gtk_to_archive' => $gtkToArchive,
        ];
    }
}
