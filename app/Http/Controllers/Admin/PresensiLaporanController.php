<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Presensi\Laporan\PresensiLaporanExporter;
use App\Services\Presensi\Laporan\PresensiRekapQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PresensiLaporanController extends Controller
{
    public function __construct(
        private readonly PresensiRekapQuery $rekapQuery,
        private readonly PresensiLaporanExporter $exporter,
    ) {}

    public function index(Request $request)
    {
        $params = $this->resolveParams($request);
        $data = $this->rekapQuery->buildReportData($params);
        $sekolah = SekolahSettings::first();
        $kelasList = Siswa::where('aktif', true)->whereNotNull('kelas')->distinct()->pluck('kelas')->sort()->values();
        $pegawaiFilterList = User::forSchool()->whereIn('peran', ['guru', 'tendik', 'kepsek'])
            ->where('aktif', true)
            ->orderBy('peran')
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'nip', 'peran']);

        return view('admin.presensi.laporan', array_merge($params, $data, [
            'sekolah' => $sekolah,
            'kelasList' => $kelasList,
            'pegawaiFilterList' => $pegawaiFilterList,
        ]));
    }

    public function cetak(Request $request)
    {
        $params = $this->resolveParams($request);
        $sekolah = SekolahSettings::first();
        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;
        $kelasList = Siswa::where('aktif', true)->whereNotNull('kelas')->distinct()->pluck('kelas')->sort()->values();
        $pegawaiFilterList = User::forSchool()->whereIn('peran', ['guru', 'tendik', 'kepsek'])
            ->where('aktif', true)
            ->orderBy('peran')
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'nip', 'peran']);

        if ($params['kategori'] === 'siswa') {
            $data = $this->rekapQuery->buildSiswaCetakData($params);

            return view('admin.presensi.cetak', array_merge($params, $data, [
                'sekolah' => $sekolah,
                'selectedUserId' => null,
                'kelasList' => $kelasList,
                'pegawaiFilterList' => $pegawaiFilterList,
            ]));
        }

        $data = $this->rekapQuery->buildPegawaiCetakData($params, $userId);

        return view('admin.presensi.cetak', array_merge($params, $data, [
            'sekolah' => $sekolah,
            'selectedUserId' => $userId,
            'kelasList' => $kelasList,
            'pegawaiFilterList' => $pegawaiFilterList,
        ]));
    }

    public function export(Request $request): StreamedResponse
    {
        $params = $this->resolveParams($request);
        $data = $this->rekapQuery->buildReportData($params);
        $kategori = $params['kategori'];
        $periode = $params['periode'];

        $filename = sprintf(
            'Laporan_Presensi_%s_%s_%s.csv',
            strtoupper($kategori),
            ucfirst($periode),
            $periode === 'harian' ? $params['tanggal'] : ($periode === 'bulanan' ? $params['tahun'].'-'.str_pad((string) $params['bulan'], 2, '0', STR_PAD_LEFT) : $params['tahun'])
        );

        return response()->streamDownload(function () use ($params, $data) {
            $handle = fopen('php://output', 'w');
            $this->exporter->writeCsv($handle, $params, $data);
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function resolveParams(Request $request): array
    {
        $kategori = $request->input('kategori', 'guru');
        if (! in_array($kategori, ['guru', 'tendik', 'pegawai', 'siswa'], true)) {
            $kategori = 'guru';
        }

        $periode = $request->input('periode', 'harian');
        if (! in_array($periode, ['harian', 'bulanan', 'tahunan'], true)) {
            $periode = 'harian';
        }

        $tanggal = $request->input('tanggal') ?: now()->toDateString();
        try {
            $tanggalRef = Carbon::parse($tanggal);
        } catch (\Throwable) {
            $tanggalRef = now();
            $tanggal = $tanggalRef->toDateString();
        }

        $bulan = (int) ($request->input('bulan') ?: $tanggalRef->month);
        if ($bulan < 1 || $bulan > 12) {
            $bulan = (int) $tanggalRef->month;
        }

        $tahun = (int) ($request->input('tahun') ?: $tanggalRef->year);
        if ($tahun < 2000 || $tahun > 2100) {
            $tahun = (int) $tanggalRef->year;
        }

        $search = trim((string) $request->input('search', ''));
        $kelas = trim((string) $request->input('kelas', ''));
        $userId = $request->filled('user_id') ? (int) $request->input('user_id') : null;

        $tanggalCetakRaw = $request->input('tanggal_cetak');
        try {
            $tanggalCetak = $tanggalCetakRaw
                ? Carbon::parse($tanggalCetakRaw)->toDateString()
                : now()->toDateString();
        } catch (\Throwable) {
            $tanggalCetak = now()->toDateString();
        }

        $tampilkanWaktu = $request->boolean('tampilkan_waktu');

        return compact(
            'kategori',
            'periode',
            'tanggal',
            'bulan',
            'tahun',
            'search',
            'kelas',
            'userId',
            'tanggalCetak',
            'tampilkanWaktu'
        );
    }

    public static function formatDuration(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0j 0m';
        }

        $hours = intdiv($minutes, 60);
        $remMinutes = $minutes % 60;

        return "{$hours}j {$remMinutes}m";
    }

    public static function formatShortHours(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0j';
        }

        $hours = intdiv($minutes, 60);
        $remMinutes = $minutes % 60;

        return $remMinutes > 0 ? "{$hours}j {$remMinutes}m" : "{$hours}j";
    }

    public static function formatDurationDetailed(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 Jam 0 Menit';
        }

        $hours = intdiv($minutes, 60);
        $remMinutes = $minutes % 60;

        return "{$hours} Jam {$remMinutes} Menit";
    }
}
