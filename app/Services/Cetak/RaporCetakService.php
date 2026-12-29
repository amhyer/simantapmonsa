<?php

namespace App\Services\Cetak;

use App\Models\Catatan;
use App\Models\Ekstrakurikuler;
use App\Models\Kehadiran;
use App\Models\KenaikanKelas;
use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\P5Penilaian;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Services\SemesterAktifService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyusun payload lengkap satu lembar rapor siswa (format e-Rapor SD)
 * agar `CetakController` tetap ramping dan logika pengelompokan mapel,
 * kehadiran per semester, kokurikuler, ekskul, serta penandatangan dapat
 * dipakai ulang oleh cetak per siswa maupun cetak 1 kelas sekaligus.
 */
class RaporCetakService
{
    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $raporConfig
     * @return array<string, mixed>
     */
    public function resolvePrintOptions(array $validated, array $raporConfig): array
    {
        return [
            'kertas' => $validated['kertas'] ?? ($raporConfig['ukuran_kertas'] ?? 'A4'),
            'margin_kiri' => (float) ($validated['margin_kiri'] ?? 15),
            'margin_kanan' => (float) ($validated['margin_kanan'] ?? 15),
            'margin_atas' => (float) ($validated['margin_atas'] ?? (($raporConfig['margin_atas_cm'] ?? 1.5) * 10)),
            'margin_bawah' => (float) ($validated['margin_bawah'] ?? 12),
            'posisi_ttd_ks' => $validated['posisi_ttd_ks'] ?? 'sejajar',
            'tampil_ttd' => ($validated['tampil_ttd'] ?? '1') === '1',
            'tampil_wali' => ($validated['tampil_wali'] ?? '1') === '1',
        ];
    }

    /**
     * Daftar seluruh Tahun Ajaran yang sudah di-generate di tabel semesters maupun nilai_erapor.
     *
     * @return Collection<int, string>
     */
    public function daftarTahunAjaran(?string $ensureIncluded = null): Collection
    {
        $years = collect();

        if (Schema::hasTable('semesters')) {
            $years = $years->merge(
                Semester::query()->whereNotNull('tahun_ajaran')->pluck('tahun_ajaran')
            );
        }

        if (Schema::hasTable('nilai_erapor')) {
            $years = $years->merge(
                NilaiErapot::query()->whereNotNull('tahun_ajaran')->distinct()->pluck('tahun_ajaran')
            );
        }

        if ($ensureIncluded !== null && trim($ensureIncluded) !== '') {
            $years->push(trim($ensureIncluded));
        }

        $cleaned = $years
            ->map(fn ($y) => trim((string) $y))
            ->filter(fn (string $y) => $y !== '')
            ->unique()
            ->sortDesc()
            ->values();

        if ($cleaned->isEmpty()) {
            $yr = (int) date('Y');
            $cleaned->push($yr.'/'.($yr + 1));
        }

        return $cleaned;
    }

    /**
     * Tentukan Tahun Ajaran & Semester default dari data nilai terakhir / semester terbaru sekolah.
     *
     * @return array{tahun_ajaran: string, semester: string}
     */
    public function periodeDefault(): array
    {
        $periodeAktif = app(SemesterAktifService::class)->currentPeriode();
        if ($periodeAktif !== null) {
            return $periodeAktif;
        }

        if (Schema::hasTable('nilai_erapor')) {
            $latestNilai = NilaiErapot::query()
                ->whereNotNull('tahun_ajaran')
                ->whereNotNull('semester')
                ->orderByDesc('tahun_ajaran')
                ->orderByDesc('id')
                ->first(['tahun_ajaran', 'semester']);

            if ($latestNilai && ! empty($latestNilai->tahun_ajaran)) {
                return [
                    'tahun_ajaran' => trim((string) $latestNilai->tahun_ajaran),
                    'semester' => stripos((string) $latestNilai->semester, 'genap') !== false ? 'Genap' : 'Ganjil',
                ];
            }
        }

        $yr = (int) date('Y');

        return [
            'tahun_ajaran' => $yr.'/'.($yr + 1),
            'semester' => 'Ganjil',
        ];
    }

