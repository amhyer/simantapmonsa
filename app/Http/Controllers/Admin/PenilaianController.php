<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Aktivitas;
use App\Models\Kuis;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\NilaiErapot;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Models\User;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;

class PenilaianController extends Controller
{
    public function status()
    {
        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId();
        $guruList = User::forSchool()->where('peran', 'guru')->where('aktif', true)->orderBy('id')->get();

        // Jika terdapat lebih dari satu akun dengan dapodik_id yang sama (misal akun impor .1),
        // gabungkan metriknya agar satu guru hanya muncul satu kali di Status Penilaian.
        $grouped = $guruList->groupBy(fn (User $g) => ! empty($g->dapodik_id) ? 'dapodik:'.$g->dapodik_id : 'id:'.$g->id);

        $rows = $grouped->map(function ($accounts) use ($semesterService, $activeSemesterId) {
            $perAccount = $accounts->map(function (User $g) use ($semesterService, $activeSemesterId) {
                $jmlSiswa = $semesterService->scopeSiswa(Siswa::where('guru_id', $g->id), $activeSemesterId)->count();
                $jmlMateri = Materi::where('guru_id', $g->id)->count();
                $jmlKuis = Kuis::where('guru_id', $g->id)->count();
                $jmlNilai = Nilai::where('guru_id', $g->id)->count();
                $jmlErapot = $semesterService->scope(NilaiErapot::where('guru_id', $g->id), null, $activeSemesterId)->count();
                $terakhir = Aktivitas::where('guru_id', $g->id)->latest('created_at')->value('created_at');

                return [
                    'guru' => $g,
                    'siswa' => $jmlSiswa,
                    'materi' => $jmlMateri,
                    'kuis' => $jmlKuis,
                    'nilai' => $jmlNilai,
                    'erapor' => $jmlErapot,
                    'terakhir' => $terakhir,
                ];
            });

            $utama = $perAccount
                ->sortByDesc(fn ($a) => ($a['erapor'] > 0 ? 1000 : 0) + ($a['siswa'] > 0 ? 100 : 0) + (! str_ends_with((string) $a['guru']->nama_pengguna, '.1') ? 10 : 0))
                ->first()['guru'];

            $jmlSiswa = $perAccount->sum('siswa');
            $jmlMateri = $perAccount->sum('materi');
            $jmlKuis = $perAccount->sum('kuis');
            $jmlNilai = $perAccount->sum('nilai');
            $jmlErapot = $perAccount->sum('erapor');
            $terakhir = $perAccount->pluck('terakhir')->filter()->sortDesc()->first();
            $terisi = collect([$jmlSiswa > 0, $jmlMateri > 0, $jmlKuis > 0, $jmlNilai > 0, $jmlErapot > 0])->filter()->count();

            return [
                'guru' => $utama,
                'siswa' => $jmlSiswa,
                'materi' => $jmlMateri,
                'kuis' => $jmlKuis,
                'nilai' => $jmlNilai,
                'erapor' => $jmlErapot,
                'terakhir' => $terakhir,
                'lengkap' => $terisi === 5,
                'mulai' => $terisi > 0,
            ];
        })->sortBy(fn ($r) => mb_strtolower((string) $r['guru']->nama_lengkap))->values();

        return view('admin.penilaian.status', compact('rows'));
    }

    public function statistik(Request $request)
    {
        $semesterService = app(SemesterAktifService::class);
        $activeSemesterId = $semesterService->currentId();
        $kelasFilter = $request->get('kelas');
        $kelasList = $semesterService->scope(NilaiErapot::whereNotNull('kelas'), null, $activeSemesterId)
            ->distinct()->orderBy('kelas')->pluck('kelas');

        $query = $semesterService->scope(NilaiErapot::whereNotNull('nilai_akhir'), null, $activeSemesterId);
        if ($kelasFilter) {
            $query->where('kelas', $kelasFilter);
        }
        $nilai = $query->get();
        $total = $nilai->count();

        $sebaran = collect(['A', 'B', 'C', 'D'])->mapWithKeys(function ($p) use ($nilai, $total) {
            $jml = $nilai->where('predikat', $p)->count();

            return [$p => ['jumlah' => $jml, 'persen' => $total > 0 ? round($jml / $total * 100, 1) : 0]];
        });

        $perMapel = $nilai->groupBy('mata_pelajaran')->map(function ($items, $mapel) {
            return [
                'mapel' => $mapel ?: '-',
                'jumlah' => $items->count(),
                'rata' => round($items->avg('nilai_akhir'), 2),
                'tuntas' => $items->where('predikat', '!=', 'D')->count(),
            ];
        })->sortByDesc('rata')->values();

        $rataSekolah = $total > 0 ? round($nilai->avg('nilai_akhir'), 2) : 0;

        return view('admin.penilaian.statistik', compact('sebaran', 'perMapel', 'rataSekolah', 'total', 'kelasList', 'kelasFilter'));
    }

