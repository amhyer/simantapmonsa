<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserSiswaLinkService;
use Illuminate\Console\Command;

/**
 * Memindahkan tautan akun→siswa dari kolom JSON lama `terhubung_dengan`
 * (dan konvensi `nama_pengguna` = NIS) ke tabel pivot `user_siswa`.
 *
 * Idempoten: aman dijalankan berulang. Data JSON lama tidak dihapus agar
 * proses rollback tetap mungkin selama masa transisi.
 */
class BackfillUserSiswaCommand extends Command
{
    protected $signature = 'siswa:backfill-user-pivot
                            {--tenant= : ID sekolah; tanpa opsi ini semua sekolah diproses}
                            {--dry-run : Tampilkan rencana tanpa menulis pivot}';

    protected $description = 'Backfill tautan akun pengguna ke siswa dari terhubung_dengan/nama_pengguna ke tabel user_siswa';

    public function handle(UserSiswaLinkService $link): int
    {
        $tenantOpt = $this->option('tenant');
        $tenantId = is_numeric($tenantOpt) ? (int) $tenantOpt : null;
        $dryRun = (bool) $this->option('dry-run');

        if ($tenantOpt !== null && ! is_numeric($tenantOpt)) {
            $this->error('Opsi --tenant harus berupa ID sekolah (angka).');

            return self::FAILURE;
        }

        $diproses = 0;
        $ditautkan = 0;
        $dilewati = 0;

        User::query()
            ->whereIn('peran', ['siswa', 'ortu'])
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($link, $dryRun, &$diproses, &$ditautkan, &$dilewati): void {
                foreach ($users as $user) {
                    $hasil = $link->backfill($user, $dryRun);
                    $diproses++;
                    $ditautkan += $hasil['ditautkan'];
                    $dilewati += $hasil['dilewati'];
                }
            });

        $this->info($dryRun
            ? 'Mode LAPORAN (--dry-run): tidak ada pivot yang ditulis.'
            : 'Backfill pivot user_siswa selesai.');
        $this->line("Akun diperiksa      : {$diproses}");
        $this->line("Tautan siswa        : {$ditautkan}");
        $this->line("Kandidat dilewati   : {$dilewati}");

        return self::SUCCESS;
    }
}
