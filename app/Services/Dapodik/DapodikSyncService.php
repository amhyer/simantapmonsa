<?php

namespace App\Services\Dapodik;

use App\Models\DapodikConfig;
use App\Models\DapodikSyncLog;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\SemesterAktifService;
use App\Support\InitialPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DapodikSyncService
{
    private DapodikClient $client;

    private DapodikConfig $config;

    private array $seenNis = [];

    private array $seenNip = [];

    private array $seenRombel = [];

    public function __construct()
    {
        $this->config = DapodikConfig::getInstance();
        $this->client = new DapodikClient(
            npsn: $this->config->npsn ?? '',
            token: $this->config->token ?? '',
            host: $this->config->host ?? 'localhost',
            port: (int) ($this->config->port ?? 5774),
            protocol: $this->config->protocol ?? 'http',
            cfAccess: $this->config->cf_access ?? [],
        );
    }

    // ─── PREVIEW ───────────────────────────────────────────────

    public function preview(?string $semesterId = null): array
    {
        $semesterId = $semesterId ?? $this->detectActiveSemester();
        $raw = $this->fetchRemoteData($semesterId);

        // Count guru vs tendik
        $guruCount = 0;
        $tendikCount = 0;
        foreach ($raw['gtk'] as $gtk) {
            $jenisPtk = strtolower(trim($gtk['jenis_ptk_id'] ?? $gtk['jenis_ptk'] ?? ''));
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
                $tendikCount++;
            } else {
                $guruCount++;
            }
        }

        return [
            'semester_id' => $semesterId,
            'sekolah' => $raw['sekolah'],
            'sekolah_count' => count($raw['sekolah']),
            'peserta_didik_count' => count($raw['peserta_didik']),
            'gtk_count' => count($raw['gtk']),
            'guru_count' => $guruCount,
            'tendik_count' => $tendikCount,
            'rombongan_belajar_count' => count($raw['rombongan_belajar']),
            'sample_peserta_didik' => array_slice($raw['peserta_didik'], 0, 5),
            'sample_gtk' => array_slice($raw['gtk'], 0, 5),
            'sample_rombel' => array_slice($raw['rombongan_belajar'], 0, 5),
        ];
    }

    // ─── DRY-RUN ───────────────────────────────────────────────

    public function dryRun(?string $semesterId = null): array
    {
        $semesterId = $semesterId ?? $this->detectActiveSemester();
        $raw = $this->fetchRemoteData($semesterId);
        $semester = $this->ensureSemester($semesterId);

        $this->resetDedup();

        // Rombel
        $rombelResult = $this->previewRombel($raw['rombongan_belajar'], $semester);

        // GTK
        $gtkResult = $this->previewGtk($raw['gtk'], $semester);

        // Siswa
        $siswaResult = $this->previewSiswa($raw['peserta_didik'], $semester, $rombelResult['valid_ids']);

        // Archive
        $archiveResult = $this->previewArchive(
            $siswaResult['existing_dapodik_ids'] ?? [],
            $raw['peserta_didik'],
            $gtkResult['existing_dapodik_ids'] ?? [],
            $raw['gtk'],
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

    // ─── COMMIT ────────────────────────────────────────────────

    public function commit(?string $semesterId = null): array
    {
        $semesterId = $semesterId ?? $this->detectActiveSemester();
        $raw = $this->fetchRemoteData($semesterId);
        $semester = $this->ensureSemester($semesterId);
        $startedAt = now();

        $this->resetDedup();

        $log = DapodikSyncLog::create([
            'uuid' => Str::uuid(),
            'user_id' => auth()->id(),
            'sekolah_npsn' => $this->config->npsn,
            'nama_sekolah' => $raw['sekolah'][0]['nama'] ?? 'Dapodik',
            'tipe' => 'semua',
            'tahun_ajaran' => $semester->tahun_ajaran,
            'semester' => $semester->nama_semester,
            'total_data' => count($raw['peserta_didik']) + count($raw['gtk']) + count($raw['rombongan_belajar']),
            'started_at' => $startedAt,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        $allErrors = [];
        $sekolahResult = ['berhasil' => 0, 'gagal' => 0, 'diperbarui' => 0, 'dilewati' => 0];
        $rombelResult = ['berhasil' => 0, 'gagal' => 0, 'diperbarui' => 0, 'dilewati' => 0];
        $gtkResult = ['berhasil' => 0, 'gagal' => 0, 'diperbarui' => 0, 'dilewati' => 0, 'existing_dapodik_ids' => []];
        $siswaResult = ['berhasil' => 0, 'gagal' => 0, 'diperbarui' => 0, 'dilewati' => 0, 'existing_dapodik_ids' => []];
        $archiveResult = ['archived' => 0, 'skipped' => 0, 'errors' => []];

        try {
            // ── TRX-1: sekolah + GTK + rombel (wali kelas) + siswa ──
            DB::beginTransaction();

            try {
                $sekolahResult = $this->syncSekolah($raw['sekolah']);
                $gtkResult = $this->syncGtk($raw['gtk'], $semester->semester_id);
                $rombelResult = $this->syncRombel($raw['rombongan_belajar'], $semester->semester_id);
                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                $allErrors[] = 'Trx-1 (sekolah/gtk/rombel): '.$e->getMessage();
            }

            // ── TRX-2..n: siswa 100/batch ──
            $siswaChunks = array_chunk($raw['peserta_didik'], (int) config('dapodik.batch_size', 100));
            $failedSiswaBatches = 0;

            foreach ($siswaChunks as $chunkIndex => $chunk) {
                DB::beginTransaction();

                try {
                    $batchResult = $this->syncSiswa($chunk, $semester->semester_id);
                    $siswaResult['berhasil'] += $batchResult['berhasil'];
                    $siswaResult['diperbarui'] += $batchResult['diperbarui'];
                    $siswaResult['dilewati'] += $batchResult['dilewati'];
                    $siswaResult['gagal'] += $batchResult['gagal'];
                    if (! empty($batchResult['existing_dapodik_ids'])) {
                        $siswaResult['existing_dapodik_ids'] = array_merge(
                            $siswaResult['existing_dapodik_ids'],
                            $batchResult['existing_dapodik_ids']
                        );
                    }
                    $allErrors = array_merge($allErrors, $batchResult['errors']);
                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    $failedSiswaBatches++;
                    $siswaResult['gagal'] += count($chunk);
                    $allErrors[] = "Trx-siswa batch {$chunkIndex}: ".$e->getMessage();
                }
            }

            // ── TRX-last: archive (whereIn per 500) ──
            if ($this->config->archive_unlisted) {
                $archiveResult = $this->archiveUnlisted(
                    $siswaResult['existing_dapodik_ids'] ?? [],
                    $gtkResult['existing_dapodik_ids'] ?? [],
                    $raw['peserta_didik'],
                    $raw['gtk'],
                );
            } else {
                $archiveResult = ['archived' => 0, 'skipped' => 0, 'errors' => []];
            }
        } catch (\Exception $e) {
            $allErrors[] = 'Fatal: '.$e->getMessage();
        }

        $finishedAt = now();
        $totalBerhasil = $sekolahResult['berhasil'] + $rombelResult['berhasil'] + $gtkResult['berhasil'] + $siswaResult['berhasil'];
        $totalDiperbarui = $sekolahResult['diperbarui'] + $rombelResult['diperbarui'] + $gtkResult['diperbarui'] + $siswaResult['diperbarui'];
        $totalGagal = $sekolahResult['gagal'] + $rombelResult['gagal'] + $gtkResult['gagal'] + $siswaResult['gagal'];
        $totalDilewati = $sekolahResult['dilewati'] + $rombelResult['dilewati'] + $gtkResult['dilewati'] + $siswaResult['dilewati'];

        $log->update([
            'berhasil' => $totalBerhasil,
            'gagal' => $totalGagal,
            'diperbarui' => $totalDiperbarui,
            'dilewati' => $totalDilewati,
            'errors' => $allErrors,
            'finished_at' => $finishedAt,
            'duration_seconds' => (int) $startedAt->diffInSeconds($finishedAt),
            'summary' => [
                'sekolah' => $sekolahResult,
                'rombel' => $rombelResult,
                'gtk' => $gtkResult,
                'siswa' => $siswaResult,
                'archive' => $archiveResult,
            ],
        ]);

        $this->config->update([
            'last_sync_at' => $finishedAt,
            'last_sync_by' => auth()->user()->nama_lengkap ?? 'System',
        ]);

        SchoolDataAvailabilityService::forget(TenantContext::id());
        $semesterActivated = ($allErrors === [] && $totalGagal === 0)
            ? app(SemesterAktifService::class)->activateIfNewer($semester, SemesterAktifService::SUMBER_DAPODIK)
            : ['activated' => false, 'semester_id' => (string) $semester->semester_id, 'label' => $semester->label, 'previous_label' => null, 'message' => null];

        return [
            'mode' => 'commit',
            'semester_id' => $semesterId,
            'semester_activated' => $semesterActivated,
            'log_id' => $log->id,
            'sekolah' => $sekolahResult,
            'rombel' => $rombelResult,
            'gtk' => $gtkResult,
            'siswa' => $siswaResult,
            'archive' => $archiveResult,
            'errors' => $allErrors,
            'duration_seconds' => (int) $startedAt->diffInSeconds($finishedAt),
            'guru_count' => $gtkResult['guru_count'] ?? 0,
            'tendik_count' => $gtkResult['tendik_count'] ?? 0,
        ];
    }

    // ─── PRIVATE: SYNC SEKOLAH ────────────────────────────────

    private function syncSekolah(array $rows): array
    {
        $result = ['berhasil' => 0, 'gagal' => 0, 'diperbarui' => 0, 'dilewati' => 0];

        foreach ($rows as $row) {
            try {
                $npsn = normalize_string($row['npsn'] ?? null);
                if ($npsn === null) {
                    $result['dilewati']++;

                    continue;
                }

                $nama = normalize_string($row['nama'] ?? $row['nama_sekolah'] ?? null);
                if ($nama === null) {
                    $result['dilewati']++;

                    continue;
                }

                $existing = SekolahSettings::where('npsn', $npsn)->first()
                    ?? SekolahSettings::first();

                $data = [
                    'npsn' => $npsn,
                    'nama_sekolah' => $nama,
                    'alamat' => normalize_string($row['alamat_jalan'] ?? $row['alamat'] ?? null) ?? $existing?->alamat,
                    'telepon' => normalize_string($row['telepon'] ?? null) ?? $existing?->telepon,
                    'email' => normalize_string($row['email'] ?? null) ?? $existing?->email,
                    'kepala_sekolah' => normalize_string($row['nama_kepala_sekolah'] ?? $row['kepala_sekolah'] ?? null) ?? $existing?->kepala_sekolah,
                    'jenjang' => normalize_string($row['jenjang_pendidikan_id'] ?? $row['jenjang'] ?? null) ?? $existing?->jenjang,
                    'jenis_sekolah' => normalize_string($row['status_sekolah'] ?? $row['jenis_sekolah'] ?? null) ?? $existing?->jenis_sekolah,
                ];

                if ($existing) {
                    $existing->update($data);
                    $result['diperbarui']++;
                } else {
                    SekolahSettings::create(array_merge($data, [
                        'guru_id' => null,
                        'status' => 'aktif',
                    ]));
                    $result['berhasil']++;
                }
            } catch (\Exception $e) {
                $result['gagal']++;
            }
        }

        return $result;
    }

    // ─── PRIVATE: SYNC ROMBEL ─────────────────────────────────

    private function syncRombel(array $rows, string $semesterId): array
    {
        $result = [
            'berhasil' => 0,
            'gagal' => 0,
            'diperbarui' => 0,
            'dilewati' => 0,
            'valid_ids' => [],
            'errors' => [],
        ];

        foreach ($rows as $row) {
            try {
                $dapodikId = $row['rombongan_belajar_id'] ?? null;
                if ($dapodikId === null) {
                    $result['dilewati']++;

                    continue;
                }

                $namaRombel = normalize_string($row['nama'] ?? $row['nama_rombel'] ?? null);
                if ($namaRombel === null) {
                    $result['dilewati']++;

                    continue;
                }

                // Dedup
                if (isset($this->seenRombel[$dapodikId])) {
                    $result['dilewati']++;

                    continue;
                }
                $this->seenRombel[$dapodikId] = true;

                $tingkat = normalize_string($row['tingkat_pendidikan_id'] ?? $row['tingkat'] ?? null);
                $semester = $this->ensureSemester($semesterId);

                // Resolve wali kelas (guru_id) from Dapodik ptk_id
                $waliPtkId = $row['ptk_id'] ?? $row['guru_id'] ?? $row['wali_kelas_ptk_id'] ?? null;
                $guruId = null;
                if ($waliPtkId) {
                    $waliUser = User::forSchool()->where('dapodik_id', $waliPtkId)
                        ->where('peran', 'guru')
                        ->first();
                    $guruId = $waliUser?->id;
                }

                $existing = Rombel::where('semester_id', $semester->id)
                    ->where(function ($query) use ($dapodikId, $namaRombel) {
                        $query->where('dapodik_id', $dapodikId)
                            ->orWhere('nama_rombel', $namaRombel);
                    })
                    ->first();

                $data = [
                    'dapodik_id' => $dapodikId,
                    'semester_id' => $semester->id,
                    'nama_rombel' => $namaRombel,
                    'tingkat' => $tingkat,
                    'guru_id' => $guruId,
                ];

                if ($existing) {
                    $existing->update($data);
                    $result['diperbarui']++;
                } else {
                    Rombel::create($data);
                    $result['berhasil']++;
                }

                $result['valid_ids'][] = $dapodikId;
            } catch (\Exception $e) {
                $result['gagal']++;
                $result['errors'][] = "Rombel {$dapodikId}: ".$e->getMessage();
            }
        }

        return $result;
    }

    // ─── PRIVATE: SYNC GTK ────────────────────────────────────

    private function syncGtk(array $rows, string $semesterId): array
    {
        $result = [
            'berhasil' => 0,
            'gagal' => 0,
            'diperbarui' => 0,
            'dilewati' => 0,
            'guru_count' => 0,
            'tendik_count' => 0,
            'existing_ids' => [],
            'existing_dapodik_ids' => [],
            'errors' => [],
        ];

        foreach ($rows as $row) {
            try {
                $dapodikId = $row['ptk_id'] ?? null;
                $nuptk = normalize_string($row['nuptk'] ?? null);
                $nip = normalize_string($row['nip'] ?? null);
                $nik = normalize_string($row['nik'] ?? null);

                // Tendik sering tidak punya NIP/NUPTK; jangan lewati jika punya NIK atau dapodikId
                if (empty($nuptk) && empty($nip) && empty($nik) && empty($dapodikId)) {
                    $result['dilewati']++;

                    continue;
                }

                // Skip duplicate NIP/identifier
                $effectiveNip = $nuptk ?? ($nip ?? ($nik ?? $dapodikId));
                if (isset($this->seenNip[$effectiveNip])) {
                    $result['dilewati']++;

                    continue;
                }
                $this->seenNip[$effectiveNip] = true;

                $nama = normalize_string($row['nama'] ?? null);
                if ($nama === null) {
                    $result['dilewati']++;

                    continue;
                }

                $semester = $this->ensureSemester($semesterId);

                // Match by dapodik_id first, then by nama_pengguna (nip)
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

                // Determine username: prefer NIP, fallback NUPTK/NIK/dapodikId
                $username = $nip ?? ($nuptk ?? ($nik ?? ('gtk_'.($dapodikId ? substr(md5($dapodikId), 0, 8) : strtolower(Str::random(8))))));
                if ($existing && $existing->nama_pengguna !== $username) {
                    // Ensure unique username
                    $base = $username;
                    $counter = 1;
                    while (User::forSchool()->withTrashed()->where('nama_pengguna', $username)->where('id', '!=', $existing->id)->exists()) {
                        $username = $base.'.'.$counter;
                        $counter++;
                    }
                } elseif (! $existing) {
                    $base = $username;
                    $username = $base;
                    $counter = 1;
                    while (User::forSchool()->withTrashed()->where('nama_pengguna', $username)->exists()) {
                        $username = $base.'.'.$counter;
                        $counter++;
                    }
                }

                $isActive = strtolower($row['status_aktif'] ?? $row['status'] ?? 'aktif') === 'aktif';

                // Determine role: guru vs tendik vs kepsek
                $jenisPtk = strtolower(trim($row['jenis_ptk_id'] ?? $row['jenis_ptk'] ?? ''));
                $jabatan = normalize_string($row['jabatan_ptk'] ?? $row['jabatan'] ?? $row['tugas_tambahan'] ?? $row['nama_tugas_tambahan'] ?? null);
                $jabatanLower = strtolower($jabatan ?? '');

                $isTendik = false;

                // Check jenis_ptk_id for tendik indicators
                if (! empty($jenisPtk)) {
                    // Common tendik codes in Dapodik: 3, 'Tendik', 'Tenaga Kependidikan'
                    if (in_array($jenisPtk, ['3', '4', 'tendik', 'tenaga kependidikan', 'tenaga'], true)) {
                        $isTendik = true;
                    }
                    // Also check if contains 'tendik' or 'tenaga'
                    if (str_contains($jenisPtk, 'tendik') || str_contains($jenisPtk, 'tenaga')) {
                        $isTendik = true;
                    }
                }

                // Secondary heuristic: if no bidang_studi/mata_pelajaran, likely tendik
                if (! $isTendik && empty($row['bidang_studi'] ?? $row['mata_pelajaran'] ?? null)) {
                    $namaLower = strtolower($nama ?? '');
                    if (str_contains($namaLower, 'tata usaha') || str_contains($namaLower, 'perpustakaan')
                        || str_contains($namaLower, 'laboratorium') || str_contains($namaLower, 'operator')
                        || str_contains($namaLower, 'keamanan') || str_contains($namaLower, 'kebersihan')
                        || str_contains($jabatanLower, 'tata usaha') || str_contains($jabatanLower, 'operator')) {
                        $isTendik = true;
                    }
                }

                // Deteksi Kepala Sekolah / PLT / Pjs / Pelaksana Tugas
                $isKepsek = str_contains($jenisPtk, 'kepala sekolah')
                    || str_contains($jabatanLower, 'kepala sekolah')
                    || str_contains($jabatanLower, 'plt')
                    || str_contains($jabatanLower, 'pjs')
                    || str_contains($jabatanLower, 'pelaksana tugas');

                if ($isKepsek) {
                    $peran = 'kepsek';
                } elseif ($isTendik) {
                    $peran = 'tendik';
                } else {
                    $peran = 'guru';
                }

                if ($isTendik) {
                    $result['tendik_count']++;
                } else {
                    $result['guru_count']++;
                }

                // Jika terdeteksi sebagai Kepala Sekolah atau PLT, simpan juga namanya di data sekolah
                if ($isKepsek) {
                    $gelarDepan = normalize_string($row['gelar_depan'] ?? null);
                    $gelarBelakang = normalize_string($row['gelar_belakang'] ?? null);
                    $namaGelar = trim(($gelarDepan ? $gelarDepan.' ' : '').$nama);
                    if ($gelarBelakang) {
                        $namaGelar .= ', '.$gelarBelakang;
                    }
                    $sekolah = SekolahSettings::first();
                    if ($sekolah) {
                        $pengaturan = $sekolah->pengaturan ?? [];
                        if ($nip) {
                            $pengaturan['nip_kepala_sekolah'] = $nip;
                        }
                        $sekolah->update([
                            'kepala_sekolah' => $namaGelar,
                            'pengaturan' => $pengaturan,
                        ]);
                    }
                }

                // Sinkronkan juga ke tabel PTK untuk referensi
                if ($dapodikId) {
                    Ptk::updateOrCreate(
                        ['dapodik_id' => $dapodikId, 'semester_id' => $semester->id],
                        [
                            'nama' => $nama,
                            'nip' => $nip ?: null,
                            'nuptk' => $nuptk ?: null,
                            'jk' => normalize_string($row['jenis_kelamin'] ?? null),
                            'gelar_depan' => normalize_string($row['gelar_depan'] ?? null),
                            'gelar_belakang' => normalize_string($row['gelar_belakang'] ?? null),
                            'jenis_ptk' => normalize_string($row['jenis_ptk'] ?? null) ?? ($isTendik ? 'Tenaga Kependidikan' : ($isKepsek ? 'Kepala Sekolah' : 'Guru')),
                            'jabatan' => $jabatan ?: null,
                        ]
                    );
                }

                $data = [
                    'nama_lengkap' => $nama,
                    'nama_pengguna' => $username,
                    'peran' => $peran,
                    'nip' => $nip ?: null,
                    'aktif' => $isActive,
                    'archived_at' => null,
                    'terhubung_dengan' => $row['terhubung_dengan'] ?? $existing?->terhubung_dengan ?? [],
                    'kelas_mata_pelajaran' => normalize_string($row['bidang_studi'] ?? $row['mata_pelajaran'] ?? null)
                        ?? $existing?->kelas_mata_pelajaran,
                ];

                if ($existing) {
                    $existing->update($data);
                    $existing->forceFill([
                        'aktif' => $isActive,
                        'archived_at' => null,
                        'dapodik_id' => $dapodikId,
                    ])->save();
                    $result['diperbarui']++;
                    $result['existing_ids'][] = $existing->id;
                } else {
                    $newUser = User::create(array_merge($data, [
                        'uuid' => Str::uuid(),
                        'kata_sandi' => Hash::make(InitialPassword::generate()),
                        'force_password_change' => true,
                    ]));
                    $newUser->forceFill([
                        'aktif' => $isActive,
                        'archived_at' => null,
                        'dapodik_id' => $dapodikId,
                    ])->save();
                    $result['berhasil']++;
                    $result['existing_ids'][] = $newUser->id;
                }

                if ($dapodikId) {
                    $result['existing_dapodik_ids'][] = $dapodikId;
                }
            } catch (\Exception $e) {
                $result['gagal']++;
                $result['errors'][] = 'GTK '.($row['nama'] ?? '?').': '.$e->getMessage();
            }
        }

        return $result;
    }

    // ─── PRIVATE: SYNC SISWA ──────────────────────────────────

    private function syncSiswa(array $rows, string $semesterId): array
    {
        $result = [
            'berhasil' => 0,
            'gagal' => 0,
            'diperbarui' => 0,
            'dilewati' => 0,
            'existing_dapodik_ids' => [],
            'errors' => [],
        ];

        $semester = $this->ensureSemester($semesterId);

        foreach ($rows as $index => $row) {
            try {
                $dapodikId = $row['peserta_didik_id'] ?? null;
                $nisn = normalize_string($row['nisn'] ?? null);
                $nipd = normalize_string($row['nipd'] ?? $row['nis'] ?? null);

                // Skip if no identifier at all
                if (empty($dapodikId) && empty($nisn) && empty($nipd)) {
                    $result['dilewati']++;

                    continue;
                }

                // Resolve rombel
                $rombelId = $row['rombongan_belajar_id'] ?? null;
                $namaRombel = normalize_string($row['nama_rombel'] ?? $row['rombel'] ?? $row['kelas'] ?? null);
                $tingkat = normalize_string($row['tingkat_pendidikan_id'] ?? $row['tingkat'] ?? null);

                if (empty($rombelId) && empty($namaRombel)) {
                    $result['gagal']++;
                    $result['errors'][] = 'Siswa '.($row['nama'] ?? $dapodikId ?? 'baris '.($index + 1)).': rombel tidak valid, dilewati';

                    continue;
                }

                // Resolve NIS: prefer nipd, fallback deterministic
                $nis = resolve_nis($nipd, $row['nama'] ?? '', $dapodikId ?? $nisn ?? '', (int) ($tingkat ?? 1));

                // Dedup NIS
                if (isset($this->seenNis[$nis])) {
                    $counter = 1;
                    while (isset($this->seenNis[$nis.'.'.$counter])) {
                        $counter++;
                    }
                    $nis = $nis.'.'.$counter;
                }
                $this->seenNis[$nis] = true;

                // Match existing: by dapodik_id first, then nisn, then nipd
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

                // Gender mapping
                $jkRaw = $row['jenis_kelamin'] ?? null;
                $jenisKelamin = $this->mapGender($jkRaw);

                // Parent name
                $namaOrangTua = combine_parent_name(
                    $row['nama_ayah'] ?? null,
                    $row['nama_ibu'] ?? null,
                );

                // Status
                $statusRaw = strtolower($row['status_peserta_didik'] ?? $row['status'] ?? 'aktif');
                $aktif = in_array($statusRaw, ['aktif', 'active', '1', 'true'], true);

                // Find the rombel ID from our DB
                $rombelDb = null;
                if ($rombelId) {
                    $rombelDb = Rombel::where('dapodik_id', $rombelId)
                        ->where('semester_id', $semester->id)
                        ->first();
                }
                if (! $rombelDb && $namaRombel) {
                    $rombelDb = Rombel::where('nama_rombel', $namaRombel)
                        ->where('semester_id', $semester->id)
                        ->first();
                }

                $kelasValue = $rombelDb?->nama_rombel ?? $namaRombel ?? '';

                // Ambil guru_id dari rombel (wali kelas)
                $guruId = $rombelDb?->guru_id ?? null;

                $siswaData = [
                    'dapodik_id' => $dapodikId,
                    'semester_id' => $semester->id,
                    'rombel_id' => $rombelDb?->id,
                    'guru_id' => $guruId,
                    'nis' => $nis,
                    'nisn' => $nisn,
                    'nama_peserta_didik' => normalize_string($row['nama'] ?? $row['nama_peserta_didik'] ?? '') ?? '',
                    'kelas' => $kelasValue,
                    'jenis_kelamin' => $jenisKelamin,
                    'nama_orang_tua' => $namaOrangTua,
                    'aktif' => $aktif,
                    'status_siswa' => $statusRaw,
                    'archived_at' => null,
                    'rekaman' => $row,
                ];

                $studentModel = null;
                if ($existing) {
                    $existing->update($siswaData);
                    $existing->forceFill([
                        'aktif' => $aktif,
                        'archived_at' => null,
                    ])->save();
                    $result['diperbarui']++;
                    $studentModel = $existing;
                } else {
                    $newSiswa = Siswa::create(array_merge($siswaData, [
                        'uuid' => Str::uuid(),
                        'nama_guru' => null,
                    ]));
                    $newSiswa->forceFill([
                        'aktif' => $aktif,
                        'archived_at' => null,
                    ])->save();
                    $result['berhasil']++;
                    $studentModel = $newSiswa;
                }

                if ($studentModel) {
                    $this->ensureStudentUser($studentModel, $nis, $aktif);
                }

                if ($dapodikId) {
                    $result['existing_dapodik_ids'][] = $dapodikId;
                }
            } catch (\Exception $e) {
                $result['gagal']++;
                $result['errors'][] = 'Siswa '.($row['nama'] ?? $dapodikId ?? 'baris '.($index + 1)).': '.$e->getMessage();
            }
        }

        return $result;
    }

    // ─── PRIVATE: ARCHIVE UNLISTED ────────────────────────────

    private function archiveUnlisted(
        array $currentSiswaDapodikIds,
        array $currentGtkDapodikIds,
        array $remoteSiswa,
        array $remoteGtk,
    ): array {
        $result = ['archived' => 0, 'skipped' => 0, 'errors' => []];

        try {
            $archiveNow = now();

            // Build sets of Dapodik IDs present in remote data
            $remoteSiswaIds = array_flip($currentSiswaDapodikIds);
            $remoteGtkIds = array_flip($currentGtkDapodikIds);

            // ── Archive siswa: batch 500 ──
            $siswaQuery = Siswa::where('aktif', true)
                ->whereNotNull('dapodik_id')
                ->whereNull('archived_at');

            // SAFETY GUARD: Jangan arsipkan massal jika daftar ID siswa kosong (mencegah salah arsip seluruh sekolah)
            if (empty($currentSiswaDapodikIds)) {
                $result['skipped'] += $siswaQuery->count();

                return $result;
            }

            $siswaChunkSize = (int) config('dapodik.archive_chunk', 500);
            $siswaIdsToArchive = $siswaQuery->pluck('dapodik_id')->filter()
                ->filter(fn ($id) => ! isset($remoteSiswaIds[$id]))
                ->toArray();

            if (! empty($siswaIdsToArchive)) {
                $chunks = array_chunk($siswaIdsToArchive, $siswaChunkSize);
                foreach ($chunks as $chunk) {
                    DB::beginTransaction();
                    try {
                        $siswaToArchive = Siswa::whereIn('dapodik_id', $chunk)
                            ->whereNull('archived_at')
                            ->get();

                        foreach ($siswaToArchive as $siswa) {
                            $siswa->forceFill([
                                'aktif' => false,
                                'archived_at' => $archiveNow,
                            ])->save();
                        }

                        $result['archived'] += $siswaToArchive->count();
                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        $result['errors'][] = 'Archive siswa chunk: '.$e->getMessage();
                    }
                }
            }

            // ── Archive GTK: batch 500 ──
            // Guru without NUPTK & NIP should NOT be archived
            $gtkQuery = User::forSchool()->where('aktif', true)
                ->whereNotNull('dapodik_id')
                ->whereNull('archived_at');

            $gtkIdsToArchive = $gtkQuery->pluck('dapodik_id')->filter()
                ->filter(fn ($id) => ! isset($remoteGtkIds[$id]))
                ->toArray();

            if (! empty($gtkIdsToArchive)) {
                $chunks = array_chunk($gtkIdsToArchive, $siswaChunkSize);
                foreach ($chunks as $chunk) {
                    DB::beginTransaction();
                    try {
                        // Only archive GTK that have NUPTK or NIP (non-empty nama_pengguna)
                        $usersToArchive = User::forSchool()->whereIn('dapodik_id', $chunk)
                            ->whereNull('archived_at')
                            ->where(function ($q) {
                                $q->whereNotNull('nama_pengguna')
                                    ->where('nama_pengguna', '!=', '');
                            })
                            ->get();

                        foreach ($usersToArchive as $user) {
                            $user->forceFill([
                                'aktif' => false,
                                'archived_at' => $archiveNow,
                            ])->save();
                        }

                        $result['archived'] += $usersToArchive->count();
                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        $result['errors'][] = 'Archive GTK chunk: '.$e->getMessage();
                    }
                }
            }
        } catch (\Exception $e) {
            $result['errors'][] = 'Archive fatal: '.$e->getMessage();
        }

        return $result;
    }

    // ─── PRIVATE: PREVIEW HELPERS ─────────────────────────────

    private function previewRombel(array $rows, Semester $semester): array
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

            if (isset($this->seenRombel[$dapodikId])) {
                $result['summary']['dilewati']++;

                continue;
            }
            $this->seenRombel[$dapodikId] = true;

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

    private function previewGtk(array $rows, Semester $semester): array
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
            if (isset($this->seenNip[$effectiveNip])) {
                $result['summary']['dilewati']++;

                continue;
            }
            $this->seenNip[$effectiveNip] = true;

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

    private function previewSiswa(array $rows, Semester $semester, array $validRombelIds): array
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
        array $remoteSiswa,
        array $gtkExistingDapodikIds,
        array $remoteGtk,
    ): array {
        if (! $this->config->archive_unlisted) {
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

    // ─── PRIVATE: HELPERS ─────────────────────────────────────

    private function ensureSemester(string $semesterId): Semester
    {
        $year = (int) mb_substr($semesterId, 0, 4);
        $semesterDigit = (int) mb_substr($semesterId, -1);

        if ($semesterDigit === 2) {
            $tahunAjaran = ($year - 1).'/'.$year;
            $namaSemester = 'genap';
        } else {
            $tahunAjaran = $year.'/'.($year + 1);
            $namaSemester = 'ganjil';
        }

        return Semester::firstOrCreate(
            ['semester_id' => $semesterId],
            [
                'tahun_ajaran' => $tahunAjaran,
                'nama_semester' => $namaSemester,
            ]
        );
    }

    private function detectActiveSemester(): string
    {
        if ($aktif = app(SemesterAktifService::class)->current()?->semester_id) {
            return (string) $aktif;
        }

        return ((int) date('n') >= 7) ? date('Y').'1' : date('Y').'2';
    }

    private function fetchRemoteData(string $semesterId): array
    {
        return [
            'sekolah' => $this->client->getSekolah(),
            'peserta_didik' => $this->client->getPesertaDidik($semesterId),
            'gtk' => $this->client->getGtk($semesterId),
            'rombongan_belajar' => $this->client->getRombonganBelajar($semesterId),
        ];
    }

    private function resetDedup(): void
    {
        $this->seenNis = [];
        $this->seenNip = [];
        $this->seenRombel = [];
    }

    private function mapGender(?string $jk): ?string
    {
        if ($jk === null) {
            return null;
        }

        $lower = mb_strtolower(trim($jk));

        if (str_contains($lower, 'laki') || $lower === 'l' || $lower === 'lk') {
            return 'L';
        }

        if (str_contains($lower, 'perempuan') || $lower === 'p' || $lower === 'pr') {
            return 'P';
        }

        return null;
    }

    private function ensureStudentUser(Siswa $siswa, ?string $nis, bool $isActive = true): void
    {
        try {
            $username = $nis ?: ($siswa->nis ?: ($siswa->nisn ?: 'siswa'.$siswa->id));

            $user = User::forSchool()->withTrashed()->where('peran', 'siswa')
                ->where(function ($q) use ($siswa, $username) {
                    $q->whereJsonContains('terhubung_dengan', $siswa->id)
                        ->orWhere('nama_pengguna', $username)
                        ->orWhere('nama_pengguna', 'siswa'.$username);
                })
                ->first();

            if ($user) {
                if ($user->trashed()) {
                    $user->restore();
                }
                $terhubung = (array) ($user->terhubung_dengan ?? []);
                if (! in_array($siswa->id, $terhubung, true)) {
                    $terhubung[] = $siswa->id;
                }
                $user->update([
                    'nama_lengkap' => $siswa->nama_peserta_didik,
                    'kelas_mata_pelajaran' => $siswa->kelas,
                    'aktif' => $isActive,
                    'archived_at' => $isActive ? null : ($user->archived_at ?? now()),
                    'terhubung_dengan' => array_values(array_unique($terhubung)),
                ]);
            } else {
                $finalUsername = $username;
                if (User::forSchool()->withTrashed()->where('nama_pengguna', $finalUsername)->exists()) {
                    $finalUsername = 'siswa'.$username;
                }
                $base = $finalUsername;
                $counter = 1;
                while (User::forSchool()->withTrashed()->where('nama_pengguna', $finalUsername)->exists()) {
                    $finalUsername = $base.'.'.$counter;
                    $counter++;
                }

                User::create([
                    'uuid' => (string) Str::uuid(),
                    'nama_lengkap' => $siswa->nama_peserta_didik,
                    'nama_pengguna' => $finalUsername,
                    'kata_sandi' => Hash::make(InitialPassword::generate()),
                    'peran' => 'siswa',
                    'terhubung_dengan' => [$siswa->id],
                    'kelas_mata_pelajaran' => $siswa->kelas,
                    'aktif' => $isActive,
                    'force_password_change' => InitialPassword::shouldForceChangeSiswa(),
                ]);
            }
        } catch (\Exception $e) {
            Log::warning("Gagal auto-create akun user siswa {$siswa->id}: ".$e->getMessage());
        }
    }
}