    /**
     * Daftar kelas reguler (menyaring keluar rombel ekstrakurikuler seperti Futsal/Seni Tari/Pramuka)
     * yang relevan dengan Tahun Ajaran & Semester terpilih.
     *
     * @return Collection<int, string>
     */
    public function daftarKelasUntukPeriode(?string $tahunAjaran = null, ?string $semester = null, ?string $ensureKelas = null): Collection
    {
        $ekskulNames = $this->ekskulNamaMap();
        $candidates = collect();

        if ($tahunAjaran && $semester && Schema::hasTable('nilai_erapor')) {
            $nilaiKelas = NilaiErapot::query()
                ->where('tahun_ajaran', $tahunAjaran)
                ->semesterCaseInsensitive($semester)
                ->whereNotNull('kelas')
                ->distinct()
                ->pluck('kelas');
            $candidates = $candidates->merge($nilaiKelas);
        }

        if (Schema::hasTable('rombel')) {
            // Normalisasi jenis_rombel: sumbernya bisa "1"/"01"/"Reguler" (Dapodik/import manual).
            $rombelQ = Rombel::query()->where(function ($q) {
                $q->whereNull('jenis_rombel')
                    ->orWhereRaw("LOWER(TRIM(jenis_rombel)) IN ('1', '01', 'reguler')");
            });
            if ($tahunAjaran && $semester && Schema::hasTable('semesters')) {
                $semIds = Semester::query()
                    ->where('tahun_ajaran', $tahunAjaran)
                    ->whereRaw('LOWER(nama_semester) = ?', [mb_strtolower($semester)])
                    ->pluck('id')
                    ->all();
                if ($semIds !== []) {
                    $rombelQ->whereIn('semester_id', $semIds);
                }
            }
            $candidates = $candidates->merge($rombelQ->pluck('nama_rombel'));
        }

        if ($candidates->isEmpty()) {
            $candidates = $candidates->merge(
                Siswa::query()->where('aktif', true)->whereNotNull('kelas')->distinct()->pluck('kelas')
            );
        }

        $filtered = $candidates
            ->map(fn ($k) => trim((string) $k))
            ->filter(function (string $k) use ($ekskulNames): bool {
                if ($k === '') {
                    return false;
                }

                return ! isset($ekskulNames[mb_strtolower($k)]);
            })
            ->unique()
            ->values();

        // Singkirkan entri tingkat polos yatim (mis. "1".."12") bila sub-kelas reguler tingkat tsb ("1.A", "II .A") sudah ada,
        // kecuali user memang sedang membuka tingkat polos tersebut secara eksplisit.
        $filtered = $filtered->reject(function (string $k) use ($filtered, $ensureKelas): bool {
            if (! preg_match('/^([1-9]|1[0-2])$/', $k, $m)) {
                return false;
            }
            if (trim((string) $ensureKelas) === $k) {
                return false;
            }
            $grade = (int) $m[1];
            $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][$grade] ?? '';
            $subPattern = '/^(?:kelas\s*)?(?:'.$grade.($roman !== '' ? '|'.preg_quote($roman, '/') : '').')[\.\-\s]*[a-z]/i';

            return $filtered->contains(fn (string $other) => $other !== $k && (bool) preg_match($subPattern, $other));
        })->values();

        // Pertahankan kelas yang sedang dibuka hanya bila masih relevan dengan periode ini,
        // supaya kelas dari Tahun Ajaran/Semester sebelumnya tidak ikut terbawa di dropdown.
        $requested = trim((string) $ensureKelas);
        if ($requested !== '' && ! $filtered->contains($requested) && $this->kelasCocokDenganDaftar($requested, $filtered)) {
            $filtered->prepend($requested);
        }

