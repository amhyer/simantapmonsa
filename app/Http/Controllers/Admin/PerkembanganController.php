<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NilaiErapot;
use App\Models\Siswa;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;

class PerkembanganController extends Controller
{
    public function index()
    {
        $tren = NilaiErapot::whereNotNull('nilai_akhir')
            ->get()
            ->groupBy(function ($n) {
                return ($n->tahun_ajaran ?? '-').' '.ucfirst($n->semester ?? '-');
            })
            ->map(function ($items, $label) {
                return [
                    'label' => $label,
                    'jumlah' => $items->count(),
                    'rata' => round($items->avg('nilai_akhir'), 2),
                    'tuntas' => $items->where('predikat', '!=', 'D')->count(),
                ];
            })
            ->sortKeys()
            ->values();

        return view('admin.perkembangan.index', compact('tren'));
    }

    public function grafik(Request $request)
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

        $perKelas = $semesterService->scope(NilaiErapot::whereNotNull('nilai_akhir'), null, $activeSemesterId)
            ->get()
            ->groupBy('kelas')
            ->map(function ($items, $kelas) {
                return [
                    'kelas' => $kelas ?: '-',
                    'jumlah' => $items->count(),
                    'rata' => round($items->avg('nilai_akhir'), 2),
                ];
            })
            ->sortKeys()
            ->values();

        $siswaId = $request->integer('siswa_id') ?: null;
        $siswaList = $semesterService->scopeSiswa(Siswa::where('aktif', true), $activeSemesterId)
            ->when($kelasFilter, fn ($q) => $q->where('kelas', $kelasFilter))
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nisn', 'kelas']);

        $siswaTerpilih = $siswaId ? Siswa::find($siswaId, ['id', 'nama_peserta_didik', 'nisn', 'kelas']) : null;
        $riwayatPeriodes = collect();
        $riwayatMapel = collect();

        if ($siswaTerpilih) {
            $nilaiSiswa = NilaiErapot::where('siswa_id', $siswaTerpilih->id)
                ->whereNotNull('nilai_akhir')
                ->orderBy('tahun_ajaran')
                ->orderBy('semester')
                ->get();

            $riwayatPeriodes = $nilaiSiswa
                ->map(fn ($n) => trim((string) ($n->tahun_ajaran ?? '-')).'|'.mb_strtolower(trim((string) ($n->semester ?? '-'))))
                ->unique()
                ->values()
                ->take(12);

            $slotMap = $riwayatPeriodes->flip();
            $riwayatMapel = $nilaiSiswa->groupBy('mata_pelajaran')->map(function ($items, $mapel) use ($slotMap) {
                $slots = array_fill(1, 12, null);
                foreach ($items as $item) {
                    $key = trim((string) ($item->tahun_ajaran ?? '-')).'|'.mb_strtolower(trim((string) ($item->semester ?? '-')));
                    if (isset($slotMap[$key])) {
                        $slotIdx = $slotMap[$key] + 1;
                        $slots[$slotIdx] = round((float) $item->nilai_akhir, 2);
                    }
                }
                $filled = array_filter($slots, fn ($v) => $v !== null);

                return [
                    'mapel' => $mapel,
                    'slots' => $slots,
                    'rata' => count($filled) > 0 ? round(array_sum($filled) / count($filled), 2) : null,
                ];
            })->sortKeys()->values();
        }

        return view('admin.perkembangan.grafik', compact(
            'sebaran',
            'perKelas',
            'total',
            'kelasList',
            'kelasFilter',
            'siswaId',
            'siswaList',
            'siswaTerpilih',
            'riwayatPeriodes',
            'riwayatMapel'
        ));
    }
}
