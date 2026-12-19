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
use App\Services\Dapodik\Sync\DapodikPreviewBuilder;
use App\Services\Dapodik\Sync\PesertaDidikSync;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\SemesterAktifService;
use App\Support\InitialPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        return app(DapodikPreviewBuilder::class)->buildDryRun($raw, $semester, $this->config, $semesterId);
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
            $pesertaDidikSync = app(PesertaDidikSync::class);
            $siswaChunks = array_chunk($raw['peserta_didik'], (int) config('dapodik.batch_size', 100));
            $failedSiswaBatches = 0;

            foreach ($siswaChunks as $chunkIndex => $chunk) {
                DB::beginTransaction();

                try {
                    $batchResult = $pesertaDidikSync->sync($chunk, $semester, $this->seenNis);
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
                $archiveResult = $pesertaDidikSync->archiveUnlisted(
                    $siswaResult['existing_dapodik_ids'] ?? [],
                    $gtkResult['existing_dapodik_ids'] ?? [],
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

    // ─── PRIVATE: HELPERS ─────────────────────────────────────

    private function ensureSemester(string $semesterId): Semester
    {
        $year = (int) mb_substr($semesterId, 0, 4);
        $semesterDigit = (int) mb_substr($semesterId, -1);

        // Konvensi kode semester Dapodik/e-Rapor Indonesia: 4 digit pertama adalah
        // tahun awal ajaran (mis. 20251 = 2025/2026 ganjil, 20252 = 2025/2026 genap).
        $tahunAjaran = $year.'/'.($year + 1);
        $namaSemester = $semesterDigit === 2 ? 'genap' : 'ganjil';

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
}