    /**
     * Statistik P3 (Profil Pelajar Pancasila): sebaran predikat sikap
     * spiritual & sosial per kelas untuk satu semester.
     */
    public function sikap(Request $request)
    {
        $periode = app(SemesterAktifService::class)->currentPeriode() ?? [];
        $tahunAjaran = trim((string) $request->query('tahun_ajaran', $periode['tahun_ajaran'] ?? date('Y').'/'.(date('Y') + 1)));
        $semester = (string) $request->query('semester', $periode['semester'] ?? 'Ganjil');
        if (! in_array($semester, ['Ganjil', 'Genap'], true)) {
            $semester = 'Ganjil';
        }

        $kelasList = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $kelasFilter = trim((string) $request->query('kelas', ''));
        if ($kelasFilter !== '' && ! $kelasList->contains($kelasFilter)) {
            $kelasFilter = '';
        }

        $rows = SikapSiswa::with('siswa:id,nama_peserta_didik,nisn,nis,kelas')
            ->where('semester', $semester)
            ->where('tahun_ajaran', $tahunAjaran)
            ->when($kelasFilter !== '', fn ($q) => $q->whereHas('siswa', fn ($s) => $s->where('kelas', $kelasFilter)))
            ->orderBy('siswa_id')
            ->get();

        $predikatList = SikapSiswa::predikatList();
        $sebaran = collect($predikatList)->mapWithKeys(fn ($p) => [
            $p => [
                'spiritual' => $rows->where('spiritual_predikat', $p)->count(),
                'sosial' => $rows->where('sosial_predikat', $p)->count(),
            ],
        ]);

        $totalSiswa = Siswa::query()
            ->where('aktif', true)
            ->when($kelasFilter !== '', fn ($q) => $q->where('kelas', $kelasFilter))
            ->when($kelasFilter === '', fn ($q) => $q->whereNotNull('kelas')->where('kelas', '!=', ''))
            ->selectRaw('kelas, count(*) as total')
            ->groupBy('kelas')
            ->pluck('total', 'kelas');

        $perKelas = $rows
            ->groupBy(fn ($r) => $r->siswa?->kelas ?: '-')
            ->map(function ($items, $namaKelas) use ($totalSiswa) {
                $total = (int) ($totalSiswa[$namaKelas] ?? 0);
                $dinilai = $items->filter(fn ($r) => $r->spiritual_predikat !== null || $r->sosial_predikat !== null)->count();

                return [
                    'kelas' => $namaKelas,
                    'total' => $total,
                    'dinilai' => $dinilai,
                    'persen' => $total > 0 ? round($dinilai / $total * 100, 1) : 0,
                    'spiritual_baik' => $items->whereIn('spiritual_predikat', ['Sangat Baik', 'Baik'])->count(),
                    'sosial_baik' => $items->whereIn('sosial_predikat', ['Sangat Baik', 'Baik'])->count(),
                ];
            })
            ->sortKeys()
            ->values();

        $dinilai = $rows->filter(fn ($r) => $r->spiritual_predikat !== null || $r->sosial_predikat !== null)->count();
        $totalTarget = (int) $totalSiswa->sum();
        $rekap = [
            'dinilai' => $dinilai,
            'total' => $totalTarget,
            'persen' => $totalTarget > 0 ? round($dinilai / $totalTarget * 100, 1) : 0,
            'sangat_baik' => $rows->where('spiritual_predikat', 'Sangat Baik')->count() + $rows->where('sosial_predikat', 'Sangat Baik')->count(),
        ];

        return view('admin.penilaian.sikap', compact(
            'kelasList', 'kelasFilter', 'tahunAjaran', 'semester',
            'rows', 'predikatList', 'sebaran', 'perKelas', 'rekap'
        ));
    }
}
