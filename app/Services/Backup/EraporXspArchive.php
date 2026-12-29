<?php

namespace App\Services\Backup;

use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Operasi kriptografi AES-256-CTR, ekstraksi ZIP dua lapis, dan ekspor arsip `.xsp` e-Rapor SD.
 */
class EraporXspArchive
{
    /** Batas ukuran terurai satu entri ZIP .xsp (100 MB) — anti zip-bomb. */
    private const MAX_ENTRY_BYTES = 100 * 1024 * 1024;

    /** Batas akumulasi total byte terurai dalam satu arsip .xsp (256 MB) — anti aggregate zip-bomb. */
    public const MAX_TOTAL_BYTES = 256 * 1024 * 1024;

    /** Batas jumlah entri .enc dalam satu arsip .xsp. */
    private const MAX_ENTRIES = 1000;

    private function assertEntryWithinLimit(ZipArchive $zip, int $index): int
    {
        $stat = $zip->statIndex($index);
        $size = max(0, (int) ($stat['size'] ?? 0));
        if ($size > self::MAX_ENTRY_BYTES) {
            throw new RuntimeException('Entri arsip .xsp melebihi batas ukuran aman (100 MB). File kemungkinan rusak atau berbahaya.');
        }

        return $size;
    }

    public function keyBinary(?string $customKeyHex = null): string
    {
        $hex = trim((string) ($customKeyHex ?: config('simantap.erapor_xsp_key_hex', EraporXspBackupService::DEFAULT_KEY_HEX)));
        $bin = @hex2bin($hex);
        if ($bin === false || strlen($bin) !== 32) {
            throw new RuntimeException('Kunci enkripsi e-Rapor (.xsp) tidak valid (harus 32 byte / 64 hex karakter).');
        }

        return $bin;
    }

    public function decryptEntry(string $base64Content, ?string $keyBin = null): string
    {
        $key = $keyBin ?? $this->keyBinary();
        $raw = base64_decode(trim($base64Content), true);
        if ($raw === false || strlen($raw) <= 16) {
            throw new RuntimeException('Isi entri .enc bukan Base64 yang valid atau terlalu pendek.');
        }

        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CTR', $key, OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            throw new RuntimeException('Gagal mendekripsi entri .enc dengan AES-256-CTR.');
        }

