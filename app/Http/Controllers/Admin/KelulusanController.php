<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kelulusan;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kelulusan & Surat Keterangan Lulus (SKL) — parity e-Rapor SD 2025.1.
 */
class KelulusanController extends Controller
{
    private function tahunDefault(Request $request): string
    {
        $periode = app(SemesterAktifService::class)->currentPeriode() ?? [];

        return trim((string) $request->query('tahun_ajaran', $periode['tahun_ajaran'] ?? date('Y').'/'.(date('Y') + 1)));
    }

    public function index(Request $request)
    {
        $tahunAjaran = $this->tahunDefault($request);
        $kelasFilter = trim((string) $request->query('kelas', ''));
        $cari = trim((string) $request->query('q', ''));

        $kelasList = Siswa::query()
            ->where('aktif', true)
            ->whereNotNull('kelas')
            ->where('kelas', '!=', '')
            ->distinct()
            ->orderBy('kelas')
            ->pluck('kelas');

        $siswa = Siswa::query()
            ->where('aktif', true)
            ->when($kelasFilter !== '', fn ($q) => $q->where('kelas', $kelasFilter))
            ->when($cari !== '', fn ($q) => $q->where(function ($sub) use ($cari): void {
                $sub->where('nama_peserta_didik', 'like', "%{$cari}%")
                    ->orWhere('nis', 'like', "%{$cari}%")
                    ->orWhere('nisn', 'like', "%{$cari}%");
            }))
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas']);

        $kelulusan = Kelulusan::query()
            ->where('tahun_ajaran', $tahunAjaran)
            ->whereIn('siswa_id', $siswa->pluck('id'))
            ->get()
            ->keyBy('siswa_id');

        $rekap = [
            'total' => $siswa->count(),
            'lulus' => $kelulusan->where('lulus', true)->count(),
            'belum' => $siswa->count() - $kelulusan->count(),
            'tidak_lulus' => $kelulusan->where('lulus', false)->count(),
        ];

        return view('admin.rapor.kelulusan', compact(
            'tahunAjaran', 'kelasList', 'kelasFilter', 'cari', 'siswa', 'kelulusan', 'rekap'
        ));
    }

    public function simpan(Request $request)
    {
        $validated = $request->validate([
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'lulus' => ['nullable', 'array'],
            'lulus.*' => ['nullable', 'in:0,1'],
            'nomor_skl' => ['nullable', 'array'],
            'nomor_skl.*' => ['nullable', 'string', 'max:100'],
            'tanggal_skl' => ['nullable', 'array'],
            'tanggal_skl.*' => ['nullable', 'date'],
            'catatan' => ['nullable', 'array'],
            'catatan.*' => ['nullable', 'string', 'max:500'],
        ]);

        $siswaIds = collect(array_keys($validated['lulus'] ?? []))
            ->merge(array_keys($validated['nomor_skl'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $diizinkan = Siswa::query()
            ->whereIn('id', $siswaIds)
            ->where('aktif', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        DB::transaction(function () use ($validated, $diizinkan): void {
            foreach ($validated['lulus'] ?? [] as $siswaId => $lulus) {
                $id = (int) $siswaId;
                if (! isset($diizinkan[$id])) {
                    continue;
                }

                Kelulusan::updateOrCreate(
                    [
                        'siswa_id' => $id,
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                    ],
                    [
                        'lulus' => (string) $lulus === '1',
                        'nomor_skl' => trim((string) ($validated['nomor_skl'][$siswaId] ?? '')) ?: null,
                        'tanggal_skl' => $validated['tanggal_skl'][$siswaId] ?? null,
                        'catatan' => trim((string) ($validated['catatan'][$siswaId] ?? '')) ?: null,
                        'updated_by' => auth()->id(),
                    ]
                );
            }
        });

        return redirect()->route('admin.rapor.kelulusan', [
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Status kelulusan berhasil disimpan.');
    }

    public function skl(Request $request, Siswa $siswa)
    {
        $tahunAjaran = $this->tahunDefault($request);
        $sekolah = SekolahSettings::first();
        $kelulusan = Kelulusan::query()
            ->where('siswa_id', $siswa->id)
            ->where('tahun_ajaran', $tahunAjaran)
            ->first();

        return view('admin.rapor.skl', compact('siswa', 'sekolah', 'kelulusan', 'tahunAjaran'));
    }

    public function sklKelas(Request $request)
    {
        $validated = $request->validate([
            'tahun_ajaran' => ['required', 'string', 'max:9'],
            'kelas' => ['required', 'string', 'max:50'],
        ]);

        $sekolah = SekolahSettings::first();
        $siswa = Siswa::query()
            ->where('aktif', true)
            ->where('kelas', $validated['kelas'])
            ->orderBy('nama_peserta_didik')
            ->get();
        $kelulusan = Kelulusan::query()
            ->where('tahun_ajaran', $validated['tahun_ajaran'])
            ->whereIn('siswa_id', $siswa->pluck('id'))
            ->get()
            ->keyBy('siswa_id');

        return view('admin.rapor.skl-kelas', [
            'siswa' => $siswa,
            'sekolah' => $sekolah,
            'kelulusan' => $kelulusan,
            'tahunAjaran' => $validated['tahun_ajaran'],
        ]);
    }
}
