<?php

namespace App\Services\Backup;

use App\Models\Aktivitas;
use App\Models\JadwalPelajaran;
use App\Models\MataPelajaran;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Modules\Tenant\Support\TenantMode;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\NilaiErapotAuditService;
use App\Services\SemesterAktifService;
use App\Services\Tenant\TenantQuotaService;
use App\Support\InitialPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Dekripsi, Restore, dan Backup arsip `.xsp` (format resmi e-Rapor SD Kemendikdasmen).
 */
class EraporXspBackupService
{
    /** Kunci AES-256-CTR standar aplikasi e-Rapor SD 2025 (32 byte, hex). */
    public const DEFAULT_KEY_HEX = '7f96ecb632c1003f594c0a86219bf6b72dea7dad862b1de63775cbc08d1dc63f';

    private readonly EraporXspArchive $archive;

    private readonly EraporXspRecordsImporter $recordsImporter;

    public function __construct(
        ?EraporXspArchive $archive = null,
        ?EraporXspRecordsImporter $recordsImporter = null,
    ) {
        $this->archive = $archive ?? new EraporXspArchive;
        $this->recordsImporter = $recordsImporter ?? new EraporXspRecordsImporter;
    }

    public function keyBinary(?string $customKeyHex = null): string
    {
        return $this->archive->keyBinary($customKeyHex);
    }

    public function decryptEntry(string $base64Content, ?string $keyBin = null): string
    {
        return $this->archive->decryptEntry($base64Content, $keyBin);
    }

    public function encryptEntry(string $plainJson, ?string $keyBin = null): string
    {
        return $this->archive->encryptEntry($plainJson, $keyBin);
    }

    /**
     * @return array<string, array{entry: string, meta: array<string, mixed>, rows: array<int, array<string, mixed>>}>
     */
    public function extractTablesFromXsp(string $xspFilePath, ?string $keyBin = null): array
    {
        return $this->archive->extractTablesFromXsp($xspFilePath, $keyBin);
    }

    public function exportToXsp(?int $tenantId = null, ?string $outputPath = null): string
    {
        return $this->archive->exportToXsp($tenantId, $outputPath);
    }

    private function bersihkanKode(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || preg_match('/^[-.\/\s]+$/', $value) === 1) {
            return null;
        }

