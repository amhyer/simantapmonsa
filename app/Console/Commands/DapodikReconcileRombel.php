<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsInTenantContext;
use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Console\Command;

class DapodikReconcileRombel extends Command
{
    use RunsInTenantContext;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dapodik:reconcile-rombel
                            {--tenant= : ID sekolah yang direkonsiliasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Menghubungkan siswa yang belum memiliki rombel_id ke rombel yang sesuai';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        return $this->runInTenantContext(fn (): int => $this->reconcile());
    }

    private function reconcile(): int
    {
        $this->info('Memulai rekonsiliasi siswa ke rombel...');

        $siswaList = Siswa::withTrashed()
            ->where('tenant_id', TenantContext::id())
            ->whereNull('rombel_id')
            ->get();

        $this->info("Ditemukan {$siswaList->count()} siswa tanpa rombel_id.");

        $matchedCount = 0;
        $unmatchedCount = 0;

        foreach ($siswaList as $siswa) {
            $rombelDapodikId = $siswa->rekaman['rombongan_belajar_id'] ?? null;
            $rombelName = $siswa->rekaman['nama_rombel'] ?? $siswa->rekaman['rombel'] ?? $siswa->rekaman['kelas'] ?? $siswa->kelas;

            $classes = Rombel::query()
                ->where('tenant_id', $siswa->tenant_id)
                ->where('semester_id', $siswa->semester_id);
            $rombel = null;
            if ($rombelDapodikId) {
                $rombel = (clone $classes)->where('dapodik_id', $rombelDapodikId)->first();
            }

            if (! $rombel && $rombelName) {
                $rombel = (clone $classes)->where('nama_rombel', $rombelName)->first()
                    ?? $classes->where('nama_rombel', 'like', '%'.$rombelName.'%')->first();
            }

            if ($rombel) {
                $siswa->update([
                    'rombel_id' => $rombel->id,
                    'guru_id' => $rombel->guru_id ?? $siswa->guru_id,
                    'kelas' => $rombel->nama_rombel,
                ]);
                $matchedCount++;
            } else {
                $unmatchedCount++;
            }
        }

        $this->info("Rekonsiliasi selesai: {$matchedCount} siswa berhasil dihubungkan ke rombel, {$unmatchedCount} belum cocok.");

        return Command::SUCCESS;
    }
}
