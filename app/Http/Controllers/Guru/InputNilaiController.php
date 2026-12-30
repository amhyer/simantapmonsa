<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Kuis;
use App\Models\Nilai;
use App\Models\PengaturanGuru;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\NilaiService;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InputNilaiController extends Controller
{
    /**
     * Kosakata `jenis` yang valid — HARUS sama dengan enum kolom
     * `nilai.jenis` (migrasi create_nilai_table) dan dengan bobot di
     * App\Services\NilaiService, agar nilai tersimpan dan ikut dihitung.
     */
    private const JENIS_VALID = ['Tugas', 'Ulangan Harian', 'Praktik', 'PTS', 'PAS'];

    public function index(Request $request)
    {
        $user = Auth::user();
        $pengaturan = PengaturanGuru::where('guru_id', $user->id)->first();
        $kuis = Kuis::where('guru_id', $user->id)->orderByDesc('created_at')->get();

        $kelasList = Siswa::where('aktif', true)->whereNull('archived_at')
            ->distinct()->orderBy('kelas')->pluck('kelas')->filter()->values();
        $selectedKelas = $request->input('kelas')
            ?? Rombel::where('guru_id', $user->id)->value('nama_rombel')
            ?? $pengaturan?->kelas
            ?? $kelasList->first();

        $query = Siswa::where('aktif', true)->whereNull('archived_at');
        if ($selectedKelas) {
            $query->where('kelas', $selectedKelas);
        } else {
            $query->where('guru_id', $user->id);
        }
        $siswa = $query->orderBy('nama_peserta_didik')->get();
        if ($siswa->isEmpty()) {
            $siswa = Siswa::where('guru_id', $user->id)->orderBy('nama_peserta_didik')->get();
        }

        $semesterTerkunci = app(SemesterGuard::class)->isTerkunci();

        return view('guru.input-nilai.index', compact('siswa', 'pengaturan', 'kuis', 'kelasList', 'selectedKelas', 'semesterTerkunci'));
    }

    public function getNilai(Request $request): JsonResponse
    {
        $user = Auth::user();
        // Default & normalisasi jenis: 'UH' (nilai lama dari UI lama) dipetakan
        // ke 'Ulangan Harian' supaya cocok dengan enum DB.
        $jenis = $request->jenis === 'UH' ? 'Ulangan Harian' : ($request->jenis ?? 'Ulangan Harian');
        if (! in_array($jenis, self::JENIS_VALID, true)) {
            $jenis = 'Ulangan Harian';
        }
        $judul = $request->judul ?? '';

        $selectedKelas = $request->input('kelas')
            ?? Rombel::where('guru_id', $user->id)->value('nama_rombel')
            ?? PengaturanGuru::where('guru_id', $user->id)->value('kelas');

        $query = Siswa::where('aktif', true)->whereNull('archived_at');
        if ($selectedKelas) {
            $query->where('kelas', $selectedKelas);
        } else {
            $query->where('guru_id', $user->id);
        }
        $siswa = $query->orderBy('nama_peserta_didik')->get();
        if ($siswa->isEmpty()) {
            $siswa = Siswa::where('guru_id', $user->id)->orderBy('nama_peserta_didik')->get();
        }

        $nilaiData = app(SemesterAktifService::class)->scope(Nilai::where('guru_id', $user->id), 'nilai')
            ->where('jenis', $jenis)
            ->when($judul, fn ($q) => $q->where('judul_penilaian', $judul))
            ->get()
            ->keyBy('siswa_id');

        // Hoist: 1 query (cached) untuk semua baris, bukan 1 query per siswa.
        $kkm = getKKM($user->id);

        $result = $siswa->map(function ($s) use ($nilaiData, $kkm) {
            $n = $nilaiData->get($s->id);
            $nilai = $n ? $n->nilai : null;
            $predikat = $this->getPredikat($nilai, $kkm);
            $status = $nilai !== null ? ($nilai >= $kkm ? 'Tuntas' : 'Remidi') : '-';

            return [
                'siswa_id' => $s->id,
                'nama' => $s->nama_peserta_didik,
                'nis' => $s->nis,
                'nilai' => $nilai,
                'predikat' => $predikat,
                'status' => $status,
                'kkm' => $kkm,
            ];
        });

        return response()->json(['siswa' => $result]);
    }

    public function simpanNilai(Request $request): JsonResponse
    {
        $user = Auth::user();
        $tenantId = TenantContext::id() ?? $user?->tenant_id;
        $validated = $request->validate([
            // 'UH' diterima demi kompatibilitas UI lama, lalu dinormalkan.
            'jenis' => ['required', 'string', Rule::in([...self::JENIS_VALID, 'UH'])],
            'judul_penilaian' => 'nullable|string|max:255',
            'nilai' => 'required|array',
            'nilai.*.siswa_id' => ['required', 'integer', 'min:1'],
            'nilai.*.nilai' => 'nullable|numeric|between:0,100',
        ]);

        $studentIds = array_column($validated['nilai'], 'siswa_id');
        $schoolIds = Siswa::where('tenant_id', $tenantId)->whereIntegerInRaw('id', $studentIds)->pluck('id')->flip();
        foreach ($validated['nilai'] as $index => $item) {
            if (! $schoolIds->has((int) $item['siswa_id'])) {
                throw ValidationException::withMessages([
                    "nilai.$index.siswa_id" => 'Siswa tidak tersedia di sekolah ini.',
                ]);
            }
        }

        if ($request->filled('kelas') && Rombel::apakahTerkunciUntukKelas((string) $request->input('kelas'))) {
            return response()->json([
                'success' => false,
                'message' => 'Input nilai untuk kelas ini sedang dikunci oleh Admin Sekolah.',
            ], 423);
        }

        // Nilai masuk ke semester AKTIF; validasi cepat sebelum pre-read, lalu kunci
        // baris semester (`FOR SHARE`) di dalam transaksi tulis agar bebas TOCTOU.
        app(SemesterGuard::class)->assertTerbuka();

        $jenis = $validated['jenis'] === 'UH' ? 'Ulangan Harian' : $validated['jenis'];

        $saved = 0;
        $ownedSiswa = Siswa::where(function ($q) use ($user) {
            $q->where('guru_id', $user->id)
                ->orWhereNotNull('dapodik_id')
                ->orWhereNull('guru_id');
        })->where('tenant_id', $tenantId)->whereIntegerInRaw('id', $studentIds)->where('aktif', true)->whereNull('archived_at')->get(['id', 'nama_peserta_didik', 'kelas']);
        $ownedSiswaIds = $ownedSiswa->pluck('id')->toArray();
        $namaBySiswa = $ownedSiswa->pluck('nama_peserta_didik', 'id');
        $kelasBySiswa = $ownedSiswa->pluck('kelas', 'id');

        $classes = [];
        foreach ($validated['nilai'] as $item) {
            if ($item['nilai'] === null || $item['nilai'] === '') {
                continue;
            }
            $kelasSiswa = $kelasBySiswa[$item['siswa_id']] ?? null;
            if ($kelasSiswa) {
                $classes[$kelasSiswa] = $kelasSiswa;
            }
        }
        $lockedClass = Rombel::firstLockedClass(array_values($classes));
        if ($lockedClass !== null) {
            return response()->json([
                'success' => false,
                'message' => "Input nilai untuk kelas {$lockedClass} sedang dikunci oleh Admin Sekolah.",
            ], 423);
        }

        app(SemesterGuard::class)->dalamTransaksiTerbuka(function (?Semester $semesterTarget) use ($validated, $user, $ownedSiswaIds, $namaBySiswa, $jenis, &$saved) {
            $semesterTargetId = $semesterTarget?->id !== null ? (int) $semesterTarget->id : null;
            $judulPenilaian = $validated['judul_penilaian'] ?? '';
            $existingByStudent = Nilai::where('guru_id', $user->id)
                ->whereIntegerInRaw('siswa_id', $ownedSiswaIds)
                ->where('jenis', $jenis)
                ->where('judul_penilaian', $judulPenilaian)
                ->where(fn ($query) => $query->whereNull('semester_id')->orWhere('semester_id', $semesterTargetId))
                ->orderByRaw('CASE WHEN semester_id IS NULL THEN 1 ELSE 0 END')
                ->orderBy('id')->get()->unique('siswa_id')->keyBy('siswa_id');
            foreach ($validated['nilai'] as $item) {
                if ($item['nilai'] === null || $item['nilai'] === '') {
                    continue;
                }
                if (! in_array($item['siswa_id'], $ownedSiswaIds)) {
                    continue;
                }

                $kunci = [
                    'guru_id' => $user->id,
                    'siswa_id' => $item['siswa_id'],
                    'jenis' => $jenis,
                    'judul_penilaian' => $judulPenilaian,
                ];
                $nilaiBaru = [
                    'nilai' => $item['nilai'],
                    'mata_pelajaran' => $user->kelas_mata_pelajaran ?? 'Umum',
                    'nama_guru' => $user->nama_lengkap,
                    'nama_siswa' => $namaBySiswa[$item['siswa_id']] ?? '',
                    'tanggal' => now()->toDateString(),
                    'semester_id' => $semesterTargetId,
                ];

                // Baris dicocokkan per semester; baris lama tanpa semester_id (belum
                // di-backfill) diadopsi ke semester aktif alih-alih diduplikasi.
                $existing = $existingByStudent->get($item['siswa_id']);

                if ($existing !== null) {
                    $existing->update($nilaiBaru);
                } else {
                    $existingByStudent->put($item['siswa_id'], Nilai::create($kunci + $nilaiBaru));
                }
                $saved++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$saved} nilai berhasil disimpan.",
        ]);
    }

    public function pasteFromExcel(Request $request): JsonResponse
    {
        $request->validate(['data' => 'required|string|max:20000']);
        app(SemesterGuard::class)->assertTerbuka();

        $user = Auth::user();
        $lines = preg_split('/\r\n|\r|\n/', trim($request->data));
        // Batas pengaman: satu kelas tidak melebihi 1000 baris per paste.
        $lines = array_slice($lines, 0, 1000);

        // Peta siswa milik guru untuk pencocokan di server (hindari salah
        // tempel ke siswa guru lain / nama mirip). Kunci: NIS + nama lower.
        $milik = Siswa::where('guru_id', $user->id)
            ->get(['id', 'nis', 'nama_peserta_didik']);
        $byNis = [];
        $byNama = [];
        foreach ($milik as $s) {
            if ($s->nis) {
                $byNis[strtolower(trim($s->nis))] = $s->id;
            }
            $byNama[strtolower(trim($s->nama_peserta_didik))] = $s->id;
        }

        $results = [];
        foreach ($lines as $line) {
            $parts = preg_split('/[\t,;]/', trim($line));
            if (count($parts) < 2) {
                continue;
            }
            $nama = trim($parts[0]);
            $angka = trim($parts[1]);
            $nilai = is_numeric($angka) ? (float) $angka : null;
            if ($nilai !== null && ($nilai < 0 || $nilai > 100)) {
                $nilai = null;
            }

            // Urutan cocok: NIS persis -> nama persis -> nama mengandung.
            $siswaId = $byNis[strtolower($nama)] ?? $byNama[strtolower($nama)] ?? null;
            if ($siswaId === null && $nama !== '') {
                foreach ($byNama as $namaSiswa => $id) {
                    if (str_contains($namaSiswa, strtolower($nama)) || str_contains(strtolower($nama), $namaSiswa)) {
                        $siswaId = $id;
                        break;
                    }
                }
            }

            $results[] = [
                'nama' => $nama,
                'nilai' => $nilai,
                'siswa_id' => $siswaId,
                'cocok' => $siswaId !== null,
            ];
        }

        return response()->json(['parsed' => $results]);
    }

    private function getPredikat($nilai, $kkm = null)
    {
        if ($nilai === null) {
            return '-';
        }

        // Satu sumber kebenaran predikat: NilaiService (relatif terhadap KKM).
        return app(NilaiService::class)
            ->getPredikat($nilai, $kkm ?? getKKM())['huruf'] ?? '-';
    }
}
