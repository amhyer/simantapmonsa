<?php

namespace App\Services\Admin;

use App\Models\Kuis;
use App\Models\Materi;
use App\Models\Nilai;
use App\Models\NilaiErapot;
use App\Models\Siswa;
use App\Services\SemesterAktifService;
use Illuminate\Database\Eloquent\Model;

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

        $selesai = [
            'Data siswa terisi' => $this->hitung(Siswa::class, $guruIds),
            'Upload materi' => $this->hitung(Materi::class, $guruIds),
            'Membuat kuis' => $this->hitung(Kuis::class, $guruIds),
            'Input nilai' => $this->hitung(Nilai::class, $guruIds, true),
            'Isi e-Rapor' => $this->hitung(NilaiErapot::class, $guruIds, true),
        ];

        $item = [];
        foreach ($selesai as $label => $done) {
            $item[] = [
                'label' => $label,
                'done' => $done,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
            ];
        }

        // $item selalu berisi5 baris (dari $selesai), aman dibagi tanpa guard.
        $percent = (int) round(array_sum(array_column($item, 'percent')) / count($item));

        return [
            'total' => $total,
            'percent' => $percent,
            'item' => $item,
        ];
    }

    /**
     * Hitung berapa guru unik (dari daftar id) yang punya baris di tabel konten.
     *
     * @param  class-string<Model>  $model
     * @param  list<int|string>  $guruIds
     */
    private function hitung(string $model, array $guruIds, bool $scopeSemester = false): int
    {
        if ($guruIds === []) {
            return 0;
        }

        $query = $model::whereIn('guru_id', $guruIds);
        if ($scopeSemester) {
            $query = app(SemesterAktifService::class)->scope($query);
        }

        return $query->distinct()->count('guru_id');
    }
}
