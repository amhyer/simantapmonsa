<?php

namespace App\Services\Admin;

use App\Models\DapodikConfig;
use App\Models\DapodikSyncLog;
use App\Models\KegiatanKokurikuler;
use App\Models\KelompokKokurikuler;
use App\Models\MataPelajaran;
use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\TanggalRapor;
use App\Models\TemaKokurikuler;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Support\TenantMode;
use App\Services\Backup\BackupDirectory;
use App\Services\SemesterAktifService;

class StatusKerjaAdminService
{
    /**
     * Susun daftar Status Kerja Administrator / Checklist Kesiapan Rapor
     * beserta persentase per item (0-100) dan progres keseluruhan.
     *
     * @return array{items: list<array{label: string, done: bool, percent: float, route: string}>, progres: float}
     */
    public function build(?int $activeSemesterId = null, ?bool $hasBackup = null, ?bool $includeDapodikPush = null): array
    {
        $semesterService = app(SemesterAktifService::class);
        $semesterAktif = $semesterService->current();
        $activeSemesterId ??= $semesterAktif !== null ? (int) $semesterAktif->id : null;

        $dapodikConfig = DapodikConfig::first();
        $sekolahSettings = SekolahSettings::first();
        $pengaturanSekolah = $sekolahSettings?->pengaturan ?? [];
        $lastSyncExists = DapodikSyncLog::exists();

        $totalSiswa = $semesterService->scope(Siswa::where('aktif', true), null, $activeSemesterId)->count();
        $syncedSiswa = $semesterService->scope(Siswa::where('aktif', true)->whereNotNull('dapodik_id'), null, $activeSemesterId)->count();
        $siswaPercent = $totalSiswa > 0 ? min(100.0, round(($syncedSiswa / $totalSiswa) * 100, 2)) : 0.0;

        $totalKegiatan = KegiatanKokurikuler::count();
        $kegiatanDenganDpl = KegiatanKokurikuler::whereNotNull('deskripsi')->where('deskripsi', '!=', '')->count();
        $totalKelompok = KelompokKokurikuler::count();
        $kelompokDenganAnggota = KelompokKokurikuler::has('anggota')->count();
        $kelompokDenganKegiatan = KelompokKokurikuler::whereNotNull('kegiatan_id')->count();

        if ($hasBackup === null) {
            $canSeeGlobal = ! TenantMode::isMultiSchool() || auth()->user()?->peran === 'super_admin';
            $tenantId = $canSeeGlobal ? null : (auth()->user()?->tenant_id ?? TenantContext::id());
            $disk = BackupDirectory::disk();
            $dir = BackupDirectory::forTenant($tenantId !== null ? (int) $tenantId : null);
            $backupFiles = ($canSeeGlobal || $tenantId !== null)
                ? array_filter($disk->files($dir), fn (string $f) => str_ends_with($f, '.json'))
                : [];
            $hasBackup = count($backupFiles) > 0;
        }

        $terkirimErapor = $semesterService->scope(
            NilaiErapot::where('terkirim_erapor', true),
            null,
            $activeSemesterId
        )->exists();
        $adaNilaiErapor = $semesterService->scope(NilaiErapot::query(), null, $activeSemesterId)->exists();

        $kodeSem = $semesterAktif?->semester_id ? ' '.$semesterAktif->semester_id : '';
        $jmlTema = TemaKokurikuler::count();

        $items = [
            $this->item('Menyimpan data koneksi webservice', ! empty($dapodikConfig?->npsn) && ! empty($dapodikConfig?->token), 'admin.dapodik.index'),
            $this->item("Ambil Data Dapodik{$kodeSem}", $lastSyncExists, 'admin.dapodik.index'),
            $this->item('Menambah Data Administrator', User::where('peran', 'admin')->exists(), 'admin.users.index'),
            $this->item('Generate User Guru dan Siswa', User::where('peran', 'guru')->exists() && User::where('peran', 'siswa')->exists(), 'admin.users.index'),
            $this->item('Edit Data Kepala Sekolah', ! empty($sekolahSettings?->kepala_sekolah), 'admin.sekolah.index'),
            $this->item('Update Tanda Tangan Kepala Sekolah', ! empty($pengaturanSekolah['ttd_kepala_sekolah']) || ! empty($pengaturanSekolah['ttd_kepsek']), 'admin.referensi.logo-ttd'),
            $this->item('Update Gelar Guru', $semesterService->scope(Ptk::query(), null, $activeSemesterId)->where(fn ($q) => $q->whereNotNull('gelar_belakang')->orWhereNotNull('gelar_depan'))->exists(), 'admin.referensi.guru'),
            [
                'label' => 'Update Data Siswa',
                'done' => $syncedSiswa > 0,
                'percent' => $siswaPercent,
                'route' => 'admin.users.siswa',
            ],
            $this->item('Mapping Mapel Rapor', MataPelajaran::where('urutan', '>', 0)->orWhereNotNull('kelompok')->exists(), 'admin.referensi.mapping-rapor'),
            $this->item('Update data logo pemda', ! empty($pengaturanSekolah['logo_pemda']), 'admin.referensi.logo-ttd'),
            $this->item('Update data logo sekolah', ! empty($pengaturanSekolah['logo_sekolah']), 'admin.referensi.logo-ttd'),
            $this->item('Update data Kop Sekolah', ! empty($pengaturanSekolah['kop_sekolah']), 'admin.referensi.logo-ttd'),
            $this->item('Update tanggal rapor', TanggalRapor::exists(), 'admin.referensi.tanggal-rapor'),
            $this->item($jmlTema > 0 ? "Update {$jmlTema} tema kokurikuler" : 'Update tema kokurikuler', $jmlTema > 0, 'admin.kokurikuler.tema'),
            $this->item('Update data kegiatan kokurikuler', $totalKegiatan > 0, 'admin.kokurikuler.kegiatan'),
            [
                'label' => 'Update data DPL kegiatan kokurikuler',
                'done' => $kegiatanDenganDpl > 0,
                'percent' => $totalKegiatan > 0 ? min(100.0, round(($kegiatanDenganDpl / $totalKegiatan) * 100, 2)) : 0.0,
                'route' => 'admin.kokurikuler.kegiatan',
            ],
            $this->item('Update data Kelompok kokurikuler', $totalKelompok > 0, 'admin.kokurikuler.kelompok'),
            [
                'label' => 'Update data anggota kelompok kokurikuler',
                'done' => $kelompokDenganAnggota > 0,
                'percent' => $totalKelompok > 0 ? min(100.0, round(($kelompokDenganAnggota / $totalKelompok) * 100, 2)) : 0.0,
                'route' => 'admin.kokurikuler.kelompok',
            ],
            [
                'label' => 'Update data kegiatan kokurikuler tiap kelompok',
                'done' => $kelompokDenganKegiatan > 0,
                'percent' => $totalKelompok > 0 ? min(100.0, round(($kelompokDenganKegiatan / $totalKelompok) * 100, 2)) : 0.0,
                'route' => 'admin.kokurikuler.kelompok',
            ],
            $this->item('Validasi Kelengkapan Nilai Rapor', $adaNilaiErapor, 'admin.cetak.kelengkapan'),
            $this->item('Backup data e-Rapor', $hasBackup, 'admin.backup.index'),
        ];

        $showPush = $includeDapodikPush ?? (bool) config('dapodik.push_enabled', false);
        if ($showPush) {
            $items[] = $this->item('Kirim Nilai Ke Dapodik', $terkirimErapor, 'admin.dapodik.push.index');
        }

        $progres = count($items) > 0
            ? round(collect($items)->avg('percent'), 2)
            : 0.0;

        return [
            'items' => $items,
            'progres' => $progres,
        ];
    }

    /**
     * @return array{label: string, done: bool, percent: float, route: string}
     */
    private function item(string $label, bool $done, string $route): array
    {
        return [
            'label' => $label,
            'done' => $done,
            'percent' => $done ? 100.0 : 0.0,
            'route' => $route,
        ];
    }
}
