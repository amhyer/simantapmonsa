<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\NilaiErapot;
use App\Models\Rombel;
use App\Models\Siswa;
use App\Models\StatusNilai;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Alur "Kirim Nilai" guru mapel ke wali kelas (parity e-Rapor SD 2025.1).
 *
 * Status tidak mencampur kolom `nilai_erapor.terkirim_erapor` yang dipakai
 * sinkronisasi Dapodik; tabel `status_nilai` berdiri sendiri per
 * guru + mata pelajaran + kelas + periode.
 */
class StatusNilaiController extends Controller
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

    public function index(Request $request)
    {
        [$tahunAjaran, $semester] = $this->periode($request);
        $guru = auth()->user();

        $nilai = NilaiErapot::query()
            ->where('guru_id', $guru->id)
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->whereNotNull('nilai_akhir')
            ->get(['kelas', 'mata_pelajaran', 'siswa_id']);

        $statusMap = StatusNilai::query()
            ->where('guru_id', $guru->id)
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->get()
            ->keyBy(fn ($s) => $s->kelas.'|'.$s->mata_pelajaran);

        $grup = $nilai->groupBy(fn ($n) => $n->kelas.'|'.$n->mata_pelajaran);
        $kunci = $grup->keys()->merge($statusMap->keys())->unique()->values();

        $kelasTerlibat = $kunci->map(fn ($k) => explode('|', $k, 2)[0])->unique()->values();
        $totalKelas = Siswa::query()
            ->where('aktif', true)
            ->whereIn('kelas', $kelasTerlibat)
            ->selectRaw('kelas, count(*) as total')
            ->groupBy('kelas')
            ->pluck('total', 'kelas');

        $rows = $kunci->map(function (string $key) use ($grup, $statusMap, $totalKelas) {
            [$kelas, $mapel] = explode('|', $key, 2);
            $baris = $grup->get($key, collect());
            $status = $statusMap->get($key);
            $total = (int) ($totalKelas[$kelas] ?? 0);
            $terisi = $baris->pluck('siswa_id')->unique()->count();

            return [
                'kelas' => $kelas,
                'mata_pelajaran' => $mapel,
                'terisi' => $terisi,
                'total' => $total,
                'persen' => $total > 0 ? round($terisi / $total * 100, 1) : 0,
                'lengkap' => $total > 0 && $terisi >= $total,
                'status' => $status,
                'terkirim' => $status?->terkirim() ?? false,
                'terkirim_at' => $status?->terkirim_at,
            ];
        })->sortBy([['kelas', 'asc'], ['mata_pelajaran', 'asc']])->values();

        $rekap = [
            'total' => $rows->count(),
            'terkirim' => $rows->where('terkirim', true)->count(),
            'belum' => $rows->where('terkirim', false)->count(),
        ];

        return view('guru.status-nilai.index', compact(
            'rows', 'rekap', 'tahunAjaran', 'semester'
        ));
    }

    public function kirim(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'required|string|max:50',
            'mapel' => 'required|string|max:150',
            'semester' => 'required|in:Ganjil,Genap',
            'tahun_ajaran' => 'required|string|max:9',
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        if (Rombel::apakahTerkunciUntukKelas($validated['kelas'])) {
            return back()->with('error', "Nilai kelas {$validated['kelas']} sedang dikunci oleh Admin Sekolah.");
        }

        $guru = auth()->user();
        $jumlahSiswa = Siswa::query()
            ->where('aktif', true)
            ->where('kelas', $validated['kelas'])
            ->count();

        if ($jumlahSiswa === 0) {
            return back()->with('error', 'Tidak ada siswa aktif pada kelas tersebut.');
        }

        $terisi = NilaiErapot::query()
            ->where('guru_id', $guru->id)
            ->where('kelas', $validated['kelas'])
            ->where('mata_pelajaran', $validated['mapel'])
            ->where('semester', $validated['semester'])
            ->where('tahun_ajaran', $validated['tahun_ajaran'])
            ->whereNotNull('nilai_akhir')
            ->distinct()
            ->count('siswa_id');

        if ($terisi < $jumlahSiswa) {
            $kurang = $jumlahSiswa - $terisi;

            return back()->with('error', "Nilai belum lengkap: masih ada {$kurang} siswa tanpa nilai akhir. Lengkapi sebelum mengirim ke wali kelas.");
        }

        StatusNilai::updateOrCreate(
            [
                'guru_id' => $guru->id,
                'mata_pelajaran' => $validated['mapel'],
                'kelas' => $validated['kelas'],
                'semester' => $validated['semester'],
                'tahun_ajaran' => $validated['tahun_ajaran'],
            ],
            [
                'status' => 'terkirim',
                'terkirim_at' => now(),
                'updated_by' => $guru->id,
            ]
        );

        return redirect()->route('guru.status-nilai.index', [
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', "Nilai {$validated['mapel']} kelas {$validated['kelas']} berhasil dikirim ke wali kelas.");
    }

    public function batal(Request $request)
    {
        $validated = $request->validate([
            'kelas' => 'required|string|max:50',
            'mapel' => 'required|string|max:150',
            'semester' => 'required|in:Ganjil,Genap',
            'tahun_ajaran' => 'required|string|max:9',
        ]);

        app(SemesterGuard::class)->assertTerbuka($validated['tahun_ajaran'], $validated['semester']);

        $guru = auth()->user();
        $status = StatusNilai::query()
            ->where('guru_id', $guru->id)
            ->where('kelas', $validated['kelas'])
            ->where('mata_pelajaran', $validated['mapel'])
            ->where('semester', $validated['semester'])
            ->where('tahun_ajaran', $validated['tahun_ajaran'])
            ->first();

        if (! $status) {
            return back()->with('error', 'Status kiriman nilai tidak ditemukan.');
        }

        DB::transaction(function () use ($status, $guru): void {
            $status->update([
                'status' => 'draft',
                'terkirim_at' => null,
                'updated_by' => $guru->id,
            ]);
        });

        return redirect()->route('guru.status-nilai.index', [
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Kiriman nilai dibatalkan. Status kembali menjadi draft.');
    }
}
