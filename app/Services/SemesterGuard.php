<?php

namespace App\Services;

use App\Exceptions\SemesterTerkunciException;
use App\Models\Semester;
use Illuminate\Support\Facades\Schema;

/**
 * Penjaga status kunci semester pada seluruh jalur tulis nilai dan catatan akademik.
 */
class SemesterGuard
{
    public function __construct(
        private readonly SemesterAktifService $semesterAktif,
    ) {}

    public function resolveSemester(
        ?string $tahunAjaran = null,
        ?string $semester = null,
        ?int $semesterId = null,
    ): ?Semester {
        if (! Schema::hasTable('semesters')) {
            return null;
        }

        if ($semesterId !== null && $semesterId > 0) {
            return Semester::query()->whereKey($semesterId)->first();
        }

        $ta = $tahunAjaran !== null ? trim($tahunAjaran) : '';
        $smt = $semester !== null ? mb_strtolower(trim($semester)) : '';
        if ($smt === '1') {
            $smt = 'ganjil';
        } elseif ($smt === '2') {
            $smt = 'genap';
        }

        if ($ta !== '' && $smt !== '') {
            $found = Semester::query()
                ->where('tahun_ajaran', $ta)
                ->whereRaw('LOWER(nama_semester) = ?', [$smt])
                ->first();

            if ($found instanceof Semester) {
                return $found;
            }
        }

        return $this->semesterAktif->current();
    }

    public function isTerkunci(
        ?string $tahunAjaran = null,
        ?string $semester = null,
        ?int $semesterId = null,
    ): bool {
        $resolved = $this->resolveSemester($tahunAjaran, $semester, $semesterId);

        return $resolved !== null && $resolved->isTerkunci();
    }

    /**
     * Pastikan semester target masih terbuka sebelum melakukan penulisan data.
     *
     * @throws SemesterTerkunciException
     */
    public function assertTerbuka(
        ?string $tahunAjaran = null,
        ?string $semester = null,
        ?int $semesterId = null,
    ): void {
        $resolved = $this->resolveSemester($tahunAjaran, $semester, $semesterId);

        if ($resolved !== null && $resolved->isTerkunci()) {
            throw new SemesterTerkunciException($resolved);
        }
    }
}
