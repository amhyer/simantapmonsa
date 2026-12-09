<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\MataPelajaran;
use App\Models\PembelajaranMendalam\HariLibur;
use App\Models\Semester;
use App\Models\TanggalRapor;
use App\Models\Tka\AssessmentItem;
use App\Models\Tka\Dimension;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\AktivitasService;
use App\Services\Navigation\SchoolDataAvailabilityService;
use App\Services\Platform\PlatformSettingService;
use App\Services\Tka\DayaSerap\TkaSdFrameworkCatalog;
use App\Services\Tka\DayaSerap\TkaSmpFrameworkCatalog;
use App\Support\SchoolLevel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformReferenceController extends Controller
{
    private const MAPEL_KURMER_SD = [
        ['kode' => 'PAI', 'nama' => 'Pendidikan Agama dan Budi Pekerti', 'kelompok' => 'Wajib', 'urutan' => 1],
        ['kode' => 'PPKN', 'nama' => 'Pendidikan Pancasila', 'kelompok' => 'Wajib', 'urutan' => 2],
        ['kode' => 'BIN', 'nama' => 'Bahasa Indonesia', 'kelompok' => 'Wajib', 'urutan' => 3],
        ['kode' => 'MTK', 'nama' => 'Matematika', 'kelompok' => 'Wajib', 'urutan' => 4],
        ['kode' => 'IPAS', 'nama' => 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'kelompok' => 'Wajib', 'urutan' => 5],
        ['kode' => 'PJOK', 'nama' => 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'kelompok' => 'Wajib', 'urutan' => 6],
        ['kode' => 'SENI', 'nama' => 'Seni dan Budaya', 'kelompok' => 'Wajib', 'urutan' => 7],
        ['kode' => 'BING', 'nama' => 'Bahasa Inggris', 'kelompok' => 'Pilihan', 'urutan' => 8],
        ['kode' => 'MULOK', 'nama' => 'Muatan Lokal Bahasa Daerah', 'kelompok' => 'Muatan Lokal', 'urutan' => 9],
    ];

    private const MAPEL_KURMER_SMP = [
        ['kode' => 'PAI', 'nama' => 'Pendidikan Agama dan Budi Pekerti', 'kelompok' => 'Wajib', 'urutan' => 1],
        ['kode' => 'PPKN', 'nama' => 'Pendidikan Pancasila', 'kelompok' => 'Wajib', 'urutan' => 2],
        ['kode' => 'BIN', 'nama' => 'Bahasa Indonesia', 'kelompok' => 'Wajib', 'urutan' => 3],
        ['kode' => 'MTK', 'nama' => 'Matematika', 'kelompok' => 'Wajib', 'urutan' => 4],
        ['kode' => 'IPA', 'nama' => 'Ilmu Pengetahuan Alam (IPA)', 'kelompok' => 'Wajib', 'urutan' => 5],
        ['kode' => 'IPS', 'nama' => 'Ilmu Pengetahuan Sosial (IPS)', 'kelompok' => 'Wajib', 'urutan' => 6],
        ['kode' => 'BING', 'nama' => 'Bahasa Inggris', 'kelompok' => 'Wajib', 'urutan' => 7],
        ['kode' => 'PJOK', 'nama' => 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'kelompok' => 'Wajib', 'urutan' => 8],
        ['kode' => 'INF', 'nama' => 'Informatika', 'kelompok' => 'Wajib', 'urutan' => 9],
        ['kode' => 'SENI', 'nama' => 'Seni, Budaya, dan Prakarya', 'kelompok' => 'Wajib', 'urutan' => 10],
        ['kode' => 'MULOK', 'nama' => 'Muatan Lokal', 'kelompok' => 'Muatan Lokal', 'urutan' => 11],
    ];

    public function index()
    {
        $tenants = Tenant::query()
            ->where('aktif', true)
            ->orderBy('nama_sekolah')
            ->get(['id', 'uuid', 'nama_sekolah', 'npsn', 'wilayah']);

        $stats = [
            'active_schools' => $tenants->count(),
            'total_libur_rows' => HariLibur::withoutGlobalScope(TenantScope::class)->count(),
            'total_mapel_rows' => MataPelajaran::withoutGlobalScope(TenantScope::class)->count(),
            'total_tgl_rapor_rows' => TanggalRapor::withoutGlobalScope(TenantScope::class)->count(),
        ];

        return view('superadmin.references.index', [
            'tenants' => $tenants,
            'stats' => $stats,
            'jenisLibur' => HariLibur::JENIS_LABELS,
        ]);
    }

    public function pushHoliday(Request $request)
    {
        $validated = $request->validate([
            'target_scope' => 'required|string|in:all,selected',
            'tenant_ids' => 'nullable|array',
            'tenant_ids.*' => 'integer|exists:tenants,id',
            'tahun_ajaran' => 'required|string|max:20',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'nama' => 'required|string|max:200',
            'jenis' => 'required|string|in:libur_nasional,libur_semester,kegiatan_sekolah,cuti_bersama',
            'keterangan' => 'nullable|string|max:500',
        ]);

        $targetIds = $this->resolveTargetTenantIds($validated['target_scope'], $validated['tenant_ids'] ?? []);
        if ($targetIds === []) {
            return back()->with('error', 'Tidak ada sekolah tujuan aktif yang dipilih.');
        }

        $synced = 0;
        foreach ($targetIds as $tid) {
            TenantContext::run($tid, function () use ($tid, $validated) {
                $existing = HariLibur::withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tid)
                    ->where('tahun_ajaran', $validated['tahun_ajaran'])
                    ->whereDate('tanggal_mulai', $validated['tanggal_mulai'])
                    ->where('nama', $validated['nama'])
                    ->first();

                if ($existing) {
                    $existing->update([
                        'tanggal_selesai' => $validated['tanggal_selesai'],
                        'jenis' => $validated['jenis'],
                        'keterangan' => $validated['keterangan'] ?? 'Sinkronisasi Kalender Dinas Pusat',
                    ]);
                } else {
                    HariLibur::withoutGlobalScope(TenantScope::class)->create([
                        'uuid' => (string) Str::uuid(),
                        'tenant_id' => $tid,
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                        'tanggal_mulai' => $validated['tanggal_mulai'],
                        'tanggal_selesai' => $validated['tanggal_selesai'],
                        'nama' => $validated['nama'],
                        'jenis' => $validated['jenis'],
                        'keterangan' => $validated['keterangan'] ?? 'Sinkronisasi Kalender Dinas Pusat',
                        'created_by' => auth()->id(),
                    ]);
                }
            });
            SchoolDataAvailabilityService::forget($tid);
            $synced++;
        }

        AktivitasService::auditPlatform(
            'Distribusi Kalender Pendidikan Pusat',
            "Menyebarkan agenda '{$validated['nama']}' ({$validated['tanggal_mulai']}) ke {$synced} sekolah"
        );

        return back()->with('success', "Agenda kalender '{$validated['nama']}' berhasil didistribusikan ke {$synced} sekolah.");
    }

    public function redirectToIndex(): RedirectResponse
    {
        return redirect()->route('superadmin.references.index');
    }

    public function pushSubjects(Request $request)
    {
        $validated = $request->validate([
            'target_scope' => 'required|string|in:all,selected',
            'tenant_ids' => 'nullable|array',
            'tenant_ids.*' => 'integer|exists:tenants,id',
            'jenjang' => 'required|string|in:SD,SMP',
        ]);

        $targetIds = $this->resolveTargetTenantIds($validated['target_scope'], $validated['tenant_ids'] ?? []);
        if ($targetIds === []) {
            return back()->with('error', 'Tidak ada sekolah tujuan aktif yang dipilih.');
        }

        $paketMapel = $validated['jenjang'] === 'SMP' ? self::MAPEL_KURMER_SMP : self::MAPEL_KURMER_SD;
        $schoolCount = 0;

        foreach ($targetIds as $tid) {
            DB::transaction(function () use ($tid, $paketMapel, $validated) {
                TenantContext::run($tid, function () use ($tid, $paketMapel, $validated) {
                    foreach ($paketMapel as $m) {
                        $existing = MataPelajaran::withoutGlobalScope(TenantScope::class)
                            ->where('tenant_id', $tid)
                            ->where('nama', $m['nama'])
                            ->where('jenjang', $validated['jenjang'])
                            ->first();

                        if ($existing) {
                            $existing->update([
                                'kode' => $existing->kode ?: $m['kode'],
                                'kelompok' => $m['kelompok'],
                                'urutan' => $m['urutan'],
                                'masuk_transkrip' => true,
                                'aktif' => true,
                            ]);
                        } else {
                            MataPelajaran::withoutGlobalScope(TenantScope::class)->create([
                                'tenant_id' => $tid,
                                'kode' => $m['kode'],
                                'nama' => $m['nama'],
                                'jenjang' => $validated['jenjang'],
                                'kelompok' => $m['kelompok'],
                                'urutan' => $m['urutan'],
                                'masuk_transkrip' => true,
                                'aktif' => true,
                            ]);
                        }
                    }
                });
            });
            SchoolDataAvailabilityService::forget($tid);
            $schoolCount++;
        }

        AktivitasService::auditPlatform(
            'Distribusi Standar Mapel Kurikulum Merdeka',
            "Menyebarkan paket Mata Pelajaran {$validated['jenjang']} ke {$schoolCount} sekolah"
        );

        return back()->with('success', "Standar Mata Pelajaran Kurikulum Merdeka ({$validated['jenjang']}) berhasil didistribusikan ke {$schoolCount} sekolah.");
    }

    public function pushTanggalRapor(Request $request)
    {
        $validated = $request->validate([
            'target_scope' => 'required|string|in:all,selected',
            'tenant_ids' => 'nullable|array',
            'tenant_ids.*' => 'integer|exists:tenants,id',
            'tahun_ajaran' => 'required|string|max:20',
            'semester' => 'required|string|in:ganjil,genap',
            'tanggal' => 'required|date',
            'tempat' => 'required|string|max:120',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $targetIds = $this->resolveTargetTenantIds($validated['target_scope'], $validated['tenant_ids'] ?? []);
        if ($targetIds === []) {
            return back()->with('error', 'Tidak ada sekolah tujuan aktif yang dipilih.');
        }

        $synced = 0;
        foreach ($targetIds as $tid) {
            TenantContext::run($tid, function () use ($tid, $validated) {
                TanggalRapor::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                    [
                        'tenant_id' => $tid,
                        'tahun_ajaran' => $validated['tahun_ajaran'],
                        'semester' => $validated['semester'],
                    ],
                    [
                        'tanggal' => $validated['tanggal'],
                        'tempat' => $validated['tempat'],
                        'keterangan' => $validated['keterangan'] ?? 'Edaran Resmi Dinas Pendidikan',
                    ]
                );
            });
            SchoolDataAvailabilityService::forget($tid);
            $synced++;
        }

        AktivitasService::auditPlatform(
            'Distribusi Tanggal Pembagian Rapor',
            "Menetapkan tanggal rapor {$validated['tahun_ajaran']} ({$validated['semester']}) = {$validated['tanggal']} ke {$synced} sekolah"
        );

        return back()->with('success', "Tanggal pembagian rapor resmi berhasil diterapkan serentak ke {$synced} sekolah.");
    }

    public function pushTkaFramework(Request $request)
    {
        $validated = $request->validate([
            'target_scope' => 'required|string|in:all,selected',
            'tenant_ids' => 'nullable|array',
            'tenant_ids.*' => 'integer|exists:tenants,id',
            'jenjang_mode' => 'required|string|in:auto,SD,SMP',
            'rerata_kab_bin' => 'nullable|numeric|min:0|max:100',
            'rerata_kab_mat' => 'nullable|numeric|min:0|max:100',
        ]);

        $targetIds = $this->resolveTargetTenantIds($validated['target_scope'], $validated['tenant_ids'] ?? []);
        if ($targetIds === []) {
            return back()->with('error', 'Tidak ada sekolah tujuan aktif yang dipilih.');
        }

        // Opsional: simpan pembaruan angka benchmark Kota Makassar bila diisi Super Admin
        if ($request->filled('rerata_kab_bin') || $request->filled('rerata_kab_mat')) {
            foreach (['sd', 'smp'] as $lvl) {
                if ($validated['jenjang_mode'] !== 'auto' && strtolower($validated['jenjang_mode']) !== $lvl) {
                    continue;
                }
                $override = [];
                if ($request->filled('rerata_kab_bin')) {
                    $override['bahasa_indonesia']['rerata_kab'] = round((float) $validated['rerata_kab_bin'], 2);
                }
                if ($request->filled('rerata_kab_mat')) {
                    $override['matematika']['rerata_kab'] = round((float) $validated['rerata_kab_mat'], 2);
                }
                PlatformSettingService::savePlainMany([
                    'tka_benchmark_overrides_'.$lvl => json_encode($override),
                ], auth()->id());
            }
        }

        $synced = 0;
        foreach ($targetIds as $tid) {
            $jenjang = $validated['jenjang_mode'] === 'auto'
                ? (in_array(SchoolLevel::current($tid), ['SMP', 'MTs'], true) ? 'SMP' : 'SD')
                : $validated['jenjang_mode'];

            $catalogs = $jenjang === 'SMP'
                ? [TkaSmpFrameworkCatalog::bahasaIndonesia(), TkaSmpFrameworkCatalog::matematika()]
                : [TkaSdFrameworkCatalog::bahasaIndonesia(), TkaSdFrameworkCatalog::matematika()];

            TenantContext::run($tid, function () use ($tid, $catalogs) {
                $semester = Semester::withoutGlobalScope(TenantScope::class)
                    ->where('tenant_id', $tid)
                    ->orderByDesc('semester_id')
                    ->first();

                if (! $semester) {
                    $semester = Semester::withoutGlobalScope(TenantScope::class)->create([
                        'tenant_id' => $tid,
                        'semester_id' => '20252',
                        'tahun_ajaran' => '2025/2026',
                        'nama_semester' => 'genap',
                    ]);
                }

                foreach ($catalogs as $cat) {
                    foreach ($cat['groups'] as $grp) {
                        $kodeUnik = "T{$tid}-{$grp['kode']}";
                        $dim = Dimension::withoutGlobalScope(TenantScope::class)->withTrashed()->updateOrCreate(
                            ['kode_dimensi' => $kodeUnik],
                            [
                                'tenant_id' => $tid,
                                'semester_id' => $semester->id,
                                'nama_dimensi' => "{$cat['nama_mapel']} - {$grp['nama']}",
                                'deskripsi' => "Kerangka Resmi TKA Kemendikdasmen 2025/2026 ({$cat['jenjang']}) — Benchmark Makassar: {$grp['kab']}%",
                                'kategori' => 'berdaya_saing',
                                'bobot' => 1.0,
                                'rubrik_penilaian' => [
                                    '1' => 'Kurang',
                                    '2' => 'Memadai',
                                    '3' => 'Baik',
                                    '4' => 'Istimewa (Nilai >= 95)',
                                ],
                                'threshold_siap' => 3.0,
                                'aktif' => true,
                                'deleted_at' => null,
                            ]
                        );

                        foreach ($grp['subgroups'] as $sub) {
                            foreach ($sub['items'] as $item) {
                                AssessmentItem::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                                    [
                                        'tenant_id' => $tid,
                                        'dimension_id' => $dim->id,
                                        'urutan' => (int) $item['butir'],
                                    ],
                                    [
                                        'indikator' => Str::limit($item['teks'], 240, ''),
                                        'pertanyaan_penilaian' => "[{$sub['nama']}] {$item['teks']} (Benchmark Makassar: {$item['kab']}%)",
                                        'tipe_jawaban' => 'skala_1_4',
                                        'bobot_item' => 1.0,
                                    ]
                                );
                            }
                        }
                    }
                }
            });

            SchoolDataAvailabilityService::forget($tid);
            $synced++;
        }

        AktivitasService::auditPlatform(
            'Distribusi Kisi-Kisi & Benchmark Resmi TKA',
            "Menyebarkan kerangka dimensi & indikator TKA Kemendikdasmen ({$validated['jenjang_mode']}) ke {$synced} sekolah"
        );

        return back()->with('success', "Kerangka resmi Dimensi & 60 Indikator TKA Kemendikdasmen berhasil didistribusikan ke {$synced} sekolah.");
    }

    /**
     * @param  array<int, int|string>  $selectedIds
     * @return array<int, int>
     */
    private function resolveTargetTenantIds(string $scope, array $selectedIds): array
    {
        if ($scope === 'selected') {
            return Tenant::query()
                ->whereIn('id', array_map('intval', $selectedIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return Tenant::query()
            ->where('aktif', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
