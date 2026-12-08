<?php

namespace App\Services\Dapodik\Sync;

use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Support\InitialPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use function App\Services\Dapodik\combine_parent_name;
use function App\Services\Dapodik\normalize_string;
use function App\Services\Dapodik\resolve_nis;

class PesertaDidikSync
{
    /**
     * @param  array<int|string, bool>  $seenNis
     */
    public function sync(array $rows, Semester $semester, array &$seenNis = []): array
    {
        $result = [
            'berhasil' => 0,
            'gagal' => 0,
            'diperbarui' => 0,
            'dilewati' => 0,
            'existing_dapodik_ids' => [],
            'errors' => [],
        ];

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
                if (isset($seenNis[$nis])) {
                    $counter = 1;
                    while (isset($seenNis[$nis.'.'.$counter])) {
                        $counter++;
                    }
                    $nis = $nis.'.'.$counter;
                }
                $seenNis[$nis] = true;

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
                $jenisKelamin = self::mapGender($jkRaw);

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

    public function archiveUnlisted(
        array $currentSiswaDapodikIds,
        array $currentGtkDapodikIds,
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

    public static function mapGender(?string $jk): ?string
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