        return $filtered->sortBy(fn (string $k) => $this->sortKeyKelas($k))->values();
    }

    /**
     * Ambil koleksi Siswa untuk kelas & periode rapor terpilih:
     * menggabungkan siswa dari rekaman NilaiErapot periode tersebut + siswa aktif kelas tersebut,
     * serta memperluas tingkat (mis. `kelas=1` -> `1.A`, `1.B`, `1-A`, `1-B`) atau variasi pemisah (`1-B` <-> `1.B`).
     *
     * @return Collection<int, Siswa>
     */
    public function siswaUntukKelasDanPeriode(string $kelas, ?string $tahunAjaran = null, ?string $semester = null): Collection
    {
        $kelasTrim = trim($kelas);
        if ($kelasTrim === '') {
            return collect();
        }

        $matchedKelasNames = [$kelasTrim];
        $cleanNoPrefix = (string) preg_replace('/^kelas\s+/i', '', $kelasTrim);
        if ($cleanNoPrefix !== '' && $cleanNoPrefix !== $kelasTrim) {
            $matchedKelasNames[] = $cleanNoPrefix;
        } else {
            $matchedKelasNames[] = 'Kelas '.$kelasTrim;
        }

        $siswaIds = $this->collectSiswaIdsByKelasNames($matchedKelasNames, $tahunAjaran, $semester);

        // Bila kelas berupa angka tingkat polos (mis. "1".."12") dan sekolah memiliki sub-kelas reguler tingkat tsb
        // (mis. 1.A, 1.B, 1-A, 1-B), gabungkan seluruh rombel reguler tingkat tersebut agar URL ?kelas=1 tetap utuh.
        if (preg_match('/^(?:kelas\s*)?([1-9]|1[0-2])$/i', $kelasTrim, $m)) {
            $grade = (int) $m[1];
            $gradeKelas = $this->findRegularClassesForGrade($grade, $tahunAjaran, $semester);
            $hasSubClasses = collect($gradeKelas)->contains(fn (string $k) => mb_strtolower($k) !== mb_strtolower($kelasTrim));
            if ($hasSubClasses || $siswaIds === []) {
                $siswaIds = array_values(array_unique(array_merge(
                    $siswaIds,
                    $this->collectSiswaIdsByKelasNames($gradeKelas, $tahunAjaran, $semester)
                )));
            }
        }

        // Bila masih kosong akibat beda tanda hubung (mis. "1-B" vs "1.B" atau "1 B"), cocokkan bentuk kanoniknya.
        if ($siswaIds === []) {
            $canonical = $this->canonicalKelasToken($cleanNoPrefix);
            if ($canonical !== '') {
                $equivalentNames = $this->findEquivalentClassNames($canonical, $tahunAjaran, $semester);
                if ($equivalentNames !== []) {
                    $siswaIds = $this->collectSiswaIdsByKelasNames($equivalentNames, $tahunAjaran, $semester);
                }
            }
        }

        if ($siswaIds === []) {
            return collect();
        }

        $query = Siswa::query()->whereIn('id', $siswaIds);
        if ($tahunAjaran && $semester) {
            $semLower = mb_strtolower($semester);
            $query->withCount([
                'nilaiErapot' => fn ($q) => $q
                    ->where('tahun_ajaran', $tahunAjaran)
                    ->semesterCaseInsensitive($semLower),
            ]);
        }

        return $query->orderBy('nama_peserta_didik')->get();
    }

    /**
     * @return array<string, bool>
     */
    private function ekskulNamaMap(): array
    {
        $map = [];
        if (Schema::hasTable('rombel')) {
            // Normalisasi jenis_rombel ekskul: "51"/"Ekskul"/"Ekstrakurikuler" (beda kapitalisasi/spasi).
            $ekskulRombel = Rombel::query()
                ->whereRaw("LOWER(TRIM(jenis_rombel)) IN ('51', 'ekskul', 'ekstrakurikuler', 'ekstra kurikuler')")
                ->pluck('nama_rombel');
            foreach ($ekskulRombel as $nm) {
                $k = mb_strtolower(trim((string) $nm));
                if ($k !== '') {
                    $map[$k] = true;
                }
            }
        }
        if (Schema::hasTable('ekstrakurikuler')) {
            foreach (Ekstrakurikuler::query()->pluck('nama') as $nm) {
                $k = mb_strtolower(trim((string) $nm));
                if ($k !== '') {
                    $map[$k] = true;
                }
            }
        }

        return $map;
    }

    /**
     * Apakah kelas yang diminta masih relevan dengan daftar kelas periode terpilih?
     * Mencakup variasi pemisah secara kanonik ("1-B" vs "1.B") dan tingkat polos yang
     * memiliki sub-kelas ("1" vs "1.A"/"I.A").
     *
     * @param  Collection<int, string>  $daftar
     */
    private function kelasCocokDenganDaftar(string $kelas, Collection $daftar): bool
    {
        if ($daftar->contains($kelas)) {
            return true;
        }

        $canonical = $this->canonicalKelasToken($kelas);
        if ($canonical !== '' && $daftar->contains(fn (string $k) => $this->canonicalKelasToken($k) === $canonical)) {
            return true;
        }

        if (preg_match('/^(?:kelas\s*)?([1-9]|1[0-2])$/i', $kelas, $m)) {
            $grade = (int) $m[1];
            $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][$grade] ?? '';
            $pattern = '/^(?:kelas\s*)?(?:'.$grade.($roman !== '' ? '|'.preg_quote($roman, '/') : '').')(?:$|[\.\-\s]+[a-z0-9])/i';

            return $daftar->contains(fn (string $k) => (bool) preg_match($pattern, $k));
        }

        return false;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function collectSiswaIdsByKelasNames(array $names, ?string $tahunAjaran, ?string $semester): array
    {
        $lowered = array_values(array_unique(array_map(fn (string $s) => mb_strtolower(trim($s)), $names)));
        if ($lowered === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($lowered), '?'));
        $ids = [];

        if ($tahunAjaran && $semester && Schema::hasTable('nilai_erapor')) {
            $eraporIds = NilaiErapot::query()
                ->where('tahun_ajaran', $tahunAjaran)
                ->semesterCaseInsensitive($semester)
                ->whereRaw("LOWER(TRIM(kelas)) IN ({$placeholders})", $lowered)
                ->distinct()
                ->pluck('siswa_id')
                ->all();
            $ids = array_merge($ids, $eraporIds);
        }

        $activeIds = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->whereRaw("LOWER(TRIM(kelas)) IN ({$placeholders})", $lowered)
            ->pluck('id')
            ->all();

        // Kolom `siswa.kelas` menunjuk kelas saat ini, yang bisa sudah berbeda dengan kelas
        // pada periode yang sedang dilihat (siswa naik kelas/pindah). Bila data nilai periode
        // mencatat siswa di kelas lain, jangan masukkan dia ke kohort kelas ini.
        if ($activeIds !== [] && $tahunAjaran && $semester && Schema::hasTable('nilai_erapor')) {
            $kelasLain = NilaiErapot::query()
                ->where('tahun_ajaran', $tahunAjaran)
                ->semesterCaseInsensitive($semester)
                ->whereIn('siswa_id', $activeIds)
                ->whereNotNull('kelas')
                ->whereRaw("LOWER(TRIM(kelas)) NOT IN ({$placeholders})", $lowered)
                ->distinct()
                ->pluck('siswa_id')
                ->all();

            if ($kelasLain !== []) {
                $activeIds = array_values(array_diff($activeIds, array_map('intval', $kelasLain)));
            }
        }

        return array_values(array_unique(array_map('intval', array_merge($ids, $activeIds))));
    }

    /**
     * Versi bulk dari {@see siswaUntukKelasDanPeriode()} untuk halaman kelengkapan:
     * satu query nilai periode + satu query siswa aktif untuk seluruh kelas sekaligus,
     * lalu dikelompokkan per kelas berdasarkan bentuk kanonik nama kelas.
     *
     * @param  Collection<int, string>  $kelasList
     * @return array<string, array<int, int>>
     */
    public function siswaIdsUntukDaftarKelas(Collection $kelasList, ?string $tahunAjaran = null, ?string $semester = null): array
    {
        $names = $kelasList
            ->map(fn ($k) => trim((string) $k))
            ->filter(fn (string $k) => $k !== '')
            ->unique()
            ->values();

        $hasil = [];
        foreach ($names as $nama) {
            $hasil[$nama] = [];
        }
        if ($names->isEmpty()) {
            return $hasil;
        }

        $namaPerKanonik = [];
        foreach ($names as $nama) {
            $namaPerKanonik[$this->canonicalKelasToken($nama)][] = $nama;
        }

        // Kelas menurut data periode: otoritatif untuk kohort historis.
        $kanonikPerSiswa = [];
        if ($tahunAjaran && $semester && Schema::hasTable('nilai_erapor')) {
            $baris = NilaiErapot::query()
                ->where('tahun_ajaran', $tahunAjaran)
                ->semesterCaseInsensitive($semester)
                ->whereNotNull('kelas')
                ->select('siswa_id', 'kelas')
                ->distinct()
                ->get();
            foreach ($baris as $row) {
                $kanonik = $this->canonicalKelasToken((string) $row->kelas);
                if ($kanonik !== '') {
                    $kanonikPerSiswa[(int) $row->siswa_id][$kanonik] = true;
                }
            }
        }

        $anggotaPerSiswa = [];
        // Siswa aktif hanya ikut bila kelas periodenya tidak tercatat berbeda.
        foreach (Siswa::query()->where('aktif', true)->whereNotNull('kelas')->get(['id', 'kelas']) as $siswa) {
            $kanonik = $this->canonicalKelasToken((string) $siswa->kelas);
            if ($kanonik === '') {
                continue;
            }
            if (isset($kanonikPerSiswa[(int) $siswa->id]) && ! isset($kanonikPerSiswa[(int) $siswa->id][$kanonik])) {
                continue;
            }
            $anggotaPerSiswa[(int) $siswa->id] = [$kanonik];
        }

        // Data nilai periode menang atas kelas aktif.
        foreach ($kanonikPerSiswa as $siswaId => $kanonikList) {
            $anggotaPerSiswa[$siswaId] = array_keys($kanonikList);
        }

        foreach ($anggotaPerSiswa as $siswaId => $kanonikList) {
            foreach ($kanonikList as $kanonik) {
                foreach ($namaPerKanonik[$kanonik] ?? [] as $nama) {
                    $hasil[$nama][] = $siswaId;
                }
            }
        }

        foreach ($hasil as $nama => $ids) {
            $hasil[$nama] = array_values(array_unique($ids));
        }

        return $hasil;
    }

    /**
     * @return array<int, string>
     */
    private function findRegularClassesForGrade(int $grade, ?string $tahunAjaran, ?string $semester): array
    {
        $roman = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'][$grade] ?? '';
        $pattern = '/^(?:kelas\s*)?(?:'.$grade.($roman !== '' ? '|'.preg_quote($roman, '/') : '').')(?:$|[\.\-\s]+[a-z0-9])/i';

        return $this->daftarKelasUntukPeriode($tahunAjaran, $semester)
            ->filter(fn (string $k) => (bool) preg_match($pattern, $k))
            ->values()
            ->all();
    }

    private function canonicalKelasToken(string $raw): string
    {
        $u = strtoupper(trim((string) preg_replace('/^kelas\s+/i', '', $raw)));
        $romanMap = ['XII' => '12', 'XI' => '11', 'X' => '10', 'IX' => '9', 'VIII' => '8', 'VII' => '7', 'VI' => '6', 'V' => '5', 'IV' => '4', 'III' => '3', 'II' => '2', 'I' => '1'];
        foreach ($romanMap as $rom => $num) {
            if (preg_match('/^'.$rom.'(?=[\.\-\s]|$)(.*)$/', $u, $m)) {
                $u = $num.$m[1];
                break;
            }
        }

        return (string) preg_replace('/[^A-Z0-9]/', '', $u);
    }

    /**
     * @return array<int, string>
     */
    private function findEquivalentClassNames(string $canonical, ?string $tahunAjaran, ?string $semester): array
    {
        $pool = collect();
        if ($tahunAjaran && $semester && Schema::hasTable('nilai_erapor')) {
            $pool = $pool->merge(
                NilaiErapot::query()
                    ->where('tahun_ajaran', $tahunAjaran)
                    ->semesterCaseInsensitive($semester)
                    ->whereNotNull('kelas')
                    ->distinct()
                    ->pluck('kelas')
            );
        }
        $pool = $pool->merge(Siswa::query()->where('aktif', true)->whereNotNull('kelas')->distinct()->pluck('kelas'));

        return $pool
            ->map(fn ($k) => trim((string) $k))
            ->filter(fn (string $k) => $k !== '' && $this->canonicalKelasToken($k) === $canonical)
            ->unique()
            ->values()
            ->all();
    }

    private function sortKeyKelas(string $kelas): string
    {
        $c = $this->canonicalKelasToken($kelas);
        if (preg_match('/^(\d+)(.*)$/', $c, $m)) {
            return str_pad($m[1], 2, '0', STR_PAD_LEFT).'-'.$m[2].'-'.$kelas;
        }

        return '99-'.$kelas;
    }

    /**
     * @return array<string, array{kelompok: string, urutan: int}>
     */
    public function loadMapelMetaMap(): array
    {
        if (! Schema::hasTable('mata_pelajaran')) {
            return [];
        }

        $map = [];
        foreach (MataPelajaran::all(['nama', 'kelompok', 'urutan']) as $m) {
            $klp = strtoupper(trim((string) ($m->kelompok ?: 'A')));
            if (! in_array($klp, ['A', 'B'], true)) {
                $klp = in_array($klp, ['L', 'MUATAN LOKAL', 'PILIHAN'], true) ? 'B' : 'A';
            }
            $map[mb_strtolower(trim((string) $m->nama))] = [
                'kelompok' => $klp,
                'urutan' => (int) ($m->urutan ?? 999),
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, array{kelompok: string, urutan: int}>  $mapelMetaMap
     * @return array<string, mixed>
     */
    public function buildRaporPayload(
        Siswa $siswa,
        string $semester,
        string $tahunAjaran,
        ?SekolahSettings $sekolah,
        array $mapelMetaMap,
    ): array {
        $nilaiRaw = NilaiErapot::where('siswa_id', $siswa->id)
            ->semesterCaseInsensitive($semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get();

        $nilai = $nilaiRaw->sortBy(function ($n) use ($mapelMetaMap) {
            $key = mb_strtolower(trim((string) $n->mata_pelajaran));
            $meta = $mapelMetaMap[$key] ?? ['kelompok' => 'A', 'urutan' => 999];

            return [$meta['kelompok'], $meta['urutan'] ?: 999, $key];
        })->values();

        $nilaiKelompok = ['A' => collect(), 'B' => collect()];
        foreach ($nilai as $n) {
            $key = mb_strtolower(trim((string) $n->mata_pelajaran));
            $klp = $mapelMetaMap[$key]['kelompok'] ?? 'A';
            $nilaiKelompok[$klp === 'B' ? 'B' : 'A']->push($n);
        }

        $hadir = $this->rekapKehadiranSemester($siswa->id, $semester, $tahunAjaran);
        $catatan = $this->catatanSemester($siswa->id, $semester, $tahunAjaran);

        $kokurikuler = P5Penilaian::where('siswa_id', $siswa->id)
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->orderByRaw("CASE WHEN tema = 'Kokurikuler Profil Lulusan' THEN 0 ELSE 1 END")
            ->get(['tema', 'dimensi', 'predikat', 'catatan']);

        $ekstrakurikuler = collect();
        if (Schema::hasTable('siswa_ekstrakurikuler') && Schema::hasTable('ekstrakurikuler')) {
            $ekstrakurikuler = DB::table('siswa_ekstrakurikuler')
                ->join('ekstrakurikuler', 'ekstrakurikuler.id', '=', 'siswa_ekstrakurikuler.ekstrakurikuler_id')
                ->where('siswa_ekstrakurikuler.siswa_id', $siswa->id)
                ->orderBy('ekstrakurikuler.nama')
                ->get(['ekstrakurikuler.nama', 'siswa_ekstrakurikuler.nilai', 'siswa_ekstrakurikuler.keterangan']);
        }

        $rata = $nilai->whereNotNull('nilai_akhir')->count()
            ? round($nilai->whereNotNull('nilai_akhir')->avg('nilai_akhir'), 2)
            : null;

        $ttdWaliMap = app(RaporMediaConfigService::class)->resolveTtdWaliMap($sekolah);
        // Ambil kelas yang paling banyak tercatat pada nilai periode ini (stabil terhadap urutan mapel),
        // lalu fallback ke kelas siswa saat data nilai tidak menyimpan kelas.
        $kelasDariNilai = $nilaiRaw->pluck('kelas')
            ->map(fn ($k) => trim((string) $k))
            ->filter(fn (string $k) => $k !== '')
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();
        $kelasRapor = $kelasDariNilai ?: $siswa->kelas;
        $rombel = $siswa->rombel_id
            ? Rombel::find($siswa->rombel_id, ['guru_id', 'tingkat'])
            : ($kelasRapor
                ? app(\App\Services\SemesterAktifService::class)
                    ->scope(Rombel::where('nama_rombel', $kelasRapor))
                    ->first(['guru_id', 'tingkat'])
                : null);
        // Hanya wali kelas yang ditugaskan pada rombel yang boleh tampil di tanda tangan rapor,
        // bukan guru mata pelajaran yang tidak diberi tugas sebagai wali kelas.
        $waliGuruId = $rombel !== null ? $rombel->guru_id : $siswa->guru_id;
        $waliUser = $waliGuruId ? User::find($waliGuruId, ['nama_lengkap', 'nip']) : null;
        $waliNama = $rombel !== null
            ? ($waliUser?->nama_lengkap ?: null)
            : ($waliUser?->nama_lengkap ?: ($siswa->nama_guru ?: null));
        $waliNip = $waliUser?->nip ?: null;
        $ttdWaliUri = $waliGuruId ? ($ttdWaliMap[(string) $waliGuruId] ?? null) : null;

        $kepsekNip = ($sekolah?->pengaturan ?? [])['nip_kepala_sekolah'] ?? null;

        $fase = $nilai->first()?->fase;
        if (! $fase) {
            $tingkatNum = (int) ($rombel?->tingkat ?: (preg_match('/(VI|6)/i', (string) $siswa->kelas) ? 6
                : (preg_match('/(V|5)/i', (string) $siswa->kelas) ? 5
                : (preg_match('/(IV|4)/i', (string) $siswa->kelas) ? 4
                : (preg_match('/(III|3)/i', (string) $siswa->kelas) ? 3
                : (preg_match('/(II|2)/i', (string) $siswa->kelas) ? 2 : 1))))));
            $fase = $tingkatNum <= 2 ? 'A' : ($tingkatNum <= 4 ? 'B' : 'C');
        }
        $isKelasAkhir = (int) ($rombel?->tingkat ?? 0) === 6 || (bool) preg_match('/^(kelas\s*)?(vi|6)\b/i', trim((string) $siswa->kelas));

        $naikKelas = $semester === 'Genap'
            ? KenaikanKelas::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('semester', $semester)
                ->first()
            : null;

        return compact(
            'siswa', 'nilai', 'nilaiKelompok', 'hadir', 'catatan',
            'kokurikuler', 'ekstrakurikuler', 'rata', 'ttdWaliUri',
            'waliNama', 'waliNip', 'kepsekNip', 'fase', 'isKelasAkhir', 'naikKelas'
        );
    }

    /**
     * @return array{S: int, I: int, A: int}
     */
    public function rekapKehadiran(int $siswaId): array
    {
        $counts = Kehadiran::where('siswa_id', $siswaId)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status')
            ->all();

        return [
            'S' => (int) ($counts['S'] ?? 0),
            'I' => (int) ($counts['I'] ?? 0),
            'A' => (int) ($counts['A'] ?? 0),
        ];
    }

    /**
     * Rekap ketidakhadiran (S/I/A) khusus semester & tahun ajaran terpilih;
     * fallback ke rekap keseluruhan jika data kehadiran hanya tercatat di luar rentang tanggal semester.
     *
     * @return array{S: int, I: int, A: int}
     */
    public function rekapKehadiranSemester(int $siswaId, string $semester, string $tahunAjaran): array
    {
        $yr = (int) substr($tahunAjaran, 0, 4);
        if ($yr >= 2000) {
            $isGenap = strtolower($semester) === 'genap';
            $semCode = $yr.($isGenap ? '2' : '1');
            $start = $isGenap ? ($yr + 1).'-01-01' : $yr.'-07-01';
            $end = $isGenap ? ($yr + 1).'-06-30' : $yr.'-12-31';

            $counts = Kehadiran::where('siswa_id', $siswaId)
                ->where(function ($q) use ($start, $end, $semCode) {
                    $q->whereBetween('tanggal', [$start, $end])
                        ->orWhere('keterangan', 'Rekap e-Rapor (.xsp) '.$semCode);
                })
                ->selectRaw('status, COUNT(*) as jumlah')
                ->groupBy('status')
                ->pluck('jumlah', 'status');

            if ($counts->isNotEmpty()) {
                return [
                    'S' => (int) ($counts['S'] ?? 0),
                    'I' => (int) ($counts['I'] ?? 0),
                    'A' => (int) ($counts['A'] ?? 0),
                ];
            }
        }

        return $this->rekapKehadiran($siswaId);
    }

    public function catatanSemester(int $siswaId, string $semester, string $tahunAjaran): ?Catatan
    {
        $yr = (int) substr($tahunAjaran, 0, 4);
        if ($yr >= 2000) {
            $isGenap = strtolower($semester) === 'genap';
            $start = $isGenap ? ($yr + 1).'-01-01' : $yr.'-07-01';
            $end = $isGenap ? ($yr + 1).'-06-30' : $yr.'-12-31';

            $scoped = Catatan::where('siswa_id', $siswaId)
                ->whereBetween('tanggal', [$start, $end])
                ->latest('tanggal')
                ->first(['catatan']);

            if ($scoped) {
                return $scoped;
            }
        }

        return Catatan::where('siswa_id', $siswaId)->latest('tanggal')->first(['catatan']);
    }
}
