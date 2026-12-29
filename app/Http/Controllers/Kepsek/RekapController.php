<?php

namespace App\Http\Controllers\Kepsek;

use App\Http\Controllers\Controller;
use App\Models\HasilKuis;
use App\Models\Nilai;
use App\Models\RingkasanGuru;
use App\Models\Siswa;
use App\Models\User;
use App\Services\NilaiService;
use App\Services\SemesterAktifService;
use App\Support\InitialPassword;

class RekapController extends Controller
{
    protected $nilaiService;

    public function __construct(NilaiService $nilaiService)
    {
        $this->nilaiService = $nilaiService;
    }

    public function index()
    {
        $ringkasan = RingkasanGuru::with('guru')->orderBy('nama_guru')->get();
        $totalSiswa = $ringkasan->sum('jumlah_siswa');
        $rataRata = $ringkasan->avg('rata_rata') ?: 0;
        $ketuntasan = $ringkasan->avg('ketuntasan_persen') ?: 0;
        $kehadiran = $ringkasan->avg('kehadiran_persen') ?: 0;
        $guruTanpaData = User::forSchool()->where('peran', 'guru')->whereDoesntHave('ringkasanGuru')->get();

        return view('kepsek.rekap.index', compact(
            'ringkasan', 'totalSiswa', 'rataRata', 'ketuntasan', 'kehadiran', 'guruTanpaData'
        ));
    }

    public function detail($guruId)
    {
        $ringkasan = RingkasanGuru::with('guru')->where('guru_id', $guruId)->firstOrFail();
        $siswa = Siswa::where('guru_id', $guruId)->where('aktif', true)->get();
        $siswaIds = $siswa->pluck('id')->all();

        $nilaiBySiswa = $siswaIds === []
            ? collect()
            : app(SemesterAktifService::class)
                ->scope(Nilai::whereIn('siswa_id', $siswaIds), 'nilai')
                ->get()
                ->groupBy('siswa_id');
        $hasilKuisBySiswa = $siswaIds === []
            ? collect()
            : HasilKuis::whereIn('siswa_id', $siswaIds)->get()->groupBy('siswa_id');

        $dataSiswa = [];
        foreach ($siswa as $s) {
            $na = $this->nilaiService->hitungNilaiAkhirBatch(
                $nilaiBySiswa->get($s->id, collect()),
                $hasilKuisBySiswa->get($s->id, collect())
            );
            // getPredikat() mengembalikan ['huruf','label','kelas']; view
            // mencetak nilainya sebagai teks, jadi ambil hanya hurufnya.
            $predikat = $na['nilai_akhir'] > 0
                ? ($this->nilaiService->getPredikat($na['nilai_akhir'], $ringkasan->kkm)['huruf'] ?? null)
                : null;
            $dataSiswa[] = ['siswa' => $s, 'nilai' => $na['nilai_akhir'], 'predikat' => $predikat];
        }

        return view('kepsek.rekap.detail', compact('ringkasan', 'dataSiswa'));
    }

    public function unduh()
    {
        $ringkasan = RingkasanGuru::with('guru')->orderBy('nama_guru')->get();
        $filename = 'rekap-sekolah-'.date('Y-m-d').'.csv';

        return response()->streamDownload(static function () use ($ringkasan): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Guru', 'Mata Pelajaran', 'Kelas', 'Jumlah Siswa', 'Rata-rata', 'Ketuntasan (%)', 'Kehadiran (%)']);
            foreach ($ringkasan as $r) {
                fputcsv($out, array_map(static fn ($c): string => InitialPassword::sanitizeCsvCell((string) ($c ?? '')), [
                    $r->nama_guru,
                    $r->mata_pelajaran,
                    $r->kelas,
                    $r->jumlah_siswa,
                    $r->rata_rata,
                    $r->ketuntasan_persen,
                    $r->kehadiran_persen,
                ]));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
