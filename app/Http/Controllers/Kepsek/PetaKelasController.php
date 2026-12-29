<?php

namespace App\Http\Controllers\Kepsek;

use App\Http\Controllers\Controller;
use App\Models\Kehadiran;
use App\Models\Nilai;
use App\Models\OrangTuaSiswa;
use App\Models\PengaturanGuru;
use App\Models\Siswa;
use App\Models\User;
use App\Services\SemesterAktifService;
use Illuminate\Http\Request;

class PetaKelasController extends Controller
{
    public function index()
    {
        $guruList = User::forSchool()->where('peran', 'guru')
            ->where('aktif', true)
            ->with(['pengaturanGuru', 'siswa' => function ($q) {
                $q->where('aktif', true);
            }])
            ->orderBy('nama_lengkap')
            ->get();

        $allSiswaIds = $guruList->flatMap(fn ($g) => $g->siswa->where('aktif', true)->pluck('id'))->unique()->values();
        $ortuLinkedIds = [];
        if ($allSiswaIds->isNotEmpty()) {
            $fromPivot = OrangTuaSiswa::whereIn('siswa_id', $allSiswaIds)->distinct()->pluck('siswa_id')->all();
            foreach ($fromPivot as $sid) {
                $ortuLinkedIds[(int) $sid] = true;
            }
            $ortuUsers = User::forSchool()->where('peran', 'ortu')->where('aktif', true)->get(['terhubung_dengan']);
            foreach ($ortuUsers as $ortu) {
                if (is_array($ortu->terhubung_dengan)) {
                    foreach ($ortu->terhubung_dengan as $sid) {
                        if (is_numeric($sid)) {
                            $ortuLinkedIds[(int) $sid] = true;
                        }
                    }
                }
            }
        }
        $siswaBerortu = collect($ortuLinkedIds);

        $peta = $guruList->map(function ($guru) use ($siswaBerortu) {
            $siswaAktif = $guru->siswa->where('aktif', true);
            $kelasList = $siswaAktif->pluck('kelas')->unique()->values();
            $akunOrtu = $siswaAktif->filter(fn ($s) => $siswaBerortu->has($s->id))->count();

            return [
                'guru' => $guru,
                'kelas' => $kelasList->implode(', '),
                'jumlah_siswa' => $siswaAktif->count(),
                'akun_ortu' => $akunOrtu,
                'mapel' => $guru->pengaturanGuru->mata_pelajaran ?? '-',
                'kkm' => $guru->pengaturanGuru->kkm ?? getKKM($guru->id),
                'terakhir_masuk' => $guru->terakhir_masuk,
            ];
        });

        $stats = [
            'total_guru' => $guruList->count(),
            'total_kelas' => $guruList->flatMap(function ($g) {
                return $g->siswa->pluck('kelas');
            })->unique()->count(),
            'total_siswa' => $guruList->sum(fn ($g) => $g->siswa->where('aktif', true)->count()),
        ];

        return view('kepsek.peta-kelas.index', compact('peta', 'stats'));
    }