        return $value;
    }

    /**
     * Pulihkan data dari arsip `.xsp` e-Rapor ke database SIMANTAP untuk sekolah (tenant) aktif.
     *
     * @return array<string, int|string>
     */
    public function restoreFromXsp(string $xspFilePath, ?int $tenantId = null): array
    {
        $tables = $this->extractTablesFromXsp($xspFilePath);

        $tenantId = $tenantId ?? auth()->user()?->tenant_id ?? TenantContext::id();
        $sekolahRows = $tables['public.tabel_sekolah']['rows'] ?? [];
        $sekolahRow = $sekolahRows[0] ?? [];
        $npsn = trim((string) ($sekolahRow['npsn'] ?? ''));

        if ($tenantId === null && TenantMode::isMultiSchool()) {
            throw new \RuntimeException('Restore .xsp membutuhkan sekolah tujuan yang aktif; konteks sekolah kosong pada mode multi-sekolah.');
        }

        if ($tenantId !== null) {
            $tenant = Tenant::query()->find($tenantId);
            if (! $tenant || ! $tenant->aktif) {
                throw new \RuntimeException("Sekolah tujuan #{$tenantId} tidak ditemukan atau tidak aktif.");
            }

            $tenantNpsn = trim((string) $tenant->npsn);
            if ($tenantNpsn === '' || $npsn === '' || $tenantNpsn !== $npsn) {
                throw new \RuntimeException(sprintf(
                    'NPSN arsip .xsp (%s) tidak cocok dengan NPSN sekolah tujuan (%s). Restore dibatalkan.',
                    $npsn !== '' ? $npsn : '-',
                    $tenantNpsn !== '' ? $tenantNpsn : '-'
                ));
            }
        }

        return TenantContext::run($tenantId, function () use ($tables, $sekolahRow, $tenantId, $npsn): array {
            $stats = [
                'npsn' => $npsn ?: '-',
                'nama_sekolah' => trim((string) ($sekolahRow['nama'] ?? '-')),
                'semesters' => 0,
                'ptk' => 0,
                'rombel' => 0,
                'mata_pelajaran' => 0,
                'siswa' => 0,
                'jadwal_pelajaran' => 0,
                'capaian_pembelajaran' => 0,
                'nilai_erapor' => 0,
                'transkrip_nilai' => 0,
                'ekstrakurikuler' => 0,
                'siswa_ekstrakurikuler' => 0,
                'kehadiran' => 0,
                'kenaikan_kelas' => 0,
                'catatan' => 0,
                'tanggal_rapor' => 0,
                'tema_kokurikuler' => 0,
                'kegiatan_kokurikuler' => 0,
                'kelompok_kokurikuler' => 0,
                'anggota_kelompok' => 0,
                'kokurikuler_deskripsi' => 0,
                'p5_projek' => 0,
                'p5_penilaian' => 0,
            ];

            $defaultPasswordHash = Hash::make(InitialPassword::generate());

            $activeSemModel = null;

            DB::transaction(function () use ($tables, $sekolahRow, $tenantId, $defaultPasswordHash, &$stats, &$activeSemModel): void {
                NilaiErapotAuditService::tanpaAudit(function () use ($tables, $sekolahRow, $tenantId, $defaultPasswordHash, &$stats, &$activeSemModel): void {
                    // 1. Semester (`public.semester`)
                    $semesterMetaMap = [];
                    $semesterModelMap = [];
                    $explicitActiveCode = null;
                    $latestSemesterCode = null;

                    foreach ($tables['public.semester']['rows'] ?? [] as $row) {
                        $code = trim((string) ($row['semester_id'] ?? ''));
                        if ($code === '') {
                            continue;
                        }
                        $thAjar = trim((string) ($row['tahun_ajaran_id'] ?? substr($code, 0, 4)));
                        $tahunAjaran = strlen($thAjar) === 4 ? ($thAjar.'/'.((int) $thAjar + 1)) : $thAjar;
                        $smtNum = trim((string) ($row['semester'] ?? substr($code, -1)));
                        $namaSmt = ($smtNum === '2' || stripos((string) ($row['nama_semester'] ?? ''), 'genap') !== false) ? 'Genap' : 'Ganjil';

                        $sem = Semester::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                            ['tenant_id' => $tenantId, 'semester_id' => $code],
                            ['tahun_ajaran' => $tahunAjaran, 'nama_semester' => strtolower($namaSmt)]
                        );

                        $semesterMetaMap[$code] = [
                            'id' => $sem->id,
                            'tahun_ajaran' => $tahunAjaran,
                            'nama_semester' => $namaSmt,
                        ];
                        $semesterModelMap[$code] = $sem;
                        if ((string) ($row['periode_aktif'] ?? '') === '1') {
                            $explicitActiveCode = $code;
                        }
                        if ($latestSemesterCode === null || $code > $latestSemesterCode) {
                            $latestSemesterCode = $code;
                        }
                        $stats['semesters']++;
                    }

                    $activeSemesterCode = $explicitActiveCode ?? $latestSemesterCode;

                    $resolveSemesterMeta = function (string $code) use (&$semesterMetaMap, $tenantId): array {
                        $code = trim($code);
                        if ($code !== '' && isset($semesterMetaMap[$code])) {
                            return $semesterMetaMap[$code];
                        }
                        $yr = (int) substr($code ?: date('Y'), 0, 4);
                        if ($yr < 2000) {
                            $yr = (int) date('Y');
                        }
                        $ta = $yr.'/'.($yr + 1);
                        $nm = substr($code, -1) === '2' ? 'Genap' : 'Ganjil';
                        $effCode = $code !== '' ? $code : ($yr.'1');

                        $sem = Semester::withoutGlobalScope(TenantScope::class)->firstOrCreate(
                            ['tenant_id' => $tenantId, 'semester_id' => $effCode],
                            ['tahun_ajaran' => $ta, 'nama_semester' => strtolower($nm)]
                        );
                        $semesterMetaMap[$effCode] = [
                            'id' => $sem->id,
                            'tahun_ajaran' => $ta,
                            'nama_semester' => $nm,
                        ];

                        return $semesterMetaMap[$effCode];
                    };

                    $activeSemMeta = $resolveSemesterMeta((string) ($activeSemesterCode ?? '20252'));
                    $activeSemModel = $semesterModelMap[(string) ($activeSemesterCode ?? '')]
                        ?? Semester::withoutGlobalScope(TenantScope::class)->find($activeSemMeta['id']);

                    // 2. Sekolah (`public.tabel_sekolah`)
                    if (! empty($sekolahRow['nama'])) {
                        $existingSekolah = SekolahSettings::withoutGlobalScope(TenantScope::class)
                            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                            ->first();

                        $pengaturan = is_array($existingSekolah?->pengaturan) ? $existingSekolah->pengaturan : [];
                        if (! empty($sekolahRow['nip_kepsek'])) {
                            $pengaturan['nip_kepala_sekolah'] = trim((string) $sekolahRow['nip_kepsek']);
                        }

                        $sekolahData = [
                            'tenant_id' => $tenantId,
                            'nama_sekolah' => trim((string) $sekolahRow['nama']),
                            'npsn' => trim((string) ($sekolahRow['npsn'] ?? $existingSekolah?->npsn ?? '')),
                            'alamat' => trim((string) ($sekolahRow['alamat'] ?? $existingSekolah?->alamat ?? '')),
                            'kode_pos' => trim((string) ($sekolahRow['kd_pos'] ?? $existingSekolah?->kode_pos ?? '')),
                            'telepon' => trim((string) ($sekolahRow['telepon'] ?? $existingSekolah?->telepon ?? '')),
                            'kecamatan' => trim((string) ($sekolahRow['kecamatan'] ?? $existingSekolah?->kecamatan ?? '')),
                            'kota' => trim((string) ($sekolahRow['kab_kota'] ?? $existingSekolah?->kota ?? '')),
                            'provinsi' => trim((string) ($sekolahRow['propinsi'] ?? $existingSekolah?->provinsi ?? '')),
                            'website' => trim((string) ($sekolahRow['website'] ?? $existingSekolah?->website ?? '')),
                            'email' => trim((string) ($sekolahRow['email'] ?? $existingSekolah?->email ?? '')),
                            'kepala_sekolah' => trim((string) ($sekolahRow['nm_kepsek'] ?? $existingSekolah?->kepala_sekolah ?? '')),
                            'jenjang' => strtoupper(trim((string) ($sekolahRow['jenjang'] ?? $existingSekolah?->jenjang ?? 'SD'))),
                            'status' => 'aktif',
                            'pengaturan' => $pengaturan,
                        ];

                        if ($existingSekolah) {
                            $existingSekolah->update($sekolahData);
                        } else {
                            SekolahSettings::withoutGlobalScope(TenantScope::class)->create($sekolahData);
                        }
                    }

                    // 3. PTK (`public.tabel_ptk`, `public.tabel_ptk_pelengkap`, `public.tabel_ptk_terdaftar`)
                    $ptkPelengkapById = [];
                    foreach ($tables['public.tabel_ptk_pelengkap']['rows'] ?? [] as $row) {
                        $pid = trim((string) ($row['ptk_id'] ?? ''));
                        if ($pid !== '') {
                            $ptkPelengkapById[$pid] = $row;
                        }
                    }

                    $ptkUuidToUserId = [];
                    foreach ($tables['public.tabel_ptk']['rows'] ?? [] as $row) {
                        $ptkUuid = trim((string) ($row['ptk_id'] ?? ''));
                        $nama = trim((string) ($row['nama'] ?? ''));
                        if ($ptkUuid === '' || $nama === '') {
                            continue;
                        }

                        $pel = $ptkPelengkapById[$ptkUuid] ?? [];
                        $nip = $this->bersihkanKode(trim((string) ($row['nip'] ?? $pel['nip_niy'] ?? '')));
                        $nuptk = $this->bersihkanKode(trim((string) ($row['nuptk'] ?? '')));
                        $gelarDepan = trim((string) ($pel['gelar_depan'] ?? '')) ?: null;
                        $gelarBelakang = trim((string) ($pel['gelar_belakang'] ?? '')) ?: null;

                        Ptk::withoutGlobalScope('schoolOwnership')->updateOrCreate(
                            ['dapodik_id' => $ptkUuid, 'semester_id' => $activeSemMeta['id']],
                            [
                                'tenant_id' => $tenantId,
                                'tenant_owned' => $tenantId !== null,
                                'nama' => $nama,
                                'nip' => $nip,
                                'nuptk' => $nuptk,
                                'jk' => trim((string) ($row['jenis_kelamin'] ?? '')) ?: null,
                                'gelar_depan' => $gelarDepan,
                                'gelar_belakang' => $gelarBelakang,
                                'jenis_ptk' => 'Guru',
                            ]
                        );

                        $user = User::withTrashed()
                            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                            ->where(function ($q) use ($ptkUuid, $nip, $nuptk) {
                                $q->where('dapodik_id', $ptkUuid);
                                if ($nip) {
                                    $q->orWhere('nip', $nip)->orWhere('nama_pengguna', $nip);
                                }
                                if ($nuptk) {
                                    $q->orWhere('nama_pengguna', $nuptk);
                                }
                            })
                            ->first();

                        $namaLengkap = trim(($gelarDepan ? $gelarDepan.' ' : '').$nama.($gelarBelakang ? ', '.$gelarBelakang : ''));
                        if (! $user) {
                            $baseUsername = $nip ?: ($nuptk ?: 'gtk_'.substr(md5($ptkUuid), 0, 8));
                            $username = $baseUsername;
                            $c = 1;
                            while (User::withTrashed()->where('nama_pengguna', $username)->exists()) {
                                $username = $baseUsername.'_'.$c++;
                            }

                            $user = User::create([
                                'uuid' => (string) Str::uuid(),
                                'tenant_id' => $tenantId,
                                'dapodik_id' => $ptkUuid,
                                'nama_lengkap' => $namaLengkap,
                                'nama_pengguna' => $username,
                                'nip' => $nip,
                                'kata_sandi' => $defaultPasswordHash,
                                'peran' => 'guru',
                                'aktif' => true,
                                'force_password_change' => true,
                            ]);
                        } else {
                            if ($user->trashed()) {
                                $user->restore();
                            }
                            $user->forceFill([
                                'dapodik_id' => $user->dapodik_id ?: $ptkUuid,
                                'nip' => $user->nip ?: $nip,
                                'nama_lengkap' => $namaLengkap ?: $user->nama_lengkap,
                            ])->save();
                        }

                        $ptkUuidToUserId[$ptkUuid] = $user->id;
                        $stats['ptk']++;
                    }

                    $ptkTerdaftarToUserId = [];
                    foreach ($tables['public.tabel_ptk_terdaftar']['rows'] ?? [] as $row) {
                        $ptkTerdaftarId = trim((string) ($row['ptk_terdaftar_id'] ?? ''));
                        $ptkUuid = trim((string) ($row['ptk_id'] ?? ''));
                        if ($ptkTerdaftarId !== '' && isset($ptkUuidToUserId[$ptkUuid])) {
                            $ptkTerdaftarToUserId[$ptkTerdaftarId] = $ptkUuidToUserId[$ptkUuid];
                        }
                    }

                    // 4. Mata Pelajaran & Kelompok Mapel Rapor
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

                    $mapelHasMasukTranskrip = Schema::hasColumn('mata_pelajaran', 'masuk_transkrip');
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
                        $stats['mata_pelajaran']++;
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

                    // 5. Rombel (`public.tabel_kelas`)
                    $rombelUuidToInfo = [];
                    foreach ($tables['public.tabel_kelas']['rows'] ?? [] as $row) {
                        $rUuid = trim((string) ($row['rombongan_belajar_id'] ?? ''));
                        $semCode = trim((string) ($row['semester_id'] ?? ''));
                        $nmKelas = trim((string) ($row['nm_kelas'] ?? ''));
                        if ($rUuid === '' || $nmKelas === '') {
                            continue;
                        }
                        $cleanKelas = preg_replace('/^kelas\s+/i', '', $nmKelas);
                        $semMeta = $resolveSemesterMeta($semCode);
                        $walasUserId = $ptkUuidToUserId[trim((string) ($row['ptk_id'] ?? ''))] ?? null;

                        // Rombel tidak memakai SoftDeletes; method_exists(Rombel::class, 'withTrashed')
                        // selalu false (withTrashed adalah macro Builder, bukan method model).
                        $rombelQuery = Rombel::withoutGlobalScope(TenantScope::class);

                        /** @var Rombel|null $rombel */
                        $rombel = $rombelQuery
                            ->where('tenant_id', $tenantId)
                            ->where('semester_id', $semMeta['id'])
                            ->where(fn ($q) => $q->where('dapodik_id', $rUuid)->orWhere('nama_rombel', $cleanKelas))
                            ->first();

                        $rombelPayload = [
                            'tenant_id' => $tenantId,
                            'dapodik_id' => $rUuid,
                            'semester_id' => $semMeta['id'],
                            'nama_rombel' => $cleanKelas,
                            'tingkat' => trim((string) ($row['tingkat_pendidikan_id'] ?? '')),
                            'kurikulum' => trim((string) ($row['kurikulum_id'] ?? 'Kurikulum Merdeka')),
                            'jenis_rombel' => trim((string) ($row['jenis_rombel'] ?? '1')),
                            'guru_id' => $walasUserId,
                        ];

                        if ($rombel) {
                            if (method_exists($rombel, 'trashed') && $rombel->trashed()) {
                                $rombel->restore();
                            }
                            $rombel->update($rombelPayload);
                        } else {
                            $rombel = Rombel::withoutGlobalScope(TenantScope::class)->create($rombelPayload);
                        }

                        if ($walasUserId) {
                            User::withTrashed()->where('id', $walasUserId)->update(['is_wali_kelas' => true]);
                        }

                        $rombelUuidToInfo[$rUuid] = [
                            'id' => $rombel->id,
                            'kelas' => $cleanKelas,
                            'tingkat' => trim((string) ($row['tingkat_pendidikan_id'] ?? '')),
                            'jenis_rombel' => trim((string) ($row['jenis_rombel'] ?? '1')),
                            'semester_code' => $semCode,
                            'semester_id' => $semMeta['id'],
                            'tahun_ajaran' => $semMeta['tahun_ajaran'],
                            'nama_semester' => $semMeta['nama_semester'],
                            'guru_id' => $walasUserId,
                        ];
                        $stats['rombel']++;
                    }

                    // 6. Anggota Kelas (`public.tabel_anggotakelas`)
                    $anggotaUuidToInfo = [];
                    $siswaLatestRombel = [];
                    foreach ($tables['public.tabel_anggotakelas']['rows'] ?? [] as $row) {
                        $aUuid = trim((string) ($row['anggota_rombel_id'] ?? ''));
                        $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                        $rUuid = trim((string) ($row['rombongan_belajar_id'] ?? ''));
                        $semCode = trim((string) ($row['semester_id'] ?? ''));
                        if ($aUuid === '' || $pdUuid === '') {
                            continue;
                        }
                        $rInfo = $rombelUuidToInfo[$rUuid] ?? null;
                        $semMeta = $rInfo ?? $resolveSemesterMeta($semCode);
                        $info = [
                            'peserta_didik_id' => $pdUuid,
                            'rombongan_belajar_id' => $rUuid,
                            'rombel_id' => $rInfo['id'] ?? null,
                            'kelas' => $rInfo['kelas'] ?? '1',
                            'tingkat' => $rInfo['tingkat'] ?? '1',
                            'semester_code' => $semCode,
                            'semester_id' => $semMeta['semester_id'] ?? $semMeta['id'],
                            'tahun_ajaran' => $semMeta['tahun_ajaran'],
                            'nama_semester' => $semMeta['nama_semester'],
                            'guru_id' => $rInfo['guru_id'] ?? null,
                        ];
                        // Hanya rombel ekskul yang dianggap non-reguler. Variasi penulisan lain
                        // ("1", "01", "Reguler", kosong, atau id numerik) tetap reguler agar siswa
                        // tidak terlempar ke kelas ekstrakurikuler saat restore.
                        $jenisRombel = mb_strtolower(trim((string) ($rInfo['jenis_rombel'] ?? '')));
                        $isReguler = ! in_array($jenisRombel, ['51', 'ekskul', 'ekstrakurikuler', 'ekstra kurikuler'], true);
                        $info['is_reguler'] = $isReguler;
                        $anggotaUuidToInfo[$aUuid] = $info;

                        $prev = $siswaLatestRombel[$pdUuid] ?? null;
                        if (! $prev) {
                            $siswaLatestRombel[$pdUuid] = $info;
                        } elseif ($isReguler && ! ($prev['is_reguler'] ?? true)) {
                            $siswaLatestRombel[$pdUuid] = $info;
                        } elseif ($isReguler === ($prev['is_reguler'] ?? true) && $semCode >= $prev['semester_code']) {
                            $siswaLatestRombel[$pdUuid] = $info;
                        }
                    }

                    // 7. Siswa (`public.tabel_siswa` + `public.tabel_siswa_pelengkap`)
                    $pelengkapSiswaByUuid = [];
                    foreach ($tables['public.tabel_siswa_pelengkap']['rows'] ?? [] as $row) {
                        $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                        if ($pdUuid !== '') {
                            $pelengkapSiswaByUuid[$pdUuid] = $row;
                        }
                    }

                    $siswaUuidToId = [];
                    $siswaUuidToName = [];
                    $uniqueSiswaIds = [];
                    foreach ($tables['public.tabel_siswa']['rows'] ?? [] as $row) {
                        $pdUuid = trim((string) ($row['peserta_didik_id'] ?? ''));
                        $nama = trim((string) ($row['nm_siswa'] ?? ''));
                        if ($pdUuid === '' || $nama === '') {
                            continue;
                        }

                        $nis = $this->bersihkanKode(trim((string) ($row['nis'] ?? '')));
                        $nisn = $this->bersihkanKode(trim((string) ($row['nisn'] ?? '')));
                        $pel = $pelengkapSiswaByUuid[$pdUuid] ?? [];
                        $lat = $siswaLatestRombel[$pdUuid] ?? null;

                        $siswaQuery = fn () => Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()
                            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId));

                        $siswa = $siswaQuery()->where('dapodik_id', $pdUuid)->first();

                        if (! $siswa && ($nisn !== null || $nis !== null)) {
                            $siswa = $siswaQuery()
                                ->where(function ($q) use ($nisn, $nis) {
                                    if ($nisn !== null) {
                                        $q->where('nisn', $nisn);
                                    }
                                    if ($nis !== null) {
                                        $q->orWhere('nis', $nis);
                                    }
                                })
                                ->first();
                        }

                        $ortuNama = trim((string) ($row['nm_ayah'] ?? '')) ?: (trim((string) ($row['nm_ibu'] ?? '')) ?: null);
                        $payload = [
                            'tenant_id' => $tenantId,
                            'dapodik_id' => $pdUuid,
                            'nis' => $nis ?? $nisn ?? substr(md5($pdUuid), 0, 10),
                            'nisn' => $nisn,
                            'nomor_ijazah' => trim((string) ($pel['no_ijasahnas'] ?? '')) ?: null,
                            'nama_peserta_didik' => $nama,
                            'kelas' => $lat['kelas'] ?? ($siswa?->kelas ?? '1'),
                            'rombel_id' => $lat['rombel_id'] ?? $siswa?->rombel_id,
                            'semester_id' => $lat['semester_id'] ?? $activeSemMeta['id'],
                            'guru_id' => $lat['guru_id'] ?? $siswa?->guru_id,
                            'jenis_kelamin' => in_array(strtoupper((string) ($row['jenis_kelamin'] ?? '')), ['L', 'P'], true)
                                ? strtoupper((string) $row['jenis_kelamin'])
                                : 'L',
                            'tempat_lahir' => trim((string) ($row['tempat_lahir'] ?? '')) ?: null,
                            'tanggal_lahir' => ! empty($row['tanggal_lahir']) ? $row['tanggal_lahir'] : null,
                            'agama' => trim((string) ($row['agama'] ?? '')) ?: null,
                            'alamat' => trim((string) ($row['alamat_siswa'] ?? '')) ?: null,
                            'telepon' => trim((string) ($row['telepon_siswa'] ?? $pel['telepon_ortu'] ?? '')) ?: null,
                            'nama_orang_tua' => $ortuNama,
                            'anak_ke' => is_numeric($pel['anak_ke'] ?? null) ? (int) $pel['anak_ke'] : null,
                            'aktif' => true,
                        ];

                        if ($siswa) {
                            if ($siswa->trashed()) {
                                $siswa->restore();
                            }
                            $siswa->update($payload);
                        } else {
                            if ($tenantId !== null) {
                                app(TenantQuotaService::class)->assertCanAddStudents($tenantId, 1, 'file');
                            }
                            $siswa = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()->create(array_merge($payload, [
                                'uuid' => (string) Str::uuid(),
                            ]));
                        }

                        $siswaUuidToId[$pdUuid] = $siswa->id;
                        $siswaUuidToName[$pdUuid] = $nama;
                        $uniqueSiswaIds[$siswa->id] = true;
                    }
                    $stats['siswa'] = count($uniqueSiswaIds);

                    // 8. Pembelajaran / Jadwal (`public.tabel_pembelajaran`)
                    $jadwalLookup = [];
                    foreach ($tables['public.tabel_pembelajaran']['rows'] ?? [] as $row) {
                        $pembUuid = trim((string) ($row['pembelajaran_id'] ?? ''));
                        $rUuid = trim((string) ($row['rombongan_belajar_id'] ?? ''));
                        $kdMapel = trim((string) ($row['mata_pelajaran_id'] ?? ''));
                        $semCode = trim((string) ($row['semester_id'] ?? ''));
                        $ptkTerdaftarId = trim((string) ($row['ptk_terdaftar_id'] ?? ''));

                        $rInfo = $rombelUuidToInfo[$rUuid] ?? null;
                        $semMeta = $rInfo ?? $resolveSemesterMeta($semCode);
                        $mapelNama = $mapelCodeToName[$kdMapel] ?? trim((string) ($row['nama_mata_pelajaran'] ?? ''));
                        if ($mapelNama === '') {
                            continue;
                        }

                        $guruId = $ptkTerdaftarToUserId[$ptkTerdaftarId] ?? ($rInfo['guru_id'] ?? null);
                        $kelasNama = $rInfo['kelas'] ?? '1';
                        $semId = $semMeta['semester_id'] ?? $semMeta['id'];

                        $jadwal = JadwalPelajaran::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                            [
                                'tenant_id' => $tenantId,
                                'dapodik_id' => $pembUuid ?: null,
                                'semester_id' => $semId,
                                'rombel_id' => $rInfo['id'] ?? null,
                                'mata_pelajaran' => $mapelNama,
                            ],
                            [
                                'guru_id' => $guruId,
                                'kelas' => $kelasNama,
                                'hari' => 'Senin',
                                'jam_mulai' => '07:00:00',
                                'jam_selesai' => '07:35:00',
                            ]
                        );

                        $jadwalLookup[$rUuid.'|'.$kdMapel.'|'.$semCode] = [
                            'id' => $jadwal->id,
                            'guru_id' => $guruId,
                            'mata_pelajaran' => $mapelNama,
                            'kelas' => $kelasNama,
                        ];
                        $stats['jadwal_pelajaran']++;
                    }

                    // 9–17. Rekaman Nilai, Transkrip, Ekskul, Kehadiran, Catatan, Kokurikuler, & P5
                    $this->recordsImporter->importAcademicRecords(
                        $tables,
                        $tenantId,
                        compact(
                            'mapelCodeToName',
                            'mapelCodeToModelId',
                            'rombelUuidToInfo',
                            'anggotaUuidToInfo',
                            'siswaUuidToId',
                            'siswaUuidToName',
                            'jadwalLookup'
                        ),
                        $resolveSemesterMeta,
                        $stats
                    );
                });

                if ($activeSemModel instanceof Semester) {
                    app(SemesterAktifService::class)->activateIfNewer(
                        $activeSemModel,
                        SemesterAktifService::SUMBER_DAPODIK
                    );
                }
            });

            SchoolDataAvailabilityService::forget($tenantId !== null ? (int) $tenantId : null);

            try {
                $guru = auth()->user();
                Aktivitas::create([
                    'uuid' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'guru_id' => $guru?->id,
                    'nama_guru' => $guru?->nama_lengkap ?? 'Admin',
                    'jenis' => 'pengaturan',
                    'judul' => 'Restore Database e-Rapor (.xsp)',
                    'deskripsi' => sprintf(
                        'Memulihkan .xsp (%s): %d siswa, %d PTK, %d rombel, %d nilai rapor, %d transkrip.',
                        $stats['nama_sekolah'],
                        $stats['siswa'],
                        $stats['ptk'],
                        $stats['rombel'],
                        $stats['nilai_erapor'],
                        $stats['transkrip_nilai']
                    ),
                ]);
            } catch (\Throwable) {
            }

            return $stats;
        });
    }
}
