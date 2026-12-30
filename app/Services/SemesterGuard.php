<?php

namespace App\Services;

use App\Exceptions\SemesterTerkunciException;
use App\Models\Semester;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

        // semester_id yang dikirim klien TIDAK dipercaya begitu saja: bila tidak ada
        // pada tenant ini (ID palsu/lintas-tenant), jatuh ke pencocokan tahun_ajaran/semester
        // lalu semester aktif — jangan return null karena null dianggap 	idak terkunci.
        if ($semesterId !== null && $semesterId > 0) {
            $byId = Semester::query()->whereKey($semesterId)->first();
            if ($byId instanceof Semester) {
                return $byId;
            }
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

    /**
     * Turunkan pasangan [tahun_ajaran, nama_semester] dari sebuah tanggal (kalender akademik
     * Indonesia): Juli–Desember = ganjil tahun ajaran Y/Y+1, Januari–Juni = genap Y-1/Y.
     *
     * @return array{0: string, 1: string}
     */
    public static function turunkanDariTanggal(\DateTimeInterface $tanggal): array
    {
        $tahun = (int) $tanggal->format('Y');

        if ((int) $tanggal->format('n') >= 7) {
            return [$tahun.'/'.($tahun + 1), 'ganjil'];
        }

        return [($tahun - 1).'/'.$tahun, 'genap'];
    }

    /**
     * Tentukan semester tempat sebuah tanggal berada. Bila semester hasil turunan belum
     * ada pada tenant, kembali ke semester aktif.
     */
    public function resolveByTanggal(\DateTimeInterface|string|null $tanggal, ?int $tenantId = null): ?Semester
    {
        if (! Schema::hasTable('semesters')) {
            return null;
        }

        $date = null;
        if ($tanggal instanceof \DateTimeInterface) {
            $date = $tanggal;
        } elseif (is_string($tanggal) && $tanggal !== '') {
            try {
                $date = Carbon::parse($tanggal);
            } catch (\Throwable) {
                $date = null;
            }
        }

        if ($date === null) {
            return $this->semesterAktif->current($tenantId);
        }

        [$ta, $smt] = self::turunkanDariTanggal($date);

        $query = $tenantId !== null
            ? Semester::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenantId)
            : Semester::query();

        $found = $query
            ->where('tahun_ajaran', $ta)
            ->whereRaw('LOWER(nama_semester) = ?', [$smt])
            ->first();

        return $found instanceof Semester ? $found : $this->semesterAktif->current($tenantId);
    }

    /**
     * Semester sebuah baris data: pakai `semester_id` bila tersimpan, kalau belum
     * (data lama sebelum backfill) turunkan dari tanggal barisnya.
     */
    public function resolveUntukBaris(?int $semesterId, \DateTimeInterface|string|null $tanggal): ?Semester
    {
        if ($semesterId !== null && $semesterId > 0 && Schema::hasTable('semesters')) {
            $byId = Semester::query()->whereKey($semesterId)->first();
            if ($byId instanceof Semester) {
                return $byId;
            }
        }

        return $this->resolveByTanggal($tanggal);
    }

    /**
     * Pastikan semester tempat sebuah tanggal berada masih terbuka, lalu kembalikan
     * semester tersebut agar pemanggil dapat menyimpan `semester_id` pada barisnya.
     *
     * @throws SemesterTerkunciException
     */
    public function assertTerbukaUntukTanggal(\DateTimeInterface|string|null $tanggal): ?Semester
    {
        return $this->assertSemesterTerbuka($this->resolveByTanggal($tanggal));
    }

    /**
     * Pastikan semester milik baris yang sudah ada masih terbuka (untuk ubah/hapus).
     *
     * @throws SemesterTerkunciException
     */
    public function assertTerbukaUntukBaris(?int $semesterId, \DateTimeInterface|string|null $tanggal): ?Semester
    {
        return $this->assertSemesterTerbuka($this->resolveUntukBaris($semesterId, $tanggal));
    }

    private function assertSemesterTerbuka(?Semester $semester): ?Semester
    {
        if ($semester !== null && $semester->isTerkunci()) {
            throw new SemesterTerkunciException($semester);
        }

        return $semester;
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

    /**
     * Kunci baris semester dengan `sharedLock()` (`SELECT ... FOR SHARE`) di dalam
     * transaksi aktif dan pastikan belum ditutup. Kompatibel dengan penulis nilai
     * paralel lain, namun saling eksklusif dengan `lockForUpdate()` di `close()`.
     *
     * @throws SemesterTerkunciException
     */
    public function lockTerbuka(
        ?string $tahunAjaran = null,
        ?string $semester = null,
        ?int $semesterId = null,
    ): ?Semester {
        return $this->lockAndAssertOpen($this->resolveSemester($tahunAjaran, $semester, $semesterId));
    }

    /**
     * Jalankan operasi tulis DB (callback seminimal mungkin) di dalam transaksi
     * sambil memegang `sharedLock()` pada baris semester target.
     *
     * @template TReturn
     *
     * @param  callable(?Semester): TReturn  $callback
     * @return TReturn
     *
     * @throws SemesterTerkunciException
     */
    public function dalamTransaksiTerbuka(
        callable $callback,
        ?string $tahunAjaran = null,
        ?string $semester = null,
        ?int $semesterId = null,
    ): mixed {
        return DB::transaction(function () use ($callback, $tahunAjaran, $semester, $semesterId) {
            $locked = $this->lockTerbuka($tahunAjaran, $semester, $semesterId);

            return $callback($locked);
        });
    }

    /**
     * Jalankan operasi tulis DB di dalam transaksi dengan `sharedLock()` pada
     * semester hasil turunan tanggal.
     *
     * @template TReturn
     *
     * @param  callable(?Semester): TReturn  $callback
     * @return TReturn
     *
     * @throws SemesterTerkunciException
     */
    public function dalamTransaksiTerbukaUntukTanggal(
        \DateTimeInterface|string|null $tanggal,
        callable $callback,
    ): mixed {
        return DB::transaction(function () use ($tanggal, $callback) {
            $locked = $this->lockAndAssertOpen($this->resolveByTanggal($tanggal));

            return $callback($locked);
        });
    }

    /**
     * Jalankan operasi tulis/hapus baris existing di dalam transaksi dengan
     * `sharedLock()` pada semester milik baris tersebut.
     *
     * @template TReturn
     *
     * @param  callable(?Semester): TReturn  $callback
     * @return TReturn
     *
     * @throws SemesterTerkunciException
     */
    public function dalamTransaksiTerbukaUntukBaris(
        ?int $semesterId,
        \DateTimeInterface|string|null $tanggal,
        callable $callback,
    ): mixed {
        return DB::transaction(function () use ($semesterId, $tanggal, $callback) {
            $locked = $this->lockAndAssertOpen($this->resolveUntukBaris($semesterId, $tanggal));

            return $callback($locked);
        });
    }

    /**
     * @throws SemesterTerkunciException
     */
    private function lockAndAssertOpen(?Semester $semester): ?Semester
    {
        if ($semester === null) {
            return null;
        }

        $locked = Semester::withoutGlobalScope(TenantScope::class)
            ->whereKey($semester->id)
            ->sharedLock()
            ->first();

        return $this->assertSemesterTerbuka($locked ?? $semester);
    }
}
