<?php

namespace App\Services\PembelajaranMendalam;

use App\Models\PembelajaranMendalam\SupervisiPm;
use App\Models\PembelajaranMendalam\VisitasiPengawas;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Collection;

class PengawasObservasiScopeService
{
    /**
     * Tentukan nama kecamatan sekolah dari SekolahSettings (kolom kecamatan atau alamat)
     * atau fallback ke kolom wilayah pada Tenant.
     */
    public function resolveKecamatan(?SekolahSettings $settings, ?Tenant $tenant = null): string
    {
        $kec = trim((string) ($settings !== null ? ($settings->kecamatan ?? '') : ''));
        if ($kec !== '') {
            return $kec;
        }

        $alamat = trim((string) ($settings !== null ? ($settings->alamat ?? '') : ''));
        if ($alamat !== '' && preg_match('/\bKec(?:amatan)?\.?\s+([^,\n;]+)/i', $alamat, $m) === 1) {
            $parsed = trim($m[1]);
            if ($parsed !== '') {
                return $parsed;
            }
        }

        $wilayah = trim((string) ($tenant !== null ? ($tenant->wilayah ?? '') : ''));
        if ($wilayah !== '') {
            return $wilayah;
        }

        return 'Belum Diisi';
    }

    /**
     * Daftar sekolah binaan beserta kecamatan dan nama kepala sekolah (tanpa data siswa).
     *
     * @param  array<int, int>  $allowedTenantIds
     * @return array{
     *     sekolah_list: Collection<int, array{id: int, nama_sekolah: string, npsn: string, kecamatan: string, kepala_sekolah: string}>,
     *     kecamatan_list: array<int, string>,
     *     kecamatan_map: array<int, string>
     * }
     */
    public function sekolahBinaanDenganKecamatan(array $allowedTenantIds, ?int $activeTenantId = null): array
    {
        if (empty($allowedTenantIds)) {
            $singleSettings = SekolahSettings::withoutGlobalScope(TenantScope::class)
                ->when($activeTenantId !== null, fn ($q) => $q->where('tenant_id', $activeTenantId), fn ($q) => $q->whereNull('tenant_id'))
                ->first(['id', 'tenant_id', 'nama_sekolah', 'kecamatan', 'alamat', 'kepala_sekolah', 'npsn']);

            $kec = $this->resolveKecamatan($singleSettings, null);
            $kecList = $singleSettings ? [$kec] : [];

            return [
                'sekolah_list' => collect(),
                'kecamatan_list' => $kecList,
                'kecamatan_map' => [],
            ];
        }

        $tenants = Tenant::query()
            ->whereIn('id', $allowedTenantIds)
            ->orderBy('nama_sekolah')
            ->get(['id', 'nama_sekolah', 'npsn', 'wilayah']);

        $settingsMap = SekolahSettings::withoutGlobalScope(TenantScope::class)
            ->whereIn('tenant_id', $allowedTenantIds)
            ->get(['id', 'tenant_id', 'nama_sekolah', 'kecamatan', 'alamat', 'kepala_sekolah', 'npsn'])
            ->keyBy('tenant_id');

        $kecamatanMap = [];
        $sekolahList = $tenants->map(function (Tenant $tenant) use ($settingsMap, &$kecamatanMap): array {
            /** @var SekolahSettings|null $settings */
            $settings = $settingsMap->get($tenant->id);
            $kecamatan = $this->resolveKecamatan($settings, $tenant);
            $kecamatanMap[(int) $tenant->id] = $kecamatan;

            return [
                'id' => (int) $tenant->id,
                'nama_sekolah' => (string) ($tenant->nama_sekolah ?: ($settings !== null ? ($settings->nama_sekolah ?: 'Satuan Pendidikan') : 'Satuan Pendidikan')),
                'npsn' => (string) ($tenant->npsn ?: ($settings !== null ? ($settings->npsn ?? '') : '')),
                'kecamatan' => $kecamatan,
                'kepala_sekolah' => trim((string) ($settings !== null ? ($settings->kepala_sekolah ?? '') : '')),
            ];
        })->values();

        $kecamatanList = $sekolahList
            ->pluck('kecamatan')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'sekolah_list' => $sekolahList,
            'kecamatan_list' => $kecamatanList,
            'kecamatan_map' => $kecamatanMap,
        ];
    }

    /**
     * Daftar Kepala Sekolah sasaran observasi pada sekolah aktif.
     *
     * @return Collection<int, array{id: int|null, nama_lengkap: string, nip: string, jumlah_visitasi: int, terakhir_visitasi: string|null, has_account: bool}>
     */
    public function kepalaSekolahSasaran(?int $tenantId, ?SekolahSettings $sekolah, string $tahunAjaran, int $semester): Collection
    {
        $kepsekUsers = User::query()
            ->where('peran', 'kepsek')
            ->where('aktif', true)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->orderBy('nama_lengkap')
            ->get(['id', 'uuid', 'nama_lengkap', 'nip']);

        $kepsekIds = $kepsekUsers->pluck('id')->all();

        $visitasiByUser = empty($kepsekIds)
            ? collect()
            : VisitasiPengawas::withoutGlobalScope(TenantScope::class)
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semester)
                ->whereIn('guru_id', $kepsekIds)
                ->orderByDesc('tanggal_visitasi')
                ->get(['guru_id', 'tanggal_visitasi'])
                ->groupBy('guru_id');

        $items = [];
        foreach ($kepsekUsers as $u) {
            /** @var Collection<int, VisitasiPengawas> $visits */
            $visits = $visitasiByUser->get($u->id) ?? collect();
            $latest = $visits->first();
            $terakhirVisitasi = $latest instanceof VisitasiPengawas
                ? $latest->tanggal_visitasi->format('d/m/Y')
                : null;

            $items[] = $this->formatKepsekSasaran(
                (int) $u->id,
                (string) $u->nama_lengkap,
                (string) ($u->nip ?? ''),
                $visits->count(),
                $terakhirVisitasi,
                true,
            );
        }

        if ($items === []) {
            $namaKepsekSetting = trim((string) ($sekolah !== null ? ($sekolah->kepala_sekolah ?? '') : ''));
            if ($namaKepsekSetting !== '') {
                $items[] = $this->formatKepsekSasaran(null, $namaKepsekSetting, '', 0, null, false);
            }
        }

        return new Collection($items);
    }

    /**
     * @return array{id: int|null, nama_lengkap: string, nip: string, jumlah_visitasi: int, terakhir_visitasi: string|null, has_account: bool}
     */
    private function formatKepsekSasaran(
        ?int $id,
        string $namaLengkap,
        string $nip,
        int $jumlahVisitasi,
        ?string $terakhirVisitasi,
        bool $hasAccount,
    ): array {
        return [
            'id' => $id,
            'nama_lengkap' => $namaLengkap,
            'nip' => $nip,
            'jumlah_visitasi' => $jumlahVisitasi,
            'terakhir_visitasi' => $terakhirVisitasi,
            'has_account' => $hasAccount,
        ];
    }

    /**
     * Peta sasaran observasi (Kepala Sekolah + Guru terobservasi Kepsek + Guru lainnya)
     * untuk setiap sekolah binaan lintas kecamatan — digunakan di form E-Visitasi Pengawas.
     *
     * @param  array<int, int>  $allowedTenantIds
     * @return array<string, array{
     *     tenant_id: int|null,
     *     nama_sekolah: string,
     *     kecamatan: string,
     *     kepsek: array<int, array{id: int, nama: string, nip: string, sudah_divisitasi: bool}>,
     *     guru_terobservasi_kepsek: array<int, array{id: int, nama: string, mapel: string, status_kepsek: string, sudah_divisitasi: bool}>,
     *     guru_lainnya: array<int, array{id: int, nama: string, mapel: string, sudah_divisitasi: bool}>
     * }>
     */
    public function sasaranObservasiPerSekolah(array $allowedTenantIds, ?int $activeTenantId, string $tahunAjaran, int $semester): array
    {
        $scopeInfo = $this->sekolahBinaanDenganKecamatan($allowedTenantIds, $activeTenantId);
        $isMultiTenant = ! empty($allowedTenantIds);

        $users = User::query()
            ->whereIn('peran', ['kepsek', 'guru'])
            ->where('aktif', true)
            ->when(
                $isMultiTenant,
                fn ($q) => $q->whereIn('tenant_id', $allowedTenantIds),
                fn ($q) => $q->when($activeTenantId !== null, fn ($qq) => $qq->where('tenant_id', $activeTenantId))
            )
            ->orderBy('nama_lengkap')
            ->get(['id', 'tenant_id', 'peran', 'nama_lengkap', 'nip', 'kelas_mata_pelajaran']);

        $supervisiKepsek = SupervisiPm::withoutGlobalScope(TenantScope::class)
            ->when(
                $isMultiTenant,
                fn ($q) => $q->whereIn('tenant_id', $allowedTenantIds),
                fn ($q) => $q->when($activeTenantId !== null, fn ($qq) => $qq->where('tenant_id', $activeTenantId))
            )
            ->where('tahun_ajaran', $tahunAjaran)
            ->where('semester', $semester)
            ->whereIn('status', [SupervisiPm::STATUS_DISETUJUI, SupervisiPm::STATUS_REVISI])
            ->get(['guru_id', 'status'])
            ->keyBy('guru_id');

        $sudahDivisitasiIds = VisitasiPengawas::withoutGlobalScope(TenantScope::class)
            ->when(
                $isMultiTenant,
                fn ($q) => $q->whereIn('tenant_id', $allowedTenantIds),
                fn ($q) => $q->when($activeTenantId !== null, fn ($qq) => $qq->where('tenant_id', $activeTenantId))
            )
            ->where('tahun_ajaran', $tahunAjaran)
            ->where('semester', $semester)
            ->whereNotNull('guru_id')
            ->pluck('guru_id')
            ->map(fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $result = [];

        if ($isMultiTenant) {
            foreach ($scopeInfo['sekolah_list'] as $sb) {
                $key = (string) $sb['id'];
                $result[$key] = [
                    'tenant_id' => $sb['id'],
                    'nama_sekolah' => $sb['nama_sekolah'],
                    'kecamatan' => $sb['kecamatan'],
                    'kepsek' => [],
                    'guru_terobservasi_kepsek' => [],
                    'guru_lainnya' => [],
                ];
            }
        } else {
            $singleSettings = SekolahSettings::withoutGlobalScope(TenantScope::class)
                ->when($activeTenantId !== null, fn ($q) => $q->where('tenant_id', $activeTenantId), fn ($q) => $q->whereNull('tenant_id'))
                ->first(['nama_sekolah', 'kecamatan', 'alamat']);

            $result['single'] = [
                'tenant_id' => $activeTenantId,
                'nama_sekolah' => (string) ($singleSettings?->nama_sekolah ?: 'Satuan Pendidikan Binaan'),
                'kecamatan' => $this->resolveKecamatan($singleSettings, null),
                'kepsek' => [],
                'guru_terobservasi_kepsek' => [],
                'guru_lainnya' => [],
            ];
        }

        foreach ($users as $user) {
            $bucketKey = $isMultiTenant ? (string) ((int) $user->tenant_id) : 'single';
            if (! array_key_exists($bucketKey, $result)) {
                continue;
            }

            $visited = array_key_exists((int) $user->id, $sudahDivisitasiIds);

            if ($user->peran === 'kepsek') {
                $result[$bucketKey]['kepsek'][] = [
                    'id' => (int) $user->id,
                    'nama' => (string) $user->nama_lengkap,
                    'nip' => (string) ($user->nip ?? ''),
                    'sudah_divisitasi' => $visited,
                ];
            } else {
                /** @var SupervisiPm|null $sup */
                $sup = $supervisiKepsek->get($user->id);
                if ($sup !== null) {
                    $result[$bucketKey]['guru_terobservasi_kepsek'][] = [
                        'id' => (int) $user->id,
                        'nama' => (string) $user->nama_lengkap,
                        'mapel' => (string) ($user->kelas_mata_pelajaran ?? ''),
                        'status_kepsek' => SupervisiPm::STATUS_LABELS[$sup->status] ?? $sup->status,
                        'sudah_divisitasi' => $visited,
                    ];
                } else {
                    $result[$bucketKey]['guru_lainnya'][] = [
                        'id' => (int) $user->id,
                        'nama' => (string) $user->nama_lengkap,
                        'mapel' => (string) ($user->kelas_mata_pelajaran ?? ''),
                        'sudah_divisitasi' => $visited,
                    ];
                }
            }
        }

        return $result;
    }
}
