<?php

namespace App\Services;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Scopes\TenantScope;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sumber tunggal tautan akun pengguna ke data siswa.
 *
 * Tabel pivot `user_siswa` adalah sumber utama. Kolom JSON lama
 * `users.terhubung_dengan` tetap dibaca sebagai fallback agar akun yang
 * dibuat sebelum migrasi pivot tidak kehilangan akses. Untuk peran pengawas,
 * kolom JSON berisi ID sekolah (bukan ID siswa), jadi tidak pernah dibaca
 * sebagai tautan siswa.
 */
class UserSiswaLinkService
{
    /** Peran yang boleh memakai `terhubung_dengan` berisi ID siswa. */
    private const PERAN_SISWA = ['siswa', 'ortu'];

    /**
     * ID siswa tertaut, urut sesuai baris pivot (atau urutan JSON lama).
     *
     * @return list<int>
     */
    public function idsFor(User $user): array
    {
        $pivot = $this->pivotIds($user);

        if ($pivot !== []) {
            return $pivot;
        }

        return $this->legacyIds($user);
    }

    /**
     * ID siswa pada kolom JSON lama. Hanya untuk peran siswa/ortu; pada
     * pengawas kolom ini berisi ID sekolah.
     *
     * @return list<int>
     */
    public function legacyIds(User $user): array
    {
        if (! in_array($user->peran, self::PERAN_SISWA, true)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', (array) ($user->terhubung_dengan ?? [])),
            fn (int $id): bool => $id > 0
        )));
    }

    /**
     * @return list<int>
     */
    private function pivotIds(User $user): array
    {
        try {
            return DB::table('user_siswa')
                ->where('user_id', $user->id)
                ->orderBy('id')
                ->pluck('siswa_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable) {
            // Tabel pivot belum ada saat deploy bertahap; pakai data lama.
            return [];
        }
    }

    /**
     * Siswa aktif pertama yang tertaut ke akun.
     */
    public function siswaFor(User $user): ?Siswa
    {
        $ids = $this->idsFor($user);

        if ($ids === []) {
            return null;
        }

        return Siswa::query()
            ->whereIn('id', $ids)
            ->where('aktif', true)
            ->whereNull('archived_at')
            ->get()
            ->sortBy(fn (Siswa $siswa): int => (int) array_search($siswa->id, $ids, true))
            ->first();
    }

    /**
     * Tentukan siswa milik akun: tautan pivot/JSON lebih dulu, lalu NIS/NISN
     * pada `nama_pengguna` (termasuk format akun massal `siswa{NIS}`).
     */
    public function resolve(User $user): ?Siswa
    {
        $tertaut = $this->siswaFor($user);
        if ($tertaut) {
            return $tertaut;
        }

        $namaPengguna = trim((string) $user->nama_pengguna);
        if ($namaPengguna === '') {
            return null;
        }

        $kandidat = array_values(array_unique(array_filter([
            $namaPengguna,
            preg_replace('/^siswa/i', '', $namaPengguna),
        ], fn ($nis): bool => $nis !== '' && $nis !== null)));

        if ($kandidat === []) {
            return null;
        }

        return $this->siswaAktifDalamSekolah($user)
            ->where(function ($query) use ($kandidat): void {
                $query->whereIn('nis', $kandidat)
                    ->orWhereIn('nisn', $kandidat);
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * Tautkan akun ke siswa. Menolak tautan lintas sekolah.
     */
    public function attach(User $user, Siswa $siswa, string $peran = 'ortu'): void
    {
        if ($user->tenant_id !== null && $siswa->tenant_id !== null
            && (int) $user->tenant_id !== (int) $siswa->tenant_id) {
            throw new InvalidArgumentException('Akun dan siswa berasal dari sekolah yang berbeda.');
        }

        DB::table('user_siswa')->insertOrIgnore([
            'user_id' => $user->id,
            'siswa_id' => $siswa->id,
            'peran_hubungan' => $peran,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Backfill satu akun dari JSON lama dan/atau NIS.
     *
     * @return array{ditautkan: int, dilewati: int, siswa: list<int>}
     */
    public function backfill(User $user, bool $dryRun = false): array
    {
        if (! in_array($user->peran, self::PERAN_SISWA, true)) {
            return ['ditautkan' => 0, 'dilewati' => 0, 'siswa' => []];
        }

        $peran = $user->peran === 'siswa' ? 'siswa' : 'ortu';
        $kandidat = array_values(array_unique(array_merge(
            $this->pivotIds($user),
            $this->legacyIds($user),
        )));
        $dilewati = 0;

        if ($user->peran === 'siswa' && $kandidat === []) {
            $siswa = $this->resolve($user);
            if ($siswa) {
                $kandidat = [(int) $siswa->id];
            }
        }

        $tertaut = [];

        foreach (array_values(array_unique($kandidat)) as $siswaId) {
            $siswa = $this->siswaAktifDalamSekolah($user)
                ->whereKey($siswaId)
                ->first();

            if (! $siswa) {
                $dilewati++;

                continue;
            }

            if (! $dryRun) {
                $this->attach($user, $siswa, $peran);
            }

            $tertaut[] = (int) $siswa->id;
        }

        return [
            'ditautkan' => count($tertaut),
            'dilewati' => $dilewati,
            'siswa' => $tertaut,
        ];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Siswa>
     */
    private function siswaAktifDalamSekolah(User $user)
    {
        $query = Siswa::withoutGlobalScope(TenantScope::class);

        if ($user->tenant_id !== null) {
            $query->where('tenant_id', $user->tenant_id);
        } else {
            $query->whereNull('tenant_id');
        }

        return $query->where('aktif', true)->whereNull('archived_at');
    }
}
