<?php

namespace App\Services\Backup;

use App\Models\MataPelajaran;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Support\SchemaTableCache;

class EraporXspSubjectImporter
{
    /**
     * @param  array<string, array{entry: string, meta: array<string, mixed>, rows: array<int, array<string, mixed>>}>  $tables
     * @param  array<string, int|string>  $stats
     * @return array{0: array<string, string>, 1: array<string, int>}
     */
    public function restore(array $tables, ?int $tenantId, array &$stats): array
    {
        $klpMapelRef = [];
        foreach ($tables['public.ref_klp_mapel']['rows'] ?? [] as $row) {
            $jns = strtoupper(trim((string) ($row['jns_klp'] ?? '')));
            $klpId = trim((string) ($row['klp_id'] ?? ''));
            if ($jns !== '' && $jns !== 'X') {
                if ($klpId !== '') {
                    $klpMapelRef[$klpId] = $jns;
                }
                $klpMapelRef[$jns] = $jns;
            }
        }

        $sklMapelMeta = [];
        foreach ($tables['public.tabel_map_mapelskl']['rows'] ?? [] as $row) {
            $kodeSkl = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            if ($kodeSkl === '') {
                continue;
            }
            $area = strtoupper(trim((string) ($row['area_kompetensi'] ?? '')));
            $sklMapelMeta[$kodeSkl] = [
                'kelompok' => $area !== '' ? $area : ($klpMapelRef[trim((string) ($row['klp_mpl'] ?? ''))] ?? 'A'),
                'urutan' => (int) ($row['urut_skl'] ?? 0),
                'nama' => trim((string) ($row['nm_lokal'] ?? '')),
            ];
        }

        $mapelHasMasukTranskrip = SchemaTableCache::hasColumn('mata_pelajaran', 'masuk_transkrip');
        $mapelCodeToName = [];
        $mapelCodeToModelId = [];
        foreach ($tables['public.tabel_mapel']['rows'] ?? [] as $row) {
            $kode = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            $nama = trim((string) ($row['nm_lokal'] ?? $row['nm_mapel'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $rawKlp = strtoupper(trim((string) ($row['kelompok'] ?? '')));
            $kelompok = $sklMapelMeta[$kode]['kelompok']
                ?? ($klpMapelRef[$rawKlp] ?? ($rawKlp === 'L' ? 'B' : ($rawKlp !== '' ? $rawKlp : 'A')));
            $urutan = (int) ($row['urut_rapor'] ?? 0) ?: ($sklMapelMeta[$kode]['urutan'] ?? 0);

            $mapelData = [
                'kode' => $kode ?: null,
                'jenjang' => 'SD',
                'kelompok' => mb_substr($kelompok, 0, 20),
                'urutan' => $urutan,
                'aktif' => true,
            ];
            if ($mapelHasMasukTranskrip) {
                $mapelData['masuk_transkrip'] = isset($sklMapelMeta[$kode]);
            }

            $mapel = MataPelajaran::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                ['tenant_id' => $tenantId, 'nama' => $nama],
                $mapelData
            );
            if ($kode !== '') {
                $mapelCodeToName[$kode] = $nama;
                $mapelCodeToModelId[$kode] = $mapel->id;
            }
            $stats['mata_pelajaran'] = (int) ($stats['mata_pelajaran'] ?? 0) + 1;
        }

        foreach ($sklMapelMeta as $kodeSkl => $meta) {
            if (isset($mapelCodeToModelId[$kodeSkl]) || $meta['nama'] === '') {
                continue;
            }
            $mapelData = [
                'kode' => $kodeSkl,
                'jenjang' => 'SD',
                'kelompok' => mb_substr($meta['kelompok'], 0, 20),
                'urutan' => $meta['urutan'],
                'aktif' => true,
            ];
            if ($mapelHasMasukTranskrip) {
                $mapelData['masuk_transkrip'] = true;
            }
            $mapel = MataPelajaran::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                ['tenant_id' => $tenantId, 'nama' => $meta['nama']],
                $mapelData
            );
            $mapelCodeToName[$kodeSkl] = $meta['nama'];
            $mapelCodeToModelId[$kodeSkl] = $mapel->id;
        }

        foreach ($tables['public.ref_mapeldapo']['rows'] ?? [] as $row) {
            $kode = trim((string) ($row['mata_pelajaran_id'] ?? ''));
            $nama = trim((string) ($row['nm_mapel'] ?? ''));
            if ($kode !== '' && $nama !== '' && ! isset($mapelCodeToName[$kode])) {
                $mapelCodeToName[$kode] = $nama;
            }
        }

        return [$mapelCodeToName, $mapelCodeToModelId];
    }
}
