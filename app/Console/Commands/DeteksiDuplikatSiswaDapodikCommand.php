<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Deteksi kandidat duplikat siswa yang terlanjur tercipta akibat bug lama
 * ImportDapodikJob (kolom `dapodik_id` tidak ikut disimpan saat impor).
 *
 * Mode BACA-SAJA (dry-run): tidak menghapus, menggabungkan, atau mengubah
 * baris apa pun di database.
 */
class DeteksiDuplikatSiswaDapodikCommand extends Command
{
    protected $signature = 'dapodik:deteksi-duplikat-siswa
                            {--tenant= : Batasi pemeriksaan pada satu tenant_id tertentu}';

    protected $description = '[Dry-run] Deteksi kandidat duplikat siswa akibat bug lama ImportDapodikJob (dapodik_id null)';

    public function handle(): int
    {
        $tenantFilter = $this->option('tenant');
        $tenantId = is_numeric($tenantFilter) ? (int) $tenantFilter : null;

        $this->info('Mode DRY-RUN (hanya baca, tidak mengubah data).');

        // 1. Siswa yang punya nis berawalan DAPODIK- dan dapodik_id NULL
        $query = DB::table('siswa')
            ->select(['id', 'tenant_id', 'nis', 'nisn', 'nik', 'dapodik_id', 'nama_peserta_didik', 'kelas', 'rekaman', 'created_at'])
            ->whereNull('deleted_at')
            ->whereNull('dapodik_id');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        $rows = $query->orderBy('tenant_id')->orderBy('id')->get();

        // Kelompokkan berdasarkan (tenant_id + rekaman.dapodik_id) dan (tenant_id + nama + kelas)
        $byRekamanDapodikId = [];
        $byNamaKelas = [];
        $missingDapodikIdWithRekaman = 0;

        foreach ($rows as $row) {
            $rekaman = is_string($row->rekaman) ? json_decode($row->rekaman, true) : (is_array($row->rekaman) ? $row->rekaman : []);
            $rekDapId = is_array($rekaman) && ! empty($rekaman['dapodik_id']) ? trim((string) $rekaman['dapodik_id']) : null;

            if ($rekDapId !== null) {
                $missingDapodikIdWithRekaman++;
                $k = ($row->tenant_id ?? 'null').'|'.$rekDapId;
                $byRekamanDapodikId[$k][] = $row;
            }

            if (is_string($row->nis) && str_starts_with($row->nis, 'DAPODIK-')) {
                $nk = ($row->tenant_id ?? 'null').'|'.mb_strtolower(trim((string) $row->nama_peserta_didik)).'|'.mb_strtolower(trim((string) $row->kelas));
                $byNamaKelas[$nk][] = $row;
            }
        }

        $dupByDapId = array_filter($byRekamanDapodikId, fn (array $g) => count($g) > 1);
        $dupByNama = array_filter($byNamaKelas, fn (array $g) => count($g) > 1);

        $this->line("Total siswa dengan dapodik_id NULL: {$rows->count()} (punya rekaman.dapodik_id: {$missingDapodikIdWithRekaman})");
        $this->line('Grup duplikat berdasarkan rekaman.dapodik_id: '.count($dupByDapId));
        $this->line('Grup duplikat berdasarkan (nama + kelas) ber-NIS DAPODIK-*: '.count($dupByNama));

        if ($dupByDapId !== []) {
            $this->newLine();
            $this->warn('=== Kandidat Duplikat (rekaman.dapodik_id identik) ===');
            $tableRows = [];
            foreach ($dupByDapId as $key => $group) {
                [$tid, $did] = explode('|', $key, 2);
                $ids = array_map(fn ($r) => (string) $r->id, $group);
                $nisList = array_map(fn ($r) => (string) ($r->nis ?? '-'), $group);
                $tableRows[] = [$tid, $did, $group[0]->nama_peserta_didik, $group[0]->kelas, count($group), implode(', ', $ids), implode(', ', $nisList)];
            }
            $this->table(['Tenant', 'rekaman.dapodik_id', 'Nama', 'Kelas', 'Jumlah', 'Siswa IDs', 'NIS'], $tableRows);
        }

        if ($dupByNama !== []) {
            $this->newLine();
            $this->warn('=== Kandidat Duplikat (NIS DAPODIK-* & nama+kelas identik) ===');
            $tableRows = [];
            foreach ($dupByNama as $key => $group) {
                [$tid, $nama, $kelas] = explode('|', $key, 3);
                $ids = array_map(fn ($r) => (string) $r->id, $group);
                $nisList = array_map(fn ($r) => (string) ($r->nis ?? '-'), $group);
                $tableRows[] = [$tid, $nama, $kelas, count($group), implode(', ', $ids), implode(', ', $nisList)];
            }
            $this->table(['Tenant', 'Nama', 'Kelas', 'Jumlah', 'Siswa IDs', 'NIS'], $tableRows);
        }

        if ($dupByDapId === [] && $dupByNama === []) {
            $this->info('Tidak ditemukan kandidat duplikat siswa akibat bug ImportDapodikJob.');
        }

        return self::SUCCESS;
    }
}
