<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Jobs\ExportBackupJob;
use App\Models\DapodikSyncLog;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\AktivitasService;
use App\Services\Backup\BackupDirectory;
use App\Support\SchemaTableCache;
use App\Support\ThrottledFailureLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PlatformMonitoringController extends Controller
{
    public function index(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');
        $tenants = Tenant::query()->orderBy('nama_sekolah')->get();
        $tenantIds = $tenants->pluck('id')->all();

        $siswaCounts = Siswa::withoutGlobalScope(TenantScope::class)->withTrashed()
            ->when(SchemaTableCache::hasColumn('siswa', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->whereIn('tenant_id', $tenantIds)
            ->select('tenant_id', DB::raw('count(*) as total'))
            ->groupBy('tenant_id')
            ->pluck('total', 'tenant_id');

        $ptkCounts = Ptk::withoutGlobalScope('schoolOwnership')
            ->when(SchemaTableCache::hasColumn('ptk', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->whereIn('tenant_id', $tenantIds)
            ->select('tenant_id', DB::raw('count(*) as total'))
            ->groupBy('tenant_id')
            ->pluck('total', 'tenant_id');

        $rombelCounts = Rombel::withoutGlobalScope(TenantScope::class)
            ->when(SchemaTableCache::hasColumn('rombel', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->whereIn('tenant_id', $tenantIds)
            ->select('tenant_id', DB::raw('count(*) as total'))
            ->groupBy('tenant_id')
            ->pluck('total', 'tenant_id');

        $nilaiCounts = NilaiErapot::withoutGlobalScope(TenantScope::class)
            ->whereIn('tenant_id', $tenantIds)
            ->select('tenant_id', DB::raw('count(*) as total'))
            ->groupBy('tenant_id')
            ->pluck('total', 'tenant_id');

        $sekolahMap = SekolahSettings::withoutGlobalScope(TenantScope::class)
            ->whereIn('tenant_id', $tenantIds)
            ->get(['tenant_id', 'kepala_sekolah', 'npsn'])
            ->keyBy('tenant_id');

        $lastSyncMap = [];
        if (SchemaTableCache::has('dapodik_sync_logs') && SchemaTableCache::hasColumn('dapodik_sync_logs', 'tenant_id')) {
            $logs = DapodikSyncLog::withoutGlobalScope('tenant')
                ->whereIn('tenant_id', $tenantIds)
                ->orderByDesc('created_at')
                ->get(['tenant_id', 'tipe', 'berhasil', 'gagal', 'created_at']);
            foreach ($logs as $lg) {
                if (! isset($lastSyncMap[$lg->tenant_id])) {
                    $lastSyncMap[$lg->tenant_id] = $lg;
                }
            }
        }

        $backupDisk = BackupDirectory::disk();
        $rows = [];
        $summary = [
            'total' => $tenants->count(),
            'sudah_sinkron' => 0,
            'sudah_backup' => 0,
            'belum_backup' => 0,
            'total_nilai_rapor' => (int) $nilaiCounts->sum(),
        ];

        foreach ($tenants as $t) {
            $tid = (int) $t->id;
            $siswa = (int) ($siswaCounts[$tid] ?? 0);
            $ptk = (int) ($ptkCounts[$tid] ?? 0);
            $rombel = (int) ($rombelCounts[$tid] ?? 0);
            $nilai = (int) ($nilaiCounts[$tid] ?? 0);
            $sek = $sekolahMap->get($tid);
            $lastSync = $lastSyncMap[$tid] ?? null;

            $backupCount = 0;
            $lastBackupTs = null;
            try {
                $files = $backupDisk->files(BackupDirectory::forTenant($tid));
                $backupCount = count($files);
                foreach ($files as $f) {
                    $ts = (int) $backupDisk->lastModified($f);
                    if ($lastBackupTs === null || $ts > $lastBackupTs) {
                        $lastBackupTs = $ts;
                    }
                }
            } catch (\Throwable $e) {
                ThrottledFailureLogger::report(
                    'Gagal membaca timestamp backup terakhir pada pemantauan platform.',
                    'platform_monitoring_backup_fail:',
                    'last_backup_ts',
                    $e,
                );
            }

            $poin = 0;
            if (! empty($sek?->kepala_sekolah)) {
                $poin += 20;
            }
            if ($siswa > 0 || $ptk > 0) {
                $poin += 25;
                $summary['sudah_sinkron']++;
            }
            if ($rombel > 0) {
                $poin += 20;
            }
            if ($nilai > 0) {
                $poin += 20;
            }
            if ($backupCount > 0) {
                $poin += 15;
                $summary['sudah_backup']++;
            } else {
                $summary['belum_backup']++;
            }

            $item = [
                'tenant' => $t,
                'siswa' => $siswa,
                'ptk' => $ptk,
                'rombel' => $rombel,
                'nilai' => $nilai,
                'kepsek' => $sek?->kepala_sekolah,
                'last_sync' => $lastSync,
                'backup_count' => $backupCount,
                'last_backup_human' => $lastBackupTs ? now()->setTimestamp($lastBackupTs)->diffForHumans() : null,
                'score' => $poin,
            ];

            if ($filter === 'no_backup' && $backupCount > 0) {
                continue;
            }
            if ($filter === 'empty_data' && ($siswa > 0 || $ptk > 0)) {
                continue;
            }

            $rows[] = $item;
        }

        return view('superadmin.monitoring.index', compact('rows', 'summary', 'filter'));
    }

    public function triggerBackup(Tenant $tenant): RedirectResponse
    {
        dispatch(new ExportBackupJob((int) $tenant->id));

        AktivitasService::auditPlatform(
            'Backup Terpusat oleh Super Admin',
            "Super Admin menjadwalkan arsip cadangan data untuk sekolah '{$tenant->nama_sekolah}' (NPSN: {$tenant->npsn}).",
            (int) $tenant->id,
            'tenants',
            $tenant->id
        );

        return back()->with('success', "Permintaan backup data untuk '{$tenant->nama_sekolah}' sedang diproses di latar belakang. Berkas akan tersimpan di folder isolasi sekolah.");
    }

    public function updateFeatures(Request $request, Tenant $tenant): RedirectResponse
    {
        $meta = is_array($tenant->meta) ? $tenant->meta : [];
        $meta['features'] = [
            'erapor' => $request->boolean('feat_erapor'),
            'cbt' => $request->boolean('feat_cbt'),
            'ai' => $request->boolean('feat_ai'),
            'presensi' => $request->boolean('feat_presensi'),
        ];
        $tenant->forceFill(['meta' => $meta])->save();

        AktivitasService::auditPlatform(
            'Pengaturan Modul Sekolah',
            "Super Admin memperbarui izin modul layanan untuk '{$tenant->nama_sekolah}'.",
            (int) $tenant->id,
            'tenants',
            $tenant->id
        );

        return back()->with('success', "Pengaturan modul layanan sekolah '{$tenant->nama_sekolah}' berhasil diperbarui.");
    }
}
