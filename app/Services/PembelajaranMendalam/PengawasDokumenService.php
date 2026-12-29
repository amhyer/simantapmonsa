<?php

namespace App\Services\PembelajaranMendalam;

use App\Models\PembelajaranMendalam\VisitasiPengawas;
use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan berkas tanda tangan digital Pengawas Sekolah dan pembuatan
 * laporan kepengawasan semester PDF (diekstrak dari Pengawas\DashboardController).
 */
class PengawasDokumenService
{
    public function __construct(
        private readonly PembelajaranContextService $ctx,
        private readonly PengawasAnalyticsService $analytics,
        private readonly PengawasObservasiScopeService $observasiScope,
    ) {}

    /**
     * @param  array{nama_pengawas: string, nip_pengawas?: ?string, ttd_pengawas_canvas?: ?string}  $data
     */
    public function simpanTandaTangan(
        User $pengawas,
        ?int $tenantId,
        array $data,
        ?UploadedFile $uploadedFile = null,
    ): void {
        $namaSekolahDefault = ($tenantId !== null ? Tenant::query()->whereKey($tenantId)->value('nama_sekolah') : null)
            ?: (SekolahSettings::withoutGlobalScope(TenantScope::class)
                ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereNotNull('nama_sekolah')
                ->whereNotIn('nama_sekolah', ['SDN SIMANTAP', 'Sekolah Dasar'])
                ->value('nama_sekolah') ?: config('app.name', 'SIMANTAP'));

        $sekolah = SekolahSettings::firstOrCreate(
            ['tenant_id' => $tenantId],
            ['guru_id' => $pengawas->id, 'nama_sekolah' => $namaSekolahDefault]
        );
        if (in_array($sekolah->nama_sekolah, ['SDN SIMANTAP', 'Sekolah Dasar'], true)) {
            $sekolah->nama_sekolah = $namaSekolahDefault;
        }

        $cfgSekolah = is_array($sekolah->pengaturan) ? $sekolah->pengaturan : [];
        $cfgSekolah['nama_pengawas'] = $data['nama_pengawas'];
        $cfgSekolah['nip_pengawas'] = $data['nip_pengawas'] ?? '';

        $pengawasDir = $tenantId !== null ? "private/identitas/ttd_pengawas/tenant-{$tenantId}" : 'private/identitas/ttd_pengawas';

        if ($uploadedFile !== null) {
            $this->deleteIdentitasFile($cfgSekolah['ttd_pengawas'] ?? null);
            $cfgSekolah['ttd_pengawas'] = $uploadedFile->store($pengawasDir, 'local');
        } elseif (! empty($data['ttd_pengawas_canvas']) && str_starts_with($data['ttd_pengawas_canvas'], 'data:image/png;base64,')) {
            $raw = base64_decode(substr($data['ttd_pengawas_canvas'], strlen('data:image/png;base64,')), true);
            $imageInfo = is_string($raw) ? @getimagesizefromstring($raw) : false;
            $isValidPng = $raw !== false
                && strlen($raw) > 100
                && strlen($raw) <= 1048576
                && str_starts_with($raw, "\x89PNG\r\n\x1a\n")
                && is_array($imageInfo)
                && $imageInfo[2] === IMAGETYPE_PNG;

            if (! $isValidPng) {
                throw ValidationException::withMessages([
                    'ttd_pengawas_canvas' => 'Data kanvas tanda tangan bukan berkas PNG yang valid atau melebihi batas 1 MB.',
                ]);
            }

            $this->deleteIdentitasFile($cfgSekolah['ttd_pengawas'] ?? null);
            $filename = $pengawasDir.'/pengawas_'.$pengawas->id.'_'.time().'.png';
            Storage::disk('local')->put($filename, $raw);
            $cfgSekolah['ttd_pengawas'] = $filename;
        }

        $sekolah->update([
            'nama_sekolah' => $sekolah->nama_sekolah,
            'pengaturan' => $cfgSekolah,
        ]);
    }

    public function hapusTandaTangan(?int $tenantId): void
    {
        $sekolah = $this->ctx->sekolah($tenantId);

        if ($sekolah && is_array($sekolah->pengaturan)) {
            $cfg = $sekolah->pengaturan;
            $this->deleteIdentitasFile($cfg['ttd_pengawas'] ?? null);
            unset($cfg['ttd_pengawas']);
            $sekolah->update(['pengaturan' => $cfg]);
        }
    }

    /**
     * @param  array<int, int>  $allowedTenantIds
     */
    public function streamLaporanSemesterPdf(
        User $pengawas,
        ?int $tenantId,
        array $allowedTenantIds,
        string $tahunAjaran,
        int $semester,
    ): Response {
        $radar = $this->analytics->radarMutu($tenantId, $tahunAjaran, $semester);
        $audit = $this->analytics->auditKeselarasan($tenantId, $tahunAjaran, $semester);
        $sekolah = $this->ctx->sekolah($tenantId);
        $kepsekList = $this->observasiScope->kepalaSekolahSasaran($tenantId, $sekolah, $tahunAjaran, $semester);
        $scopeInfo = $this->observasiScope->sekolahBinaanDenganKecamatan($allowedTenantIds, $tenantId);
        $kecamatan = $tenantId !== null && isset($scopeInfo['kecamatan_map'][$tenantId])
            ? $scopeInfo['kecamatan_map'][$tenantId]
            : $this->observasiScope->resolveKecamatan($sekolah, null);
        $visitasiAll = VisitasiPengawas::query()
            ->with('guru:id,nama_lengkap,peran')
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('tahun_ajaran', $tahunAjaran)
            ->where('semester', $semester)
            ->orderBy('tanggal_visitasi')
            ->get();

        $pdf = Pdf::loadView('pengawas.pdf.laporan-semester', [
            'sekolah' => $sekolah,
            'kecamatan' => $kecamatan,
            'kepsekList' => $kepsekList,
            'pengawas' => $pengawas,
            'tahunAjaran' => $tahunAjaran,
            'semester' => $semester,
            'kpi' => $radar['kpi'],
            'guruRows' => $radar['guru_rows'],
            'audit' => $audit,
            'visitasiList' => $visitasiAll,
        ])->setPaper('a4', 'landscape');

        $safeTahun = str_replace(['/', '\\', ' '], '-', $tahunAjaran);

        return $pdf->stream("laporan-kepengawasan-{$safeTahun}-sem-{$semester}.pdf");
    }

    public function deleteIdentitasFile(?string $path): void
    {
        if (! $path) {
            return;
        }
        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        } elseif (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
