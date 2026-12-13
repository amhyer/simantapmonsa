<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\CatatanWali;
use App\Models\PengaturanGuru;
use App\Models\Rombel;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Services\SemesterGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menu Wali Kelas (parity e-Rapor SD 2025.1):
 * input catatan wali kelas per semester dan sikap spiritual/sosial (P3).
 */
class WaliKelasParityController extends Controller
{
    private function tahunDefault(): string
    {
        $tahun = (int) date('Y');

        return $tahun.'/'.($tahun + 1);
    }

    private function daftarKelasGuru(): Collection
    {
        $guruId = auth()->id();

        return Rombel::where('guru_id', $guruId)->pluck('nama_rombel')
            ->merge(Siswa::where('guru_id', $guruId)->where('aktif', true)->whereNotNull('kelas')->distinct()->pluck('kelas'))
            ->filter(fn ($k) => trim((string) $k) !== '')
            ->unique()
            ->sort()
            ->values();
    }

    private function siswaKelas(?string $kelas)
    {
        $kelasSah = $this->daftarKelasGuru();

        if (! $kelas || ! $kelasSah->contains($kelas)) {
            return Siswa::where('guru_id', auth()->id())
                ->where('aktif', true)
                ->orderBy('nama_peserta_didik')
                ->get();
        }

        return Siswa::where('kelas', $kelas)
            ->where('aktif', true)
            ->orderBy('nama_peserta_didik')
            ->get();
    }

    public function catatanSikap(Request $request)
    {
        $kelasList = $this->daftarKelasGuru();
        $pengaturan = PengaturanGuru::where('guru_id', auth()->id())->first();

        $kelas = $request->query('kelas') ?: ($kelasList->first() ?? $pengaturan?->kelas);
        $semester = $request->query('semester', $pengaturan?->semester ?? 'Ganjil');
        $tahunAjaran = $request->query('tahun_ajaran', $pengaturan?->tahun_pelajaran ?? $this->tahunDefault());

        $siswa = $this->siswaKelas($kelas);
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
        $predikatList = SikapSiswa::predikatList();
        $terkunci = app(SemesterGuard::class)->isTerkunci($tahunAjaran, $semester);

        return view('guru.walas.catatan-sikap', compact(
            'kelasList', 'kelas', 'semester', 'tahunAjaran',
            'siswa', 'catatan', 'sikap', 'tanpaCatatan', 'predikatList', 'terkunci'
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

        if (Rombel::apakahTerkunciUntukKelas($validated['kelas'] ?? null)) {
            return back()->with('error', 'Input nilai rapor sedang dikunci oleh Admin Sekolah.');
        }

        $diizinkan = $this->siswaKelas($validated['kelas'] ?? null)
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

        return redirect()->route('guru.walas.catatan-sikap', [
            'kelas' => $validated['kelas'] ?? null,
            'semester' => $validated['semester'],
            'tahun_ajaran' => $validated['tahun_ajaran'],
        ])->with('success', 'Catatan wali kelas dan sikap siswa berhasil disimpan.');
    }
}
