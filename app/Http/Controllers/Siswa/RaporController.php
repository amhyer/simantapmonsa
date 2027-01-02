<?php

namespace App\Http\Controllers\Siswa;

use App\Http\Controllers\Admin\CetakController;
use App\Http\Controllers\Controller;
use App\Models\KenaikanKelas;
use App\Models\NilaiErapot;
use App\Models\P5Penilaian;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\TanggalRapor;
use App\Services\Cetak\RaporCetakService;
use Illuminate\Http\Request;

class RaporController extends Controller
{
    use HasSiswaLookup;

    /**
     * Periode bawaan halaman rapor mengikuti semester aktif sekolah.
     *
     * Sebelumnya hard-coded "Ganjil" + tahun kalender (`date('Y')`), sehingga
     * di semester Genap (Jan–Jun) halaman tampil kosong dan tahun ajaran
     * bawaan melompat ke tahun berikutnya.
     *
     * @return array{semester: string, tahun_ajaran: string}
     */
    private function periodeDefault(): array
    {
        return app(RaporCetakService::class)->periodeDefault();
    }

    public function capaian(Request $request)
    {
        $periode = $this->periodeDefault();

        $siswa = $this->getSiswa();
        if (! $siswa) {
            return view('siswa.rapor.capaian', [
                'siswa' => null,
                'semester' => $periode['semester'],
                'tahunAjaran' => $periode['tahun_ajaran'],
                'nilaiRapor' => collect(),
                'nilaiP5' => collect(),
                'ekskul' => null,
                'naikKelas' => null,
            ]);
        }

        $semester = $request->query('semester', $periode['semester']);
        $tahunAjaran = $request->query('tahun_ajaran', $periode['tahun_ajaran']);

        $nilaiRapor = NilaiErapot::where('siswa_id', $siswa->id)
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
            ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
            ->orderBy('mata_pelajaran')
            ->get();

        $nilaiP5 = P5Penilaian::where('siswa_id', $siswa->id)
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
            ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
            ->orderBy('tema')
            ->orderBy('dimensi')
            ->get();

        $ekskul = ($siswa->rekaman ?? [])['ekskul'] ?? null;
        $naikKelas = KenaikanKelas::where('siswa_id', $siswa->id)
            ->orderByDesc('id')
            ->first();

        return view('siswa.rapor.capaian', compact(
            'siswa', 'semester', 'tahunAjaran',
            'nilaiRapor', 'nilaiP5', 'ekskul', 'naikKelas'
        ));
    }

    public function unduh(Request $request)
    {
        $periode = $this->periodeDefault();
        $siswa = $this->getSiswa();
        $semester = $request->query('semester', $periode['semester']);
        $tahunAjaran = $request->query('tahun_ajaran', $periode['tahun_ajaran']);
        $sekolah = SekolahSettings::first();

        $jmlMapel = $siswa
            ? NilaiErapot::where('siswa_id', $siswa->id)
                ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
                ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
                ->count()
            : 0;
        $jmlP5 = $siswa
            ? P5Penilaian::where('siswa_id', $siswa->id)
                ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
                ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
                ->count()
            : 0;

        return view('siswa.rapor.unduh', compact(
            'siswa', 'semester', 'tahunAjaran', 'sekolah', 'jmlMapel', 'jmlP5'
        ));
    }

    public function cetakAkademik(Request $request)
    {
        $siswa = $this->getSiswa();
        abort_if(! $siswa, 404, 'Data siswa belum terhubung.');

        $periode = $this->periodeDefault();
        $semester = $request->query('semester', $periode['semester']);
        $tahunAjaran = $request->query('tahun_ajaran', $periode['tahun_ajaran']);

        $nilai = NilaiErapot::where('siswa_id', $siswa->id)
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
            ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
            ->orderBy('mata_pelajaran')
            ->get();

        $sekolah = SekolahSettings::first();
        $tanggalRapor = TanggalRapor::where('tahun_ajaran', $tahunAjaran)
            ->whereRaw('LOWER(semester) = ?', [strtolower($semester)])
            ->first();

        $cetakService = app(RaporCetakService::class);
        $hadir = $cetakService->rekapKehadiranSemester((int) $siswa->id, (string) $semester, (string) $tahunAjaran);
        $catatan = $cetakService->catatanSemester((int) $siswa->id, (string) $semester, (string) $tahunAjaran);
        $rata = $nilai->whereNotNull('nilai_akhir')->count()
            ? round($nilai->whereNotNull('nilai_akhir')->avg('nilai_akhir'), 2)
            : null;
        $raporConfig = CetakController::ambilConfigRapor($sekolah);
        $tampilanRapor = CetakController::ambilTampilanRapor($sekolah);
        $ttdWaliMap = app(\App\Services\Cetak\RaporMediaConfigService::class)->resolveTtdWaliMap($sekolah);
        $waliGuruId = $siswa->guru_id
            ?? ($siswa->kelas ? Rombel::where('nama_rombel', $siswa->kelas)->value('guru_id') : null);
        $ttdWaliUri = $waliGuruId ? ($ttdWaliMap[(string) $waliGuruId] ?? null) : null;
        $naikKelas = KenaikanKelas::where('siswa_id', $siswa->id)->latest('id')->first();

        return view('admin.cetak.nilai-show', compact(
            'siswa', 'nilai', 'sekolah', 'tanggalRapor', 'hadir', 'catatan',
            'rata', 'semester', 'tahunAjaran', 'raporConfig', 'tampilanRapor', 'ttdWaliUri', 'naikKelas'
        ));
    }

    public function cetakP5(Request $request)
    {
        $siswa = $this->getSiswa();
        abort_if(! $siswa, 404, 'Data siswa belum terhubung.');

        $periode = $this->periodeDefault();
        $semester = $request->query('semester', $periode['semester']);
        $tahunAjaran = $request->query('tahun_ajaran', $periode['tahun_ajaran']);
        $sekolah = SekolahSettings::first();
        $raporConfig = CetakController::ambilConfigRapor($sekolah);
        $penilaian = P5Penilaian::where('siswa_id', $siswa->id)
            ->when($request->filled('semester'), fn ($q) => $q->where('semester', $semester))
            ->when($request->filled('tahun_ajaran'), fn ($q) => $q->where('tahun_ajaran', $tahunAjaran))
            ->orderBy('tema')
            ->orderBy('dimensi')
            ->get();

        return view('admin.cetak.p5bk-show', compact(
            'siswa', 'sekolah', 'raporConfig', 'penilaian', 'semester', 'tahunAjaran'
        ));
    }

    public function cetakPelengkap()
    {
        $siswa = $this->getSiswa();
        abort_if(! $siswa, 404, 'Data siswa belum terhubung.');

        $sekolah = SekolahSettings::first();

        return view('siswa.rapor.pelengkap-show', compact('siswa', 'sekolah'));
    }
}