    public function detail(Request $request, $guruId)
    {
        $guru = User::forSchool()->where('peran', 'guru')->where('id', $guruId)->firstOrFail();
        $pengaturan = PengaturanGuru::forSchool()->where('guru_id', $guru->id)->first();
        $kelasDipilih = trim((string) $request->query('kelas', ''));

        $semuaSiswaAktif = Siswa::query()
            ->where('guru_id', $guru->id)
            ->where('aktif', true)
            ->with('kebiasaan')
            ->orderBy('nama_peserta_didik')
            ->get();

        $daftarKelas = $semuaSiswaAktif
            ->pluck('kelas')
            ->filter(fn ($k) => trim((string) $k) !== '')
            ->unique()
            ->sort()
            ->values();

        if ($kelasDipilih !== '' && ! $daftarKelas->contains($kelasDipilih)) {
            abort(404, 'Kelas tidak ditemukan untuk guru ini.');
        }

        $siswaList = $kelasDipilih !== ''
            ? $semuaSiswaAktif->where('kelas', $kelasDipilih)->values()
            : $semuaSiswaAktif;

        $siswaIds = $siswaList->pluck('id')->all();

        $kkm = (int) ($pengaturan->kkm ?? getKKM($guru->id));

        // 1 query agregat rata-rata nilai per siswa (terisolasi semester aktif) — menggantikan akses
        // `$s->rata_rata` yang sebelumnya tidak ada di model Siswa sehingga semua metrik selalu 0.
        $rataPerSiswa = [];
        $kehadiranPersen = 0.0;
        if ($siswaIds !== []) {
            $rataPerSiswa = app(SemesterAktifService::class)
                ->scope(Nilai::query(), 'nilai')
                ->where('guru_id', $guru->id)
                ->whereIn('siswa_id', $siswaIds)
                ->whereNotNull('nilai')
                ->selectRaw('siswa_id, AVG(nilai) as rata_nilai')
                ->groupBy('siswa_id')
                ->pluck('rata_nilai', 'siswa_id')
                ->map(fn ($v): float => round((float) $v, 1))
                ->all();

            $hadirCounts = Kehadiran::query()
                ->whereIn('siswa_id', $siswaIds)
                ->selectRaw('status, COUNT(*) as jumlah')
                ->groupBy('status')
                ->pluck('jumlah', 'status')
                ->map(fn ($v): int => (int) $v)
                ->all();
            $totalHadirRow = array_sum($hadirCounts);
            $jumlahHadirRow = $hadirCounts['H'] ?? 0;
            $kehadiranPersen = $totalHadirRow > 0 ? round(($jumlahHadirRow / $totalHadirRow) * 100, 1) : 0.0;
        }

        $nilaiSiswa = static fn (Siswa $s): float => (float) ($rataPerSiswa[(int) $s->id] ?? 0.0);

        $kelasStats = $siswaList->groupBy('kelas')->map(function ($siswa, $kelas) use ($kkm, $nilaiSiswa) {
            $siswaBernilai = $siswa->filter(fn ($s) => $nilaiSiswa($s) > 0);
            $rataRata = $siswaBernilai->count() > 0 ? round((float) $siswaBernilai->avg($nilaiSiswa), 1) : 0.0;
            $tuntas = $siswa->filter(fn ($s) => $nilaiSiswa($s) >= $kkm)->count();
            $belum = $siswa->count() - $tuntas;
            $ketuntasan = $siswa->count() > 0 ? round(($tuntas / $siswa->count()) * 100, 1) : 0.0;

            return [
                'kelas' => $kelas,
                'jumlah' => $siswa->count(),
                'laki' => $siswa->where('jenis_kelamin', 'L')->count(),
                'perempuan' => $siswa->where('jenis_kelamin', 'P')->count(),
                'ada_ortu' => $siswa->filter(fn ($s) => $s->nama_orang_tua && $s->nama_orang_tua !== 'ORT'.substr($s->nis, -4))->count(),
                'rata_rata' => $rataRata,
                'ketuntasan_persen' => $ketuntasan,
                'tuntas' => $tuntas,
                'belum' => $belum,
            ];
        });

        $siswaBernilaiAll = $siswaList->filter(fn ($s) => $nilaiSiswa($s) > 0);
        $totalTuntas = $siswaList->filter(fn ($s) => $nilaiSiswa($s) >= $kkm)->count();
        $kelas = (object) [
            'rata_rata' => $siswaBernilaiAll->count() > 0 ? round((float) $siswaBernilaiAll->avg($nilaiSiswa), 1) : 0.0,
            'ketuntasan_persen' => $siswaList->count() > 0 ? round(($totalTuntas / $siswaList->count()) * 100, 1) : 0.0,
            'tuntas' => $totalTuntas,
            'belum' => $siswaList->count() - $totalTuntas,
            'kehadiran_persen' => $kehadiranPersen,
        ];

        $siswaPerluPendampingan = $siswaList->filter(fn ($s) => $nilaiSiswa($s) > 0 && $nilaiSiswa($s) < $kkm)
            ->map(fn ($s) => (object) [
                'nama' => $s->nama_peserta_didik,
                'nis' => $s->nis,
                'nilai' => $nilaiSiswa($s),
                'keterangan' => 'Di bawah KKM',
            ])->values();

        $siswaBerprestasi = $siswaList->filter(fn ($s) => $nilaiSiswa($s) >= 90)
            ->map(fn ($s) => (object) [
                'nama' => $s->nama_peserta_didik,
                'nis' => $s->nis,
                'nilai' => $nilaiSiswa($s),
                'predikat' => $nilaiSiswa($s) >= 95 ? 'A+' : 'A',
            ])->values();

        $nilaiRows = $siswaIds !== []
            ? app(SemesterAktifService::class)
                ->scope(Nilai::query(), 'nilai')
                ->where('guru_id', $guru->id)
                ->whereIn('siswa_id', $siswaIds)
                ->whereNotNull('nilai')
                ->orderBy('tanggal')
                ->orderBy('id')
                ->get(['judul_penilaian', 'jenis', 'tanggal', 'nilai'])
            : collect();

        $perkembangan = $nilaiRows
            ->groupBy(function (Nilai $row): string {
                $label = trim((string) ($row->judul_penilaian ?: $row->jenis ?: ''));

                return $label !== '' ? $label : ($row->tanggal ? $row->tanggal->format('d M') : 'Penilaian');
            })
            ->map(fn ($group) => round((float) $group->avg('nilai'), 1))
            ->slice(-6);

        $chartLabels = $perkembangan->keys()->values()->all();
        $chartData = $perkembangan->values()->all();
        $chartKKM = $chartLabels !== [] ? array_fill(0, count($chartLabels), $kkm) : [];
        $predikatA = $siswaList->filter(fn ($s) => $nilaiSiswa($s) >= 90)->count();
        $predikatB = $siswaList->filter(fn ($s) => $nilaiSiswa($s) >= 80 && $nilaiSiswa($s) < 90)->count();
        $predikatC = $siswaList->filter(fn ($s) => $nilaiSiswa($s) >= $kkm && $nilaiSiswa($s) < 80)->count();
        $predikatD = $siswaList->filter(fn ($s) => $nilaiSiswa($s) > 0 && $nilaiSiswa($s) < $kkm)->count();
        $chartPredikatData = [$predikatA, $predikatB, $predikatC, $predikatD];

        return view('kepsek.peta-kelas.detail', compact(
            'guru', 'pengaturan', 'siswaList', 'kelasStats', 'kelas',
            'siswaPerluPendampingan', 'siswaBerprestasi',
            'chartLabels', 'chartData', 'chartKKM', 'chartPredikatData',
            'daftarKelas', 'kelasDipilih'
        ));
    }
}
