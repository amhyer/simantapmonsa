<?php

namespace App\Jobs;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\BackupDirectory;
use App\Services\Backup\BackupStreamWriter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ExportBackupJob implements ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    /**
     * Satu ekspor berjalan per sekolah pada satu waktu; dispatch ganda
     * (klik berulang) digabung oleh lock unik Laravel.
     */
    public function uniqueId(): string
    {
        return 'export-backup-'.($this->tenantId ?? 'global');
    }

    public ?int $tenantId = null;

    public function __construct(?int $tenantId = null)
    {
        $this->tenantId = $tenantId;
    }

    /**
     * Tulis backup registry secara bertahap ke temporary stream, lalu unggah
     * sebagai resource agar JSON utuh tidak pernah dimaterialisasi di memori.
     */
    public function handle(BackupStreamWriter $writer): void
    {
        $tenantId = $this->tenantId;

        if ($tenantId === null && (TenantContext::check() || config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant())) {
            throw new RuntimeException('Job backup global tidak boleh dijalankan oleh admin sekolah dalam instalasi multi-tenant.');
        }

        set_time_limit(0);

        $prefix = $tenantId !== null ? 'backup-simantap-sekolah-'.$tenantId.'-' : 'backup-simantap-';
        $filename = $prefix.now()->format('Y-m-d-His').'.json';
        $directory = BackupDirectory::forTenant($tenantId);
        $path = $directory.'/'.$filename;
        $diskName = BackupDirectory::diskName();
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('Gagal membuka temporary stream untuk backup.');
        }

        try {
            $summary = $writer->writeTo($stream, $tenantId);
            $checksum = BackupStreamWriter::sha256OfStream($stream);

            if (! Storage::disk($diskName)->put($path, $stream)) {
                throw new RuntimeException("Gagal menyimpan backup ke disk '{$diskName}'.");
            }

            // Berkas checksum pendamping (`<nama>.sha256`) untuk verifikasi
            // integritas berkas sebelum restore (`sha256sum -c`).
            Storage::disk($diskName)->put(
                $path.'.sha256',
                BackupStreamWriter::checksumContents($checksum, $filename)
            );

            Log::info('Backup exported successfully.', [
                'tenant_id' => $tenantId,
                'filename' => $filename,
                'tables' => $summary['tables'],
                'rows' => $summary['rows'],
            ]);
        } finally {
            fclose($stream);
        }
    }
}
