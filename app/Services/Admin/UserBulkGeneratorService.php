<?php

namespace App\Services\Admin;

use App\Models\PengaturanGuru;
use App\Models\Ptk;
use App\Models\Siswa;
use App\Models\User;
use App\Services\AktivitasService;
use App\Services\SemesterAktifService;
use App\Support\InitialPassword;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserBulkGeneratorService
{
    public function __construct(
        private readonly InitialPasswordExportService $exportService,
    ) {}

    /**
     * @param  array<string, mixed>  $takenLowercaseKeys
     */
    public function resolveUniqueUsername(string $base, array $takenLowercaseKeys): string
    {
        $candidate = $base;
        $counter = 1;
        while (isset($takenLowercaseKeys[strtolower($candidate)])) {
            $candidate = $base.'.'.$counter;
            $counter++;
        }

        return $candidate;
    }

    /**
     * Email sintetis unik pada domain platform terkonfigurasi
     * (`SIMANTAP_PLATFORM_EMAIL_DOMAIN`). Mengembalikan null bila domain
     * belum diatur — akun baru dibiarkan tanpa email fiktif.
     *
     * @param  array<string, mixed>  $takenLowercaseKeys
     */
    public function resolveUniqueEmail(string $username, array $takenLowercaseKeys): ?string
    {
        $domain = function_exists('platformEmailDomain') ? platformEmailDomain() : null;
        if ($domain === null || $domain === '') {
            return null;
        }

        $candidate = strtolower($username).'@'.$domain;
        $counter = 1;
        while (isset($takenLowercaseKeys[strtolower($candidate)])) {
            $candidate = strtolower($username).'.'.$counter.'@'.$domain;
            $counter++;
        }

        return $candidate;
    }

    public function resolvePtkRole(Ptk $ptk): string
    {
        if ($ptk->isKepsek()) {
            return 'kepsek';
        }

        if (! $ptk->isGuru() && ! empty($ptk->jenis_ptk)) {
            $jenisLower = strtolower((string) $ptk->jenis_ptk);
            if (
                str_contains($jenisLower, 'tendik')
                || str_contains($jenisLower, 'tenaga')
                || $ptk->isKebersihan()
                || $ptk->isSecurity()
            ) {
                return 'tendik';
            }
        }

        return 'guru';
    }

    public function formatPtkDisplayName(Ptk $ptk): string
    {
        return trim(
            ($ptk->gelar_depan ? $ptk->gelar_depan.' ' : '')
            .$ptk->nama
            .($ptk->gelar_belakang ? ', '.$ptk->gelar_belakang : '')
        ) ?: (string) $ptk->nama;
    }

    /**
     * Generate semua akun pengguna otomatis dari data PTK dan Siswa aktif.
     *
     * @return array{
     *     guru_dibuat: int,
     *     siswa_dibuat: int,
     *     dipulihkan: int,
     *     ditautkan: int,
     *     ekspor_url: ?string,
     *     peringatan_sandi: ?string,
     *     message: string
     * }
     */
    public function generate(?int $tenantId, ?int $actorUserId): array
    {
        $guruDibuat = 0;
        $siswaDibuat = 0;
        $dipulihkan = 0;
        $ditautkan = 0;
        $terbatasBatas = false;
        $batasMassal = max(1, (int) config('simantap.reset_massal_max', 100));
        $generatedCredentials = [];

        $semesterAktif = app(SemesterAktifService::class)->current();
        $namaSemesterDefault = $semesterAktif?->nama_semester ? ucfirst($semesterAktif->nama_semester) : 'Ganjil';
        $tahunAjaranDefault = $semesterAktif?->tahun_ajaran ?? (date('Y').'/'.(date('Y') + 1));
        $kkmDefault = function_exists('getKKM') ? getKKM() : 75;

        // 1. Muat hanya akun milik tenant ini dengan kolom minimal (bebas OOM lintas-tenant)
        //    dan hitung seluruh bcrypt Hash::make() DI LUAR DB::transaction() agar tidak menahan lock DB.
        $tenantUsers = User::withTrashed()
            ->when(
                $tenantId !== null,
                fn ($q) => $q->where('tenant_id', $tenantId),
                fn ($q) => $q->whereNull('tenant_id')
            )
            ->select([
                'id', 'tenant_id', 'nama_lengkap', 'nama_pengguna', 'peran',
                'dapodik_id', 'nip', 'terhubung_dengan', 'kelas_mata_pelajaran',
                'aktif', 'archived_at', 'deleted_at',
            ])
            ->get();

        $usedUsernames = [];
        $schoolByUsername = [];
        $schoolByDapodik = [];
        $schoolByNip = [];
        $schoolBySiswaId = [];

        foreach ($tenantUsers as $u) {
            $uNameKey = strtolower(trim((string) $u->nama_pengguna));
            if ($uNameKey !== '') {
                $usedUsernames[$uNameKey] = true;
                $schoolByUsername[$uNameKey] = $u;
            }
            if (! empty($u->dapodik_id)) {
                $schoolByDapodik[(string) $u->dapodik_id] = $u;
            }
            if (! empty($u->nip)) {
                $schoolByNip[strtolower(trim((string) $u->nip))] = $u;
            }
            if ($u->peran === 'siswa' && is_array($u->terhubung_dengan)) {
                foreach ($u->terhubung_dengan as $sid) {
                    $schoolBySiswaId[(int) $sid] = $u;
                }
            }
        }

        $ptkUpdates = [];
        $ptkCreations = [];
        $claimedPtksUserIds = [];
        $ptkRows = Ptk::orderBy('id')->get();

        foreach ($ptkRows as $ptk) {
            $rawCandidate = trim((string) ($ptk->nip ?: ($ptk->nuptk ?: Str::slug($ptk->nama, ''))));
            if ($rawCandidate === '') {
                $rawCandidate = 'guru'.$ptk->id;
            }

            $existing = null;
            if (! empty($ptk->dapodik_id) && isset($schoolByDapodik[(string) $ptk->dapodik_id])) {
                $cand = $schoolByDapodik[(string) $ptk->dapodik_id];
                if (! isset($claimedPtksUserIds[$cand->id])) {
                    $existing = $cand;
                }
            }
            if (! $existing && ! empty($ptk->nip) && isset($schoolByNip[strtolower(trim((string) $ptk->nip))])) {
                $cand = $schoolByNip[strtolower(trim((string) $ptk->nip))];
                if (! isset($claimedPtksUserIds[$cand->id])) {
                    $existing = $cand;
                }
            }
            if (! $existing) {
                $probe = strtolower($rawCandidate);
                $probeIdx = 0;
                while (isset($schoolByUsername[$probe])) {
                    $cand = $schoolByUsername[$probe];
                    if (! isset($claimedPtksUserIds[$cand->id])) {
                        $existing = $cand;
                        break;
                    }
                    $probeIdx++;
                    $probe = strtolower($rawCandidate).'.'.$probeIdx;
                }
            }

            $namaLengkap = $this->formatPtkDisplayName($ptk);
            $peran = $this->resolvePtkRole($ptk);

            if ($existing) {
                $claimedPtksUserIds[$existing->id] = true;
                $syncPayload = [];
                $needsRestore = $existing->trashed();
                if ($needsRestore) {
                    $syncPayload['aktif'] = true;
                    $syncPayload['archived_at'] = null;
                    $dipulihkan++;
                    $guruDibuat++;
                }
                if ($existing->nama_lengkap !== $namaLengkap && $namaLengkap !== '') {
                    $syncPayload['nama_lengkap'] = $namaLengkap;
                }
                if ($existing->peran !== $peran && in_array($existing->peran, ['guru', 'tendik', 'kepsek'], true)) {
                    $syncPayload['peran'] = $peran;
                }
                if (! empty($ptk->nip) && $existing->nip !== $ptk->nip) {
                    $syncPayload['nip'] = $ptk->nip;
                }
                if (! empty($ptk->dapodik_id) && $existing->dapodik_id !== $ptk->dapodik_id) {
                    $syncPayload['dapodik_id'] = $ptk->dapodik_id;
                }

                $ptkUpdates[] = [
                    'user' => $existing,
                    'restore' => $needsRestore,
                    'payload' => $syncPayload,
                    'ensure_pengaturan' => ($syncPayload['peran'] ?? $existing->peran) === 'guru',
                    'nama_guru' => $syncPayload['nama_lengkap'] ?? $existing->nama_lengkap,
                ];

                continue;
            }

            if (count($generatedCredentials) >= $batasMassal) {
                $terbatasBatas = true;
                break;
            }

            $username = $this->resolveUniqueUsername($rawCandidate, $usedUsernames);
            $plainPassword = InitialPassword::generate();
            $hashedPassword = Hash::make($plainPassword);

            $ptkCreations[] = [
                'payload' => [
                    'uuid' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'nama_lengkap' => $namaLengkap,
                    'nama_pengguna' => $username,
                    'email' => null,
                    'kata_sandi' => $hashedPassword,
                    'peran' => $peran,
                    'aktif' => true,
                    'force_password_change' => true,
                    'sandi_awal_diterbitkan_at' => now(),
                    'dapodik_id' => $ptk->dapodik_id,
                    'nip' => $ptk->nip,
                ],
                'is_guru' => $peran === 'guru',
            ];

            $generatedCredentials[] = [
                'nama' => $namaLengkap,
                'kelas' => $ptk->jabatan ?? '-',
                'username' => $username,
                'password' => $plainPassword,
            ];

            $usedUsernames[strtolower($username)] = true;
            $guruDibuat++;
        }

        // 2. Rencanakan pembuatan & pemulihan akun Siswa (hash dihitung di luar transaksi)
        $siswaUpdates = [];
        $siswaCreations = [];
        $siswaRows = Siswa::where(function ($q) {
            $q->where('aktif', true)->orWhereNull('aktif');
        })->orderBy('nama_peserta_didik')->get();

        foreach ($siswaRows as $s) {
            $rawNisn = trim((string) $s->nisn);
            $rawNis = trim((string) $s->nis);
            $rawCandidate = $rawNisn !== '' ? $rawNisn : ($rawNis !== '' ? $rawNis : 'siswa'.$s->id);

            $existing = $schoolBySiswaId[(int) $s->id] ?? null;
            if (! $existing && ! empty($s->dapodik_id) && isset($schoolByDapodik[(string) $s->dapodik_id])) {
                $existing = $schoolByDapodik[(string) $s->dapodik_id];
            }
            if (! $existing && $rawNisn !== '' && isset($schoolByUsername[strtolower($rawNisn)])) {
                $existing = $schoolByUsername[strtolower($rawNisn)];
            }
            if (! $existing && $rawNis !== '' && isset($schoolByUsername[strtolower($rawNis)])) {
                $existing = $schoolByUsername[strtolower($rawNis)];
            }
            if (! $existing && $rawNis !== '' && isset($schoolByUsername[strtolower('siswa'.$rawNis)])) {
                $existing = $schoolByUsername[strtolower('siswa'.$rawNis)];
            }

            if ($existing) {
                $terhubung = array_values(array_unique(array_merge(
                    array_map('intval', (array) ($existing->terhubung_dengan ?? [])),
                    [(int) $s->id]
                )));
                $updatePayload = [];
                $needsRestore = $existing->trashed();

                if ($needsRestore) {
                    $updatePayload['aktif'] = true;
                    $updatePayload['archived_at'] = null;
                    $dipulihkan++;
                    $siswaDibuat++;
                }
                if (! in_array((int) $s->id, array_map('intval', (array) ($existing->terhubung_dengan ?? [])), true)) {
                    $updatePayload['terhubung_dengan'] = $terhubung;
                    $ditautkan++;
                }
                if (empty($existing->kelas_mata_pelajaran) && ! empty($s->kelas)) {
                    $updatePayload['kelas_mata_pelajaran'] = $s->kelas;
                }
                if ($needsRestore || $updatePayload !== []) {
                    $siswaUpdates[] = [
                        'user' => $existing,
                        'restore' => $needsRestore,
                        'payload' => $updatePayload,
                    ];
                }
                $schoolBySiswaId[(int) $s->id] = $existing;

                continue;
            }

            if (count($generatedCredentials) >= $batasMassal) {
                $terbatasBatas = true;
                break;
            }

            $username = $this->resolveUniqueUsername($rawCandidate, $usedUsernames);
            $plainPassword = InitialPassword::generate();
            $hashedPassword = Hash::make($plainPassword);

            $siswaCreations[] = [
                'uuid' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'nama_lengkap' => $s->nama_peserta_didik,
                'nama_pengguna' => $username,
                'email' => null,
                'kata_sandi' => $hashedPassword,
                'peran' => 'siswa',
                'terhubung_dengan' => [(int) $s->id],
                'kelas_mata_pelajaran' => $s->kelas,
                'aktif' => true,
                'force_password_change' => InitialPassword::shouldForceChangeSiswa(),
                'sandi_awal_diterbitkan_at' => now(),
                'dapodik_id' => $s->dapodik_id,
            ];

            $generatedCredentials[] = [
                'nama' => $s->nama_peserta_didik,
                'kelas' => $s->kelas ?? '-',
                'username' => $username,
                'password' => $plainPassword,
            ];

            $usedUsernames[strtolower($username)] = true;
            $siswaDibuat++;
        }

        // 3. Eksekusi seluruh penulisan DB dalam transaksi singkat (tanpa bcrypt di dalam lock).
        $kkmGuruIdsToFlush = [];

        DB::transaction(function () use (
            $ptkUpdates,
            $ptkCreations,
            $siswaUpdates,
            $siswaCreations,
            $kkmDefault,
            $namaSemesterDefault,
            $tahunAjaranDefault,
            &$kkmGuruIdsToFlush
        ): void {
            $nowStr = now()->toDateTimeString();
            $pengaturanGuruRows = [];

            foreach ($ptkUpdates as $item) {
                $existing = $item['user'];
                if ($item['restore']) {
                    $existing->restore();
                }
                if ($item['payload'] !== []) {
                    $existing->update($item['payload']);
                }
                if ($item['ensure_pengaturan']) {
                    $pengaturanGuruRows[(int) $existing->id] = [
                        'guru_id' => (int) $existing->id,
                        'nama_guru' => $item['nama_guru'],
                        'kkm' => $kkmDefault,
                        'semester' => $namaSemesterDefault,
                        'tahun_pelajaran' => $tahunAjaranDefault,
                        'pembaruan' => $nowStr,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }
            }

            if ($ptkCreations !== []) {
                $ptkInsertRows = [];
                $ptkGuruMetaByUuid = [];
                foreach ($ptkCreations as $item) {
                    $payload = $item['payload'];
                    $uuid = (string) $payload['uuid'];
                    $ptkInsertRows[] = [
                        'uuid' => $uuid,
                        'tenant_id' => $payload['tenant_id'],
                        'tenant_owned' => $payload['tenant_id'] !== null,
                        'nama_lengkap' => $payload['nama_lengkap'],
                        'nama_pengguna' => $payload['nama_pengguna'],
                        'email' => $payload['email'],
                        'kata_sandi' => $payload['kata_sandi'],
                        'peran' => $payload['peran'],
                        'aktif' => (bool) $payload['aktif'],
                        'force_password_change' => (bool) $payload['force_password_change'],
                        'sandi_awal_diterbitkan_at' => $nowStr,
                        'dapodik_id' => $payload['dapodik_id'],
                        'nip' => $payload['nip'],
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                    if ($item['is_guru']) {
                        $ptkGuruMetaByUuid[$uuid] = (string) $payload['nama_lengkap'];
                    }
                }

                foreach (array_chunk($ptkInsertRows, 200) as $chunk) {
                    User::insert($chunk);
                }

                if ($ptkGuruMetaByUuid !== []) {
                    $createdIdsByUuid = User::whereIn('uuid', array_keys($ptkGuruMetaByUuid))
                        ->pluck('id', 'uuid');

                    foreach ($ptkGuruMetaByUuid as $uuid => $namaGuru) {
                        $guruId = $createdIdsByUuid->get($uuid);
                        if ($guruId === null) {
                            continue;
                        }
                        $pengaturanGuruRows[(int) $guruId] = [
                            'guru_id' => (int) $guruId,
                            'nama_guru' => $namaGuru,
                            'kkm' => $kkmDefault,
                            'semester' => $namaSemesterDefault,
                            'tahun_pelajaran' => $tahunAjaranDefault,
                            'pembaruan' => $nowStr,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                    }
                }
            }

            if ($pengaturanGuruRows !== []) {
                foreach (array_chunk(array_values($pengaturanGuruRows), 200) as $chunk) {
                    PengaturanGuru::insertOrIgnore($chunk);
                }
                $kkmGuruIdsToFlush = array_keys($pengaturanGuruRows);
            }

            foreach ($siswaUpdates as $item) {
                $existing = $item['user'];
                if ($item['restore']) {
                    $existing->restore();
                }
                if ($item['payload'] !== []) {
                    $existing->update($item['payload']);
                }
            }

            if ($siswaCreations !== []) {
                $siswaInsertRows = [];
                foreach ($siswaCreations as $payload) {
                    $siswaInsertRows[] = [
                        'uuid' => (string) $payload['uuid'],
                        'tenant_id' => $payload['tenant_id'],
                        'tenant_owned' => $payload['tenant_id'] !== null,
                        'nama_lengkap' => $payload['nama_lengkap'],
                        'nama_pengguna' => $payload['nama_pengguna'],
                        'email' => $payload['email'],
                        'kata_sandi' => $payload['kata_sandi'],
                        'peran' => $payload['peran'],
                        'terhubung_dengan' => json_encode($payload['terhubung_dengan'], JSON_THROW_ON_ERROR),
                        'kelas_mata_pelajaran' => $payload['kelas_mata_pelajaran'],
                        'aktif' => (bool) $payload['aktif'],
                        'force_password_change' => (bool) $payload['force_password_change'],
                        'sandi_awal_diterbitkan_at' => $nowStr,
                        'dapodik_id' => $payload['dapodik_id'],
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }

                foreach (array_chunk($siswaInsertRows, 200) as $chunk) {
                    User::insert($chunk);
                }
            }
        });

        // Karena PengaturanGuru::insertOrIgnore() melewati event Eloquent saved(),
        // bust cache KKM secara eksplisit agar konsisten dengan PengaturanGuru::booted().
        if ($kkmGuruIdsToFlush !== []) {
            foreach ($kkmGuruIdsToFlush as $guruId) {
                if (function_exists('forgetKKMCache')) {
                    forgetKKMCache((int) $guruId, $tenantId);
                } else {
                    Cache::forget('kkm-guru-'.$guruId);
                    Cache::forget('kkm-global');
                }
            }
        }

        AktivitasService::tambah(
            'Generate Semua Pengguna',
            "Generate otomatis selesai: {$guruDibuat} akun Guru/PTK dan {$siswaDibuat} akun Siswa dibuat (dipulihkan: {$dipulihkan}, ditautkan: {$ditautkan}).",
            'users'
        );

        $detailTambahan = [];
        if ($dipulihkan > 0) {
            $detailTambahan[] = "{$dipulihkan} akun dipulihkan";
        }
        if ($ditautkan > 0) {
            $detailTambahan[] = "{$ditautkan} akun siswa ditautkan ulang";
        }
        $infoExtra = $detailTambahan ? ' ('.implode(', ', $detailTambahan).')' : '';

        if ($guruDibuat === 0 && $siswaDibuat === 0 && $ditautkan === 0) {
            $pesan = 'Semua Guru (PTK) dan Siswa aktif di database sudah memiliki akun pengguna.';
        } else {
            $pesan = "Generate Semua Pengguna berhasil: {$guruDibuat} akun Guru/PTK dan {$siswaDibuat} akun Siswa baru dibuat{$infoExtra}.";
            if ($terbatasBatas) {
                $pesan .= " Dibatasi {$batasMassal} akun per permintaan agar tidak timeout — klik lagi untuk melanjutkan sisa akun.";
            }
        }

        $eksporUrl = $generatedCredentials !== []
            ? $this->exportService->store((int) $actorUserId, $tenantId, $generatedCredentials)
            : null;

        return [
            'guru_dibuat' => $guruDibuat,
            'siswa_dibuat' => $siswaDibuat,
            'dipulihkan' => $dipulihkan,
            'ditautkan' => $ditautkan,
            'ekspor_url' => $eksporUrl,
            'peringatan_sandi' => $eksporUrl ? 'Simpan dan bagikan dengan aman; password tidak dapat dilihat lagi.' : null,
            'message' => $pesan,
        ];
    }
}
