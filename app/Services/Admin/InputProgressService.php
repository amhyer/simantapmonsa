<?php

namespace App\Services\Admin;

use App\Models\Kuis;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\NilaiErapot;
use App\Models\Siswa;

/**
 * Progres input data guru untuk kartu "Progres Input Data" di Dasbor Sekolah.
 *
 * Dipakai DUA pemanggil agar logika tetap satu sumber kebenaran:
 * - DashboardController::admin()            (mode sekolah tunggal → $rekapGuru)
 * - AdminTenantDashboardService::build()    (mode multi-sekolah   → $inputProgress)
 *
 * Aturan isolasi: PEMANGGIL yang men-scope $guruIds (tenant aktif atau
 * sekolah tunggal). Service ini hanya menghitung baris yang guru_id-nya
 * ada dalam daftar tersebut, sehingga tidak pernah membaca lintas sekolah.
 * Seluruh hasil berupa skalar/array murni — aman disimpan di Cache
 * (aturan AGENTS.md: jangan pernah meng-cache model Eloquent).
 */
class InputProgressService
{
    /**
     * Hitung berapa guru unik (dari daftar guru aktif) yang sudah mengisi
     * tiap jenis data, plus rata-rata persentasenya.
     *
     * @param  list<int|string>  $guruIds  ID guru AKTIF milik sekolah pemanggil
     * @return array{total: int, percent: int, item: list<array{label: string, done: int, percent: int}>}
     */
    public function build(array $guruIds): array
    {
        $guruIds = array_values(array_unique($guruIds));
        $total = count($guruIds);

        $item = [
            ['label' => 'Data siswa terisi', 'done' => $this->hitung(Siswa::class, $guruIds)],
            ['label' => 'Upload materi', 'done' => $this->hitung(Materi::class, $guruIds)],
            ['label' => 'Membuat kuis', 'done' => $this->hitung(Kuis::class, $guruIds)],
            ['label' => 'Input nilai', 'done' => $this->hitung(Nilai::class, $guruIds)],
            ['label' => 'Isi e-Rapor', 'done' => $this->hitung(NilaiErapot::class, $guruIds)],
        ];

        $jumlahPersen = 0;
        foreach ($item as &$row) {
            $row['percent'] = $total > 0 ? (int) round($row['done'] / $total * 100) : 0;
            $jumlahPersen += $row['percent'];
        }
        unset($row);

        $percent = count($item) > 0 ? (int) round($jumlahPersen / count($item)) : 0;

        return [
            'total' => $total,
            'percent' => $percent,
            'item' => $item,
        ];
    }

    /**
     * Hitung berapa guru unik (dari daftar id) yang punya baris di tabel konten.
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     * @param  list<int|string>  $guruIds
     */
    private function hitung(string $model, array $guruIds): int
    {
        if ($guruIds === []) {
            return 0;
        }

        return $model::whereIn('guru_id', $guruIds)->distinct()->count('guru_id');
    }
}
