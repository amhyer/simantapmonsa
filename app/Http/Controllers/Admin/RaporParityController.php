<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CatatanWali;
use App\Models\NilaiErapot;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Models\StatusNilai;
use App\Models\User;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fitur parity e-Rapor SD 2025.1 di sisi admin:
 * - Catatan wali kelas per semester + sikap spiritual/sosial (P3)
 * - Pemantauan status kirim nilai guru ke wali kelas
 */
class RaporParityController extends Controller
{
    private function periode(Request $request): array
    {
        $periode = app(SemesterAktifService::class)->currentPeriode();
        $tahunAjaran = trim((string) $request->query('tahun_ajaran', $periode['tahun_ajaran'] ?? date('Y').'/'.(date('Y') + 1)));
        $semester = (string) $request->query('semester', $periode['semester'] ?? 'Ganjil');
        if (! in_array($semester, ['Ganjil', 'Genap'], true)) {
            $semester = 'Ganjil';
        }

        return [$tahunAjaran, $semester];
    }

    public function catatanSikap(Request $request)
    {
        [$tahunAjaran, $semester] = $this->periode($request);

        $kelasList = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $kelas = (string) $request->query('kelas', '');
        if ($kelas === '' || ! $kelasList->contains($kelas)) {
            $kelas = (string) ($kelasList->first() ?? '');
        }
        $cari = trim((string) $request->query('q', ''));

        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when($kelas !== '', fn ($q) => $q->where('kelas', $kelas))
            ->when($cari !== '', function ($q) use ($cari): void {
                $like = '%'.mb_strtolower($cari).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->whereRaw('LOWER(nama_peserta_didik) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(nis, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(nisn, '')) LIKE ?", [$like]);
                });
            })
            ->orderBy('nama_peserta_didik')
            ->get();

        $siswaIds = $siswa->pluck('id');

        $catatan = $siswaIds->isEmpty()
            ? collect()
            : CatatanWali::whereIn('siswa_id', $siswaIds)
                ->where('semester', $semester)
                ->where('tahun_ajaran', $tahunAjaran)
                ->get()
                ->keyBy('siswa_id');

        $sikap = $siswaIds->isEmpty()
            ? collect()
            : SikapSiswa::whereIn('siswa_id', $siswaIds)
                ->where('semester', $semester)
                ->where('tahun_ajaran', $tahunAjaran)
                ->get()
                ->keyBy('siswa_id');

        $tanpaCatatan = $siswa->filter(fn ($s) => trim((string) ($catatan->get($s->id)?->catatan ?? '')) === '')->count();
        $tanpaSikap = $siswa->filter(fn ($s) => $sikap->get($s->id) === null)->count();
        $predikatList = SikapSiswa::predikatList();

