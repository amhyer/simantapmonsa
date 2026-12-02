<?php

namespace App\Jobs;

use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\AktivitasService;
use App\Services\Presensi\CetakKartuMassalBatchStore;
use App\Services\Presensi\IdentityCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateKartuMassalPdfJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public readonly string $batchId,
        public readonly ?int $tenantId,
        public readonly int $adminId,
        public readonly string $jenis,
        public readonly ?int $rombelId = null,
        public readonly ?string $peran = null,
        public readonly string $sisi = 'depan',
        public readonly bool $terbitkanOtomatis = true,
    ) {}

    public function handle(IdentityCardService $cards, CetakKartuMassalBatchStore $store): void
    {
        TenantContext::run($this->tenantId, function () use ($cards, $store): void {
            if ($store->isCancelled($this->batchId, $this->tenantId)) {
                return;
            }

            $filePath = null;

            try {
                $sekolah = SekolahSettings::query()->first() ?? new SekolahSettings;
                $sisi = in_array($this->sisi, ['depan', 'belakang', 'bolak-balik'], true) ? $this->sisi : 'depan';

                if ($this->jenis === 'pegawai') {
                    [$cardItems, $printedModels, $subjudul, $filenamePrefix] = $this->collectPegawaiCards($cards, $store, $sekolah);
                } else {
                    [$cardItems, $printedModels, $subjudul, $filenamePrefix] = $this->collectSiswaCards($cards, $store, $sekolah);
                }

                if ($store->isCancelled($this->batchId, $this->tenantId)) {
                    return;
                }

                if ($cardItems === []) {
                    $store->update($this->batchId, $this->tenantId, [
                        'status' => 'gagal',
                        'error' => 'Tidak ada data kartu aktif yang cocok dengan filter.',
                    ]);

                    return;
                }

                $pdfOutput = Pdf::loadView('presensi.kartu-cetak-pdf', [
                    'judul' => $this->jenis === 'pegawai'
                        ? 'Cetak Kartu Identitas Guru & Pegawai'
                        : 'Cetak Kartu Identitas Siswa',
                    'subjudul' => $subjudul,
                    'cards' => $cardItems,
                    'sisi' => $sisi,
                ])->setPaper('a4', 'portrait')->output();

                if ($store->isCancelled($this->batchId, $this->tenantId)) {
                    return;
                }

                $scope = $store->scope($this->tenantId);
                $filePath = 'kartu-cetak-pdf/'.$scope.'/'.$this->batchId.'.pdf';
                $filename = $filenamePrefix.'-'.now()->format('Ymd-His').'.pdf';

                if (! Storage::disk('local')->put($filePath, $pdfOutput)) {
                    throw new \RuntimeException('Gagal menyimpan file PDF kartu ke penyimpanan lokal.');
                }

                if ($store->isCancelled($this->batchId, $this->tenantId)) {
                    Storage::disk('local')->delete($filePath);

                    return;
                }

                // Tandai printed_at & printed_version HANYA setelah PDF benar-benar jadi & tersimpan.
                if ($this->jenis === 'pegawai') {
                    $cards->markManyPegawaiAsPrinted($printedModels);
                } else {
                    $cards->markManySiswaAsPrinted($printedModels);
                }

                $store->update($this->batchId, $this->tenantId, [
                    'status' => 'selesai',
                    'total' => count($cardItems),
                    'diproses' => count($cardItems),
                    'file_path' => $filePath,
                    'filename' => $filename,
                    'error' => null,
                    'selesai_at' => now()->toIso8601String(),
                ]);

                $this->logAktivitas(count($cardItems), count($printedModels));
            } catch (Throwable $e) {
                if ($filePath !== null) {
                    Storage::disk('local')->delete($filePath);
                }

                if (! $store->isCancelled($this->batchId, $this->tenantId)) {
                    $store->update($this->batchId, $this->tenantId, [
                        'status' => 'gagal',
                        'error' => 'Gagal memproses cetak kartu massal: '.$e->getMessage(),
                    ]);
                }

                Log::error('GenerateKartuMassalPdfJob gagal.', [
                    'batch_id' => $this->batchId,
                    'tenant_id' => $this->tenantId,
                    'jenis' => $this->jenis,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, Siswa>, 2: string, 3: string}
     */
    private function collectSiswaCards(
        IdentityCardService $cards,
        CetakKartuMassalBatchStore $store,
        SekolahSettings $sekolah,
    ): array {
        $query = Siswa::query()->with('rombel')->where('aktif', true);
        $subjudul = 'Semua Kelas';
        $filenamePrefix = 'kartu-siswa-semua';

        if ($this->rombelId !== null) {
            $rombel = Rombel::query()->find($this->rombelId);
            if ($rombel) {
                $query->where('rombel_id', $rombel->id);
                $subjudul = 'Kelas '.$rombel->nama_rombel;
                $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower((string) $rombel->nama_rombel)) ?: (string) $rombel->id;
                $filenamePrefix = 'kartu-siswa-'.trim($slug, '-');
            }
        }

        $list = $query->orderBy('kelas')->orderBy('nama_peserta_didik')->get();
        $total = $list->count();

        $store->update($this->batchId, $this->tenantId, [
            'status' => 'memproses',
            'total' => $total,
            'diproses' => 0,
        ]);

        $cardItems = [];
        $printedModels = [];
        $processed = 0;

        foreach ($list as $siswa) {
            if ($processed % 10 === 0 && $store->isCancelled($this->batchId, $this->tenantId)) {
                return [[], [], $subjudul, $filenamePrefix];
            }

            $card = $cards->buildSiswaCardViewModel($siswa, $sekolah, $this->terbitkanOtomatis);
            $card['qr_data_uri'] = ! empty($card['qr_svg'])
                ? 'data:image/svg+xml;base64,'.base64_encode((string) $card['qr_svg'])
                : null;
            $card['foto_data_uri'] = $this->resolvePhotoDataUri((string) ($siswa->foto ?? ''));

            if (! empty($card['qr_svg'])) {
                $printedModels[] = $siswa;
            }

            $cardItems[] = $card;
            $processed++;

            if ($processed % 10 === 0 || $processed === $total) {
                $store->update($this->batchId, $this->tenantId, [
                    'diproses' => $processed,
                ]);
            }
        }

        return [$cardItems, $printedModels, $subjudul, $filenamePrefix];
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, User>, 2: string, 3: string}
     */
    private function collectPegawaiCards(
        IdentityCardService $cards,
        CetakKartuMassalBatchStore $store,
        SekolahSettings $sekolah,
    ): array {
        $query = User::forSchool()
            ->whereIn('peran', IdentityCardService::PERAN_PEGAWAI)
            ->where('aktif', true);

        $subjudul = 'Semua Guru & Pegawai';
        $filenamePrefix = 'kartu-pegawai-semua';

        if ($this->peran !== null && in_array($this->peran, IdentityCardService::PERAN_PEGAWAI, true)) {
            $query->where('peran', $this->peran);
            $subjudul = 'Peran '.ucfirst($this->peran);
            $filenamePrefix = 'kartu-pegawai-'.$this->peran;
        }

        $ptkByDapodik = Ptk::query()->whereNotNull('dapodik_id')->get()->keyBy('dapodik_id');
        $list = $query->orderBy('peran')->orderBy('nama_lengkap')->get();
        $total = $list->count();

        $store->update($this->batchId, $this->tenantId, [
            'status' => 'memproses',
            'total' => $total,
            'diproses' => 0,
        ]);

        $cardItems = [];
        $printedModels = [];
        $processed = 0;

        foreach ($list as $person) {
            if ($processed % 10 === 0 && $store->isCancelled($this->batchId, $this->tenantId)) {
                return [[], [], $subjudul, $filenamePrefix];
            }

            $ptk = $person->dapodik_id ? $ptkByDapodik->get($person->dapodik_id) : null;
            $card = $cards->buildPegawaiCardViewModel($person, $sekolah, $ptk, $this->terbitkanOtomatis);
            $card['qr_data_uri'] = ! empty($card['qr_svg'])
                ? 'data:image/svg+xml;base64,'.base64_encode((string) $card['qr_svg'])
                : null;
            $card['foto_data_uri'] = $this->resolvePhotoDataUri((string) ($person->foto ?? ''));

            if (! empty($card['qr_svg'])) {
                $printedModels[] = $person;
            }

            $cardItems[] = $card;
            $processed++;

            if ($processed % 10 === 0 || $processed === $total) {
                $store->update($this->batchId, $this->tenantId, [
                    'diproses' => $processed,
                ]);
            }
        }

        return [$cardItems, $printedModels, $subjudul, $filenamePrefix];
    }

    private function resolvePhotoDataUri(string $relativePath): ?string
    {
        $path = ltrim(trim($relativePath), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        foreach (['local', 'public'] as $disk) {
            if (! Storage::disk($disk)->exists($path)) {
                continue;
            }

            $bytes = Storage::disk($disk)->get($path);
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                default => 'image/jpeg',
            };

            return 'data:'.$mime.';base64,'.base64_encode($bytes);
        }

        return null;
    }

    private function logAktivitas(int $totalKartu, int $totalTercetak): void
    {
        try {
            AktivitasService::log(
                'kehadiran',
                'Cetak massal PDF kartu '.$this->jenis,
                "Membuat PDF {$totalKartu} kartu {$this->jenis} ({$totalTercetak} ditandai tercetak).",
                $this->jenis === 'pegawai' ? 'users' : 'siswa',
                null,
                null,
                [
                    'batch_id' => $this->batchId,
                    'admin_id' => $this->adminId,
                    'total_kartu' => $totalKartu,
                    'total_tercetak' => $totalTercetak,
                    'sisi' => $this->sisi,
                ],
            );
        } catch (Throwable $e) {
            Log::warning('Gagal mencatat aktivitas cetak kartu massal.', [
                'batch_id' => $this->batchId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