        return $plain;
    }

    public function encryptEntry(string $plainJson, ?string $keyBin = null): string
    {
        $key = $keyBin ?? $this->keyBinary();
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plainJson, 'AES-256-CTR', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('Gagal mengenkripsi data ke format .enc.');
        }

        return base64_encode($iv.$cipher);
    }

    /**
     * @return array<string, array{entry: string, meta: array<string, mixed>, rows: array<int, array<string, mixed>>}>
     */
    public function extractTablesFromXsp(string $xspFilePath, ?string $keyBin = null, int $maxTotalBytes = self::MAX_TOTAL_BYTES): array
    {
        if (! is_file($xspFilePath)) {
            throw new RuntimeException('File .xsp tidak ditemukan.');
        }

        $key = $keyBin ?? $this->keyBinary();
        $zipOuter = new ZipArchive;
        if ($zipOuter->open($xspFilePath) !== true) {
            throw new RuntimeException('File .xsp bukan arsip ZIP yang valid.');
        }

        $tempInnerFile = null;
        $activeZip = $zipOuter;

        try {
            if ($zipOuter->numFiles === 1) {
                $firstName = (string) $zipOuter->getNameIndex(0);
                if (str_ends_with(strtolower($firstName), '.xsp') || str_ends_with(strtolower($firstName), '.zip')) {
                    $this->assertEntryWithinLimit($zipOuter, 0);
                    $innerBytes = $zipOuter->getFromIndex(0);
                    if ($innerBytes === false) {
                        throw new RuntimeException('Gagal membaca arsip lapis dalam pada file .xsp.');
                    }
                    $tempInnerFile = tempnam(sys_get_temp_dir(), 'xsp_inner_');
                    if ($tempInnerFile === false) {
                        throw new RuntimeException('Gagal menyiapkan file sementara untuk ekstraksi .xsp.');
                    }
                    file_put_contents($tempInnerFile, $innerBytes);
                    $zipInner = new ZipArchive;
                    if ($zipInner->open($tempInnerFile) !== true) {
                        throw new RuntimeException('Arsip lapis dalam .xsp rusak atau bukan ZIP valid.');
                    }
                    $activeZip = $zipInner;
                }
            }

            if ($activeZip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('Arsip .xsp memuat terlalu banyak entri (batas '.self::MAX_ENTRIES.').');
            }

            $tables = [];
            $totalUncompressedBytes = 0;
            for ($i = 0; $i < $activeZip->numFiles; $i++) {
                $entryName = (string) $activeZip->getNameIndex($i);
                if (str_ends_with($entryName, '/') || ! str_ends_with(strtolower($entryName), '.enc')) {
                    continue;
                }

                $declaredSize = $this->assertEntryWithinLimit($activeZip, $i);
                if (($totalUncompressedBytes + $declaredSize) > $maxTotalBytes) {
                    throw new RuntimeException('Total ukuran isi arsip .xsp melebihi batas aman agregat. File kemungkinan rusak atau berbahaya.');
                }

                $encContent = $activeZip->getFromIndex($i);
                if ($encContent === false || trim($encContent) === '') {
                    continue;
                }

                $actualSize = strlen($encContent);
                if ($actualSize > self::MAX_ENTRY_BYTES) {
                    throw new RuntimeException('Entri arsip .xsp melebihi batas ukuran aman (100 MB). File kemungkinan rusak atau berbahaya.');
                }

                $totalUncompressedBytes += $actualSize;
                if ($totalUncompressedBytes > $maxTotalBytes) {
                    throw new RuntimeException('Total ukuran isi arsip .xsp melebihi batas aman agregat. File kemungkinan rusak atau berbahaya.');
                }

                $plain = $this->decryptEntry($encContent, $key);
                $decoded = json_decode($plain, true);
                if (! is_array($decoded) || empty($decoded[0]) || ! is_array($decoded[0])) {
                    continue;
                }

                $envelope = $decoded[0];
                $tableName = strtolower(trim((string) ($envelope['tabel'] ?? $entryName)));
                $rows = is_array($envelope['data'] ?? null) ? $envelope['data'] : [];
                unset($envelope['data']);

                $tables[$tableName] = [
                    'entry' => $entryName,
                    'meta' => $envelope,
                    'rows' => $rows,
                ];
            }

            if ($tables === []) {
                throw new RuntimeException('Tidak ada entri bcke_*.enc yang dapat didekripsi dari file .xsp.');
            }

            return $tables;
        } finally {
            if ($activeZip !== $zipOuter) {
                $activeZip->close();
            }
            $zipOuter->close();
            if ($tempInnerFile !== null && is_file($tempInnerFile)) {
                @unlink($tempInnerFile);
            }
        }
    }

    public function exportToXsp(?int $tenantId = null, ?string $outputPath = null): string
    {
        $tenantId = $tenantId ?? auth()->user()?->tenant_id ?? TenantContext::id();
        $sekolah = SekolahSettings::withoutGlobalScope(TenantScope::class)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->first();

        $npsn = trim((string) ($sekolah?->npsn ?: '40313912'));
        $idSekolah = (string) Str::uuid();
        $semesters = Semester::withoutGlobalScope(TenantScope::class)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->orderBy('semester_id')
            ->get();

        $latestSemCode = (string) ($semesters->last()?->semester_id ?: (date('Y').'2'));
        $latestTahun = substr($latestSemCode, 0, 4);

        $semRows = $semesters->map(fn (Semester $s) => [
            'semester_id' => $s->semester_id,
            'tahun_ajaran_id' => substr((string) $s->tahun_ajaran, 0, 4),
            'nama_semester' => $s->tahun_ajaran.' '.$s->nama_semester,
            'semester' => strtolower($s->nama_semester) === 'genap' ? '2' : '1',
            'periode_aktif' => $s->semester_id === $latestSemCode ? '1' : '0',
            'tanggal_mulai' => now()->startOfYear()->toDateString(),
            'tanggal_selesai' => now()->endOfYear()->toDateString(),
        ])->values()->all();

        $sekolahRows = [[
            'sekolah_id' => $idSekolah,
            'nama' => $sekolah?->nama_sekolah ?? 'SIMANTAP Sekolah',
            'npsn' => $npsn,
            'alamat' => $sekolah?->alamat ?? '',
            'kd_pos' => $sekolah?->kode_pos ?? '',
            'telepon' => $sekolah?->telepon ?? '',
            'kecamatan' => $sekolah?->kecamatan ?? '',
            'kab_kota' => $sekolah?->kota ?? '',
            'propinsi' => $sekolah?->provinsi ?? '',
            'website' => $sekolah?->website ?? '',
            'email' => $sekolah?->email ?? '',
            'nm_kepsek' => $sekolah?->kepala_sekolah ?? '',
            'jenjang' => $sekolah?->jenjang ?? 'SD',
        ]];

        $ptkRows = Ptk::withoutGlobalScope('schoolOwnership')
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get()
            ->map(fn (Ptk $p) => [
                'ptk_id' => $p->dapodik_id ?: (string) Str::uuid(),
                'nama' => $p->nama,
                'nip' => $p->nip,
                'nuptk' => $p->nuptk,
                'jenis_kelamin' => $p->jk ?? 'L',
                'jenis_ptk_id' => '92',
            ])->values()->all();

        $siswaList = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get();

        $siswaIdToUuid = [];
        $siswaRows = [];
        foreach ($siswaList as $s) {
            $pdUuid = $s->dapodik_id ?: (string) $s->uuid;
            $siswaIdToUuid[$s->id] = $pdUuid;
            $siswaRows[] = [
                'peserta_didik_id' => $pdUuid,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'nm_siswa' => $s->nama_peserta_didik,
                'tempat_lahir' => $s->tempat_lahir,
                'tanggal_lahir' => $s->tanggal_lahir?->format('Y-m-d'),
                'jenis_kelamin' => $s->jenis_kelamin ?? 'L',
                'agama' => $s->agama ?? 'Islam',
                'alamat_siswa' => $s->alamat,
                'telepon_siswa' => $s->telepon,
                'nm_ayah' => $s->nama_orang_tua,
            ];
        }

        $mapelList = MataPelajaran::withoutGlobalScope(TenantScope::class)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get();

        $mapelNameToCode = [];
        $mapelRows = [];
        foreach ($mapelList as $idx => $m) {
            $code = $m->kode ?: (string) (100000000 + $idx + 1);
            $mapelNameToCode[$m->nama] = $code;
            $mapelRows[] = [
                'mata_pelajaran_id' => $code,
                'nm_mapel' => $m->nama,
                'nm_lokal' => $m->nama,
                'kelompok' => $m->kelompok ?: 'A',
                'urut_rapor' => (string) ($m->urutan ?: ($idx + 1)),
            ];
        }

        $nilaiList = NilaiErapot::withoutGlobalScope(TenantScope::class)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get();

        $nilaiRows = [];
        $deskripsiRows = [];
        foreach ($nilaiList as $n) {
            $pdUuid = $siswaIdToUuid[$n->siswa_id] ?? null;
            if (! $pdUuid) {
                continue;
            }
            $kdMapel = $mapelNameToCode[$n->mata_pelajaran] ?? $n->mata_pelajaran;
            $yr = substr((string) $n->tahun_ajaran, 0, 4);
            $smtNum = strtolower((string) $n->semester) === 'genap' ? '2' : '1';
            $semCode = $yr.$smtNum;

            $nilaiRows[] = [
                'id_nilai_akhir' => (string) ($n->uuid ?: Str::uuid()),
                'anggota_rombel_id' => (string) Str::uuid(),
                'peserta_didik_id' => $pdUuid,
                'mata_pelajaran_id' => $kdMapel,
                'semester_id' => $semCode,
                'semester' => $smtNum,
                'nilai_peng' => (string) round((float) $n->nilai_akhir),
                'predikat_peng' => $n->predikat,
            ];

            if (! empty($n->deskripsi_capaian)) {
                $deskripsiRows[] = [
                    'deskripsi_id' => (string) Str::uuid(),
                    'peserta_didik_id' => $pdUuid,
                    'mata_pelajaran_id' => $kdMapel,
                    'semester_id' => $semCode,
                    'semester' => $smtNum,
                    'deskripsi_peng_m' => $n->deskripsi_capaian,
                ];
            }
        }

        $entries = [
            1 => ['nm_tabel' => 'semester', 'tabel' => 'public.semester', 'data' => $semRows],
            2 => ['nm_tabel' => 'tabel sekolah', 'tabel' => 'public.tabel_sekolah', 'data' => $sekolahRows],
            3 => ['nm_tabel' => 'tabel ptk', 'tabel' => 'public.tabel_ptk', 'data' => $ptkRows],
            6 => ['nm_tabel' => 'tabel siswa', 'tabel' => 'public.tabel_siswa', 'data' => $siswaRows],
            12 => ['nm_tabel' => 'tabel mapel', 'tabel' => 'public.tabel_mapel', 'data' => $mapelRows],
            29 => ['nm_tabel' => 'tabel nilaiakhir', 'tabel' => 'public.tabel_nilaiakhir', 'data' => $nilaiRows],
            40 => ['nm_tabel' => 'tabel deskripsi', 'tabel' => 'public.tabel_deskripsi', 'data' => $deskripsiRows],
        ];

        $key = $this->keyBinary();
        $innerTemp = tempnam(sys_get_temp_dir(), 'erapor_inner_');
        if ($innerTemp === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk ekspor .xsp.');
        }

        $outerPath = $outputPath ?: (sys_get_temp_dir().DIRECTORY_SEPARATOR."{$npsn}{$latestSemCode}".date('Ymd')."_{$latestSemCode}.xsp");

        try {
            $zipInner = new ZipArchive;
            if ($zipInner->open($innerTemp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat arsip ZIP lapis dalam untuk .xsp.');
            }

            foreach ($entries as $idx => $spec) {
                $envelope = [[
                    'id_sekolah' => $idSekolah,
                    'nm_tabel' => $spec['nm_tabel'],
                    'semester' => $latestSemCode,
                    'tahun' => $latestTahun,
                    'tabel' => $spec['tabel'],
                    'jumlah' => count($spec['data']),
                    'data' => $spec['data'],
                ]];
                $plainJson = json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                $enc = $this->encryptEntry((string) $plainJson, $key);
                $zipInner->addFromString("bcke_{$idx}.enc", $enc);
            }
            $zipInner->close();

            $zipOuter = new ZipArchive;
            if ($zipOuter->open($outerPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat file akhir .xsp.');
            }
            $zipOuter->addFile($innerTemp, 'file_hasilbackuprsp.xsp');
            $zipOuter->close();

            return $outerPath;
        } finally {
            if (is_file($innerTemp)) {
                @unlink($innerTemp);
            }
        }
    }
}