        return view('admin.rapor.catatan-sikap', compact(
            'kelasList', 'kelas', 'cari', 'tahunAjaran', 'semester',
            'siswa', 'catatan', 'sikap', 'tanpaCatatan', 'tanpaSikap', 'predikatList'
        ));
    }

    public function simpanCatatanSikap(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'nullable|string|max:50',
            'semester' => 'required|in:Ganjil,Genap',
            'tahun_ajaran' => 'required|string|max:9',
            'catatan' => 'nullable|array',
            'catatan.*' => 'nullable|string|max:1000',
            'sikap' => 'nullable|array',
            'sikap.*.spiritual_predikat' => 'nullable|in:Sangat Baik,Baik,Cukup,Perlu Bimbingan',
            'sikap.*.spiritual_deskripsi' => 'nullable|string|max:500',
            'sikap.*.sosial_predikat' => 'nullable|in:Sangat Baik,Baik,Cukup,Perlu Bimbingan',
            'sikap.*.sosial_deskripsi' => 'nullable|string|max:500',
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        $siswaIds = collect(array_keys($validated['catatan'] ?? []))
            ->merge(array_keys($validated['sikap'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $diizinkan = Siswa::query()
            ->whereIn('id', $siswaIds)
            ->when(trim((string) ($validated['kelas'] ?? '')) !== '', fn ($q) => $q->where('kelas', $validated['kelas']))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        DB::transaction(function () use ($validated, $diizinkan): void {
            foreach ($validated['catatan'] ?? [] as $siswaId => $teks) {
                $id = (int) $siswaId;
                if (! isset($diizinkan[$id])) {
                    continue;
                }
                CatatanWali::updateOrCreate(
                    [
                        'siswa_id' => $id,
                        'semester' => $validated['semester'],
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                    ],
                    [
                        'catatan' => trim((string) $teks) !== '' ? trim((string) $teks) : null,
                        'updated_by' => auth()->id(),
                    ]
                );
            }

            foreach ($validated['sikap'] ?? [] as $siswaId => $row) {
                $id = (int) $siswaId;
                if (! isset($diizinkan[$id])) {
                    continue;
                }
                $spiritual = $row['spiritual_predikat'] ?? null;
                $sosial = $row['sosial_predikat'] ?? null;
                if ($spiritual === null && $sosial === null) {
                    continue;
                }
                SikapSiswa::updateOrCreate(
                    [
                        'siswa_id' => $id,
                        'semester' => $validated['semester'],
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                    ],
                    [
                        'spiritual_predikat' => $spiritual,
                        'spiritual_deskripsi' => trim((string) ($row['spiritual_deskripsi'] ?? '')) ?: null,
                        'sosial_predikat' => $sosial,
                        'sosial_deskripsi' => trim((string) ($row['sosial_deskripsi'] ?? '')) ?: null,
                        'updated_by' => auth()->id(),
                    ]
                );
            }
        });

        return redirect()->route('admin.rapor.catatan-sikap', [
            'kelas' => $validated['kelas'] ?? null,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Catatan wali kelas dan sikap siswa berhasil disimpan.');
    }

    public function statusNilai(Request $request)
    {
        [$tahunAjaran, $semester] = $this->periode($request);

        $kelasFilter = trim((string) $request->query('kelas', ''));
        $guruFilter = (int) $request->query('guru_id', 0);
        $statusFilter = (string) $request->query('status', '');

        $nilai = NilaiErapot::query()
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->when($kelasFilter !== '', fn ($q) => $q->where('kelas', $kelasFilter))
            ->when($guruFilter > 0, fn ($q) => $q->where('guru_id', $guruFilter))
            ->whereNotNull('nilai_akhir')
            ->get(['guru_id', 'mata_pelajaran', 'kelas', 'siswa_id']);

        $statusRows = StatusNilai::query()
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get();

        $grupNilai = $nilai->groupBy(fn ($n) => $n->guru_id.'|'.$n->mata_pelajaran.'|'.$n->kelas);
        $statusMap = $statusRows->keyBy(fn ($s) => $s->guru_id.'|'.$s->mata_pelajaran.'|'.$s->kelas);

        $gabungan = $grupNilai->keys()
            ->merge($statusMap->keys())
            ->unique()
            ->values();

        $guruMap = User::query()
            ->whereIn('id', $gabungan->map(fn ($k) => (int) explode('|', $k)[0])->unique())
            ->get()
            ->keyBy('id');

        $kelasList = $nilai->pluck('kelas')->filter()->unique()->sort()->values();
        $totalKelas = Siswa::query()
            ->where('aktif', true)
            ->whereIn('kelas', $kelasList)
            ->selectRaw('kelas, count(*) as total')
            ->groupBy('kelas')
            ->pluck('total', 'kelas');

        $rows = $gabungan->map(function (string $key) use ($grupNilai, $statusMap, $guruMap, $totalKelas, $kelasFilter, $guruFilter) {
            [$guruId, $mapel, $kelas] = explode('|', $key, 3);
            if ($kelasFilter !== '' && $kelas !== $kelasFilter) {
                return null;
            }
            if ($guruFilter > 0 && (int) $guruId !== $guruFilter) {
                return null;
            }

            $baris = $grupNilai->get($key, collect());
            $status = $statusMap->get($key);
            $total = (int) ($totalKelas[$kelas] ?? 0);
            $terisi = $baris->pluck('siswa_id')->unique()->count();

            return [
                'guru' => $guruMap->get((int) $guruId),
                'guru_id' => (int) $guruId,
                'mata_pelajaran' => $mapel,
                'kelas' => $kelas,
                'terisi' => $terisi,
                'total' => $total,
                'persen' => $total > 0 ? round($terisi / $total * 100, 1) : 0,
                'status' => $status,
                'terkirim' => $status?->terkirim() ?? false,
                'terkirim_at' => $status?->terkirim_at,
            ];
        })->filter()->values();

        if ($statusFilter === 'terkirim') {
            $rows = $rows->where('terkirim', true)->values();
        } elseif ($statusFilter === 'belum') {
            $rows = $rows->where('terkirim', false)->values();
        }

        $guruList = User::query()
            ->whereIn('id', $nilai->pluck('guru_id')->filter()->unique())
            ->orderBy('nama_lengkap')
            ->get();

        $rekap = [
            'total' => $rows->count(),
            'terkirim' => $rows->where('terkirim', true)->count(),
            'belum' => $rows->where('terkirim', false)->count(),
            'lengkap' => $rows->where('persen', '>=', 100)->count(),
        ];

        return view('admin.penilaian.status-nilai', compact(
            'rows', 'kelasList', 'kelasFilter', 'guruList', 'guruFilter',
            'statusFilter', 'tahunAjaran', 'semester', 'rekap'
        ));
    }

    public function riwayatDeskripsi(Request $request)
    {
        $kelasList = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $kelas = (string) $request->query('kelas', '');
        $cari = trim((string) $request->query('q', ''));

        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when($kelas !== '', fn ($q) => $q->where('kelas', $kelas))
            ->when($cari !== '', function ($q) use ($cari): void {
                $like = '%'.mb_strtolower($cari).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->whereRaw('LOWER(nama_peserta_didik) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(COALESCE(nis, '')) LIKE ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(nisn, '')) LIKE ?", [$like]);
                });
            })
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas']);

        $ringkasan = $siswa->isEmpty()
            ? collect()
            : NilaiErapot::query()
                ->whereIn('siswa_id', $siswa->pluck('id'))
                ->whereNotNull('deskripsi_capaian')
                ->where('deskripsi_capaian', '!=', '')
                ->selectRaw('siswa_id, count(*) as total, count(distinct tahun_ajaran) as periode')
                ->groupBy('siswa_id')
                ->get()
                ->keyBy('siswa_id');

        return view('admin.rapor.riwayat-deskripsi', compact(
            'kelasList', 'kelas', 'cari', 'siswa', 'ringkasan'
        ));
    }

    public function riwayatDeskripsiSiswa(Siswa $siswa)
    {
        $nilai = NilaiErapot::query()
            ->where('siswa_id', $siswa->id)
            ->whereNotNull('deskripsi_capaian')
            ->where('deskripsi_capaian', '!=', '')
            ->orderBy('tahun_ajaran')
            ->orderBy('semester')
            ->orderBy('mata_pelajaran')
            ->get();

        $deskripsi = $nilai->groupBy(fn ($n) => trim((string) $n->tahun_ajaran).' — Semester '.trim((string) $n->semester));

        $catatan = CatatanWali::query()
            ->where('siswa_id', $siswa->id)
            ->orderBy('tahun_ajaran')
            ->orderBy('semester')
            ->get()
            ->keyBy(fn ($c) => trim((string) $c->tahun_ajaran).'|'.mb_strtolower(trim((string) $c->semester)));

        return view('admin.rapor.riwayat-deskripsi-siswa', compact('siswa', 'deskripsi', 'catatan'));
    }

    public function batalStatusNilai(StatusNilai $status)
    {
        $status->update([
            'status' => 'draft',
            'terkirim_at' => null,
            'updated_by' => auth()->id(),
        ]);

        return back()->with('success', 'Status kiriman nilai dibuka kembali menjadi draft. Guru dapat memperbarui nilai.');
    }
}
