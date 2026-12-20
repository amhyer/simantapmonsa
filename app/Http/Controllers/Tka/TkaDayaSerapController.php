<?php

namespace App\Http\Controllers\Tka;

use App\Http\Controllers\Controller;
use App\Models\JadwalPelajaran;
use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Tka\DayaSerap\TkaDayaSerapService;
use App\Support\InitialPassword;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TkaDayaSerapController extends Controller
{
    public function index(Request $request, TkaDayaSerapService $service)
    {
        $user = $request->user();
        $peran = (string) $user->peran;
        $tenantId = TenantContext::id() ?? ($user->tenant_id !== null ? (int) $user->tenant_id : null);

        $mapelKey = $request->query('mapel') === 'matematika' ? 'matematika' : 'bahasa_indonesia';
        $jenjangReq = $request->filled('jenjang') ? (string) $request->query('jenjang') : null;
        $kelasFilter = trim((string) $request->query('kelas', ''));
        $tabMode = $request->query('tab') === 'statistik' ? 'statistik' : 'daya-serap';

        $siswaList = $peran === 'guru'
            ? $this->resolveGuruSiswa($user->id, $tenantId)
            : null;

        $report = $service->buildReport(
            $jenjangReq,
            $mapelKey,
            $kelasFilter,
            $siswaList,
            $tenantId
        );

        $routeIndex = match ($peran) {
            'admin' => 'admin.tka.daya-serap.index',
            'kepsek' => 'kepsek.tka-daya-serap.index',
            default => 'guru.tka.daya-serap.index',
        };

        $routeExport = match ($peran) {
            'admin' => 'admin.tka.daya-serap.export',
            'kepsek' => 'kepsek.tka-daya-serap.export',
            default => 'guru.tka.daya-serap.export',
        };

        return view('tka.daya-serap.index', [
            'peran' => $peran,
            'tabMode' => $tabMode,
            'report' => $report,
            'routeIndex' => $routeIndex,
            'routeExport' => $routeExport,
        ]);
    }

    public function exportCsv(Request $request, TkaDayaSerapService $service): StreamedResponse
    {
        $user = $request->user();
        $peran = (string) $user->peran;
        $tenantId = TenantContext::id() ?? ($user->tenant_id !== null ? (int) $user->tenant_id : null);

        $mapelKey = $request->query('mapel') === 'matematika' ? 'matematika' : 'bahasa_indonesia';
        $jenjangReq = $request->filled('jenjang') ? (string) $request->query('jenjang') : null;
        $kelasFilter = trim((string) $request->query('kelas', ''));

        $siswaList = $peran === 'guru'
            ? $this->resolveGuruSiswa($user->id, $tenantId)
            : null;

        $report = $service->buildReport(
            $jenjangReq,
            $mapelKey,
            $kelasFilter,
            $siswaList,
            $tenantId
        );

        $filename = sprintf(
            'daya-serap-tka-%s-%s-%s.csv',
            strtolower($report['jenjang']),
            $report['mapel_key'],
            now()->format('Ymd-His')
        );

        return response()->streamDownload(function () use ($report): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Jenjang',
                'Mata Pelajaran',
                $report['group_label'],
                'Subkompetensi / Subelemen',
                'No. Butir',
                'Indikator Soal Resmi TKA',
                'Sekolah/Kelas (%)',
                'Kota Makassar (%)',
                'Provinsi Sulsel (%)',
                'Nasional (%)',
                'Selisih vs Makassar (%)',
                'Status Prioritas',
            ]);

            foreach ($report['groups'] as $grp) {
                foreach ($grp['subgroups'] as $sub) {
                    foreach ($sub['items'] as $item) {
                        fputcsv($out, array_map(static fn ($c): string => InitialPassword::sanitizeCsvCell((string) ($c ?? '')), [
                            $report['jenjang'],
                            $report['nama_mapel'],
                            $grp['nama'],
                            $sub['nama'],
                            $item['butir'],
                            $item['teks'],
                            $item['sekolah'] !== null ? number_format((float) $item['sekolah'], 2, '.', '') : '-',
                            number_format((float) $item['kab'], 2, '.', ''),
                            number_format((float) $item['prov'], 2, '.', ''),
                            number_format((float) $item['nas'], 2, '.', ''),
                            $item['selisih_kab'] !== null ? (($item['selisih_kab'] >= 0 ? '+' : '').number_format((float) $item['selisih_kab'], 2, '.', '')) : '-',
                            $item['perlu_penguatan'] ? 'Perlu Penguatan' : 'Memadai/Unggul',
                        ]));
                    }
                }
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Ambil siswa yang diampu guru (baik sebagai guru kelas/pemilik maupun guru mapel/wali kelas).
     *
     * @return EloquentCollection<int, Siswa>
     */
    private function resolveGuruSiswa(int $guruId, ?int $tenantId): EloquentCollection
    {
        // Wali kelas ditandai lewat rombel.guru_id (relasi Rombel::guru()).
        // Jangan pakai 'wali_kelas_id' — kolom itu tidak ada di skema; SQLite
        // mendiamkannya (identifier dikutip ganda dianggap literal string),
        // tetapi PostgreSQL error dan menggugurkan transaksi.
        $rombelIds = Rombel::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('guru_id', $guruId)
            ->pluck('id')
            ->all();

        $jadwalKelas = JadwalPelajaran::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('guru_id', $guruId)
            ->pluck('kelas')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Siswa::query()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('aktif', true)
            ->where(function ($q) use ($guruId, $rombelIds, $jadwalKelas) {
                $q->where('guru_id', $guruId);
                if ($rombelIds !== []) {
                    $q->orWhereIn('rombel_id', $rombelIds);
                }
                if ($jadwalKelas !== []) {
                    $q->orWhereIn('kelas', $jadwalKelas);
                }
            })
            ->orderBy('kelas')
            ->orderBy('nama_peserta_didik')
            ->get(['id', 'uuid', 'nama_peserta_didik', 'nis', 'kelas']);
    }
}
