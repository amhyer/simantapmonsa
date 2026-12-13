<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PembelajaranMendalam\CapaianPembelajaran;
use App\Models\PembelajaranMendalam\TujuanPembelajaranPm;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rekap verifikasi TP/CP seluruh guru untuk admin (parity e-Rapor
 * "Data TP Lengkap" & "Data CP Lengkap"). Bersifat baca-saja: guru tetap
 * menjadi pemilik data melalui modul Pembelajaran Mendalam.
 */
class PmRekapController extends Controller
{
    public function cp(Request $request): View
    {
        $tenantId = TenantContext::id();
        $mapelFilter = trim((string) $request->query('mapel', ''));
        $faseFilter = trim((string) $request->query('fase', ''));
        $cari = trim((string) $request->query('q', ''));

        $query = CapaianPembelajaran::query()
            ->with('guru:id,nama_lengkap')
            ->orderBy('nama_mapel')
            ->orderBy('fase')
            ->orderBy('urutan');

        if ($mapelFilter !== '') {
            $query->where('nama_mapel', $mapelFilter);
        }
        if ($faseFilter !== '') {
            $query->where('fase', $faseFilter);
        }
        if ($cari !== '') {
            $query->where(function ($q) use ($cari): void {
                $q->where('elemen', 'like', "%{$cari}%")
                    ->orWhere('deskripsi', 'like', "%{$cari}%")
                    ->orWhere('nama_mapel', 'like', "%{$cari}%");
            });
        }

        $mapelList = CapaianPembelajaran::query()
            ->whereNotNull('nama_mapel')
            ->distinct()
            ->orderBy('nama_mapel')
            ->pluck('nama_mapel');

        return view('admin.pm.cp-lengkap', [
            'cpList' => $query->paginate(25)->withQueryString(),
            'mapelList' => $mapelList,
            'faseLabels' => CapaianPembelajaran::faseLabelsFor($tenantId),
            'mapelFilter' => $mapelFilter,
            'faseFilter' => $faseFilter,
            'cari' => $cari,
        ]);
    }

    public function tp(Request $request): View
    {
        $tenantId = TenantContext::id();
        $mapelFilter = trim((string) $request->query('mapel', ''));
        $faseFilter = trim((string) $request->query('fase', ''));
        $cari = trim((string) $request->query('q', ''));

        $query = TujuanPembelajaranPm::query()
            ->with([
                'guru:id,nama_lengkap',
                'cp:id,nama_mapel,fase,elemen',
            ])
            ->orderBy('nama_mapel')
            ->orderBy('fase')
            ->orderBy('urutan');

        if ($mapelFilter !== '') {
            $query->where('nama_mapel', $mapelFilter);
        }
        if ($faseFilter !== '') {
            $query->where('fase', $faseFilter);
        }
        if ($cari !== '') {
            $query->where(function ($q) use ($cari): void {
                $q->where('kode_tp', 'like', "%{$cari}%")
                    ->orWhere('elemen', 'like', "%{$cari}%")
                    ->orWhere('deskripsi', 'like', "%{$cari}%");
            });
        }

        $mapelList = TujuanPembelajaranPm::query()
            ->whereNotNull('nama_mapel')
            ->distinct()
            ->orderBy('nama_mapel')
            ->pluck('nama_mapel');

        return view('admin.pm.tp-lengkap', [
            'tpList' => $query->paginate(25)->withQueryString(),
            'mapelList' => $mapelList,
            'faseLabels' => CapaianPembelajaran::faseLabelsFor($tenantId),
            'mapelFilter' => $mapelFilter,
            'faseFilter' => $faseFilter,
            'cari' => $cari,
        ]);
    }
}
