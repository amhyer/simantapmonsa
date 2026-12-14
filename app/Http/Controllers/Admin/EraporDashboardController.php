<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KegiatanKokurikuler;
use App\Models\KelompokKokurikuler;
use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\P5Penilaian;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\TanggalRapor;
use App\Models\TemaKokurikuler;
use App\Models\TranskripNilai;
use App\Models\User;
use App\Models\JadwalPelajaran;
use App\Services\Admin\StatusKerjaAdminService;
use App\Services\SemesterAktifService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EraporDashboardController extends Controller
{
    public function index()
    {
        $semesterService = app(SemesterAktifService::class);
        $semesterAktif = $semesterService->current();
        $activeSemesterId = $semesterAktif !== null ? (int) $semesterAktif->id : null;
        $sekolahSettings = SekolahSettings::first();
        $pengaturanSekolah = $sekolahSettings?->pengaturan ?? [];
        $kunciGlobal = Rombel::apakahTerkunciGlobal();

        $totalPengguna = User::count();
        $onlineCount = User::where('terakhir_masuk', '>=', now()->subMinutes(15))->count();
        $totalGuruKs = $semesterService->scope(Ptk::query(), null, $activeSemesterId)->count();
        $totalRombel = $semesterService->scope(Rombel::query(), null, $activeSemesterId)->count();
        $totalSiswa = $semesterService->scope(Siswa::where('aktif', true), null, $activeSemesterId)->count();
        $totalPembelajaran = $semesterService->scope(JadwalPelajaran::query(), null, $activeSemesterId)->count();
        $totalMapel = MataPelajaran::where('aktif', true)->count();
        $totalNilaiErapor = $semesterService->scope(NilaiErapot::query(), null, $activeSemesterId)->count();
        $totalP5 = Schema::hasTable('p5_penilaian') ? P5Penilaian::count() : 0;
        $totalTranskrip = Schema::hasTable('transkrip_nilai') ? TranskripNilai::count() : 0;

        $kokurikulerStats = [
            'tema' => TemaKokurikuler::count(),
            'kegiatan' => KegiatanKokurikuler::count(),
            'kelompok' => KelompokKokurikuler::count(),
        ];

        $statusKerja = app(StatusKerjaAdminService::class)->build($activeSemesterId, null, true);
        $checklistRapor = $statusKerja['items'];
        $progresChecklist = $statusKerja['progres'];

        $siswaCounts = $semesterService->scope(
            Siswa::where('aktif', true)->whereNotNull('rombel_id'),
            null,
            $activeSemesterId
        )
            ->select('rombel_id', DB::raw('count(*) as total'))
            ->groupBy('rombel_id')
            ->pluck('total', 'rombel_id');

        $nilaiCounts = $semesterService->scope(
            NilaiErapot::join('siswa', 'nilai_erapor.siswa_id', '=', 'siswa.id')
                ->whereNotNull('siswa.rombel_id'),
            'nilai_erapor',
            $activeSemesterId
        )
            ->select('siswa.rombel_id', DB::raw('count(*) as total'))
            ->groupBy('siswa.rombel_id')
            ->pluck('total', 'siswa.rombel_id');

        $progresRombel = $semesterService->scope(Rombel::with('guru:id,nama_lengkap'), null, $activeSemesterId)
            ->orderBy('tingkat')
            ->orderBy('nama_rombel')
            ->get()
            ->map(function (Rombel $rombel) use ($siswaCounts, $nilaiCounts) {
                $jumlahSiswa = (int) ($siswaCounts->get($rombel->id) ?? 0);
                $jumlahNilai = (int) ($nilaiCounts->get($rombel->id) ?? 0);

                return [
                    'id' => $rombel->id,
                    'nama' => $rombel->nama_rombel,
                    'wali_kelas' => $rombel->guru?->nama_lengkap ?? '-',
                    'kunci_rapor' => (bool) $rombel->kunci_input_rapor,
                    'jumlah_siswa' => $jumlahSiswa,
                    'jumlah_nilai' => $jumlahNilai,
                ];
            });

        return view('admin.erapor.dashboard', compact(
            'semesterAktif',
            'sekolahSettings',
            'kunciGlobal',
            'totalPengguna',
            'onlineCount',
            'totalGuruKs',
            'totalRombel',
            'totalSiswa',
            'totalPembelajaran',
            'totalMapel',
            'totalNilaiErapor',
            'totalP5',
            'totalTranskrip',
            'kokurikulerStats',
            'checklistRapor',
            'progresChecklist',
            'progresRombel'
        ));
    }
}
