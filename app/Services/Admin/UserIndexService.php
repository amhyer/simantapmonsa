<?php

namespace App\Services\Admin;

use App\Models\Ptk;
use App\Models\Siswa;
use App\Services\SemesterAktifService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class UserIndexService
{
    public function __construct(private UserAccountService $accounts, private SemesterAktifService $semesterService) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function page(array $filters): array
    {
        $accounts = $this->accounts->accountsQuery();
        $role = $filters['peran'] ?? 'all';
        $perPage = (int) ($filters['per_page'] ?? 10);
        $roleCounts = (clone $accounts)->selectRaw('peran, count(*) as jumlah')->groupBy('peran')->pluck('jumlah', 'peran');
        $accountClasses = (clone $accounts)->distinct()->pluck('kelas_mata_pelajaran');
        $siswaUsers = (clone $accounts)->where('peran', 'siswa')->get(['id', 'nama_pengguna', 'terhubung_dengan', 'kelas_mata_pelajaran']);
        $semesterService = $this->semesterService;
        $activeSemesterId = $semesterService->currentId();
        /** @var Collection<int, Siswa> $siswa */
        $siswa = $semesterService->scopeSiswa(
            Siswa::select('id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas'),
            $activeSemesterId
        )
            ->orderBy('nama_peserta_didik')
            ->get();
        $ptkList = $semesterService->scope(
            Ptk::select('id', 'nama', 'nip', 'nuptk', 'gelar_depan', 'gelar_belakang'),
            null,
            $activeSemesterId
        )
            ->orderBy('nama')
            ->get();

        $studentClasses = [];
        $classByLogin = [];
        foreach ($siswa as $student) {
            foreach ([$student->nisn, $student->nis] as $number) {
                if (filled($number)) {
                    $classByLogin[strtolower(trim((string) $number))] = $student->kelas;
                }
            }
            if (filled($student->nis)) {
                $classByLogin['siswa'.strtolower(trim((string) $student->nis))] = $student->kelas;
            }
        }

        $siswaLinkedSet = [];
        $siswaUsernameSet = [];
        $byId = $siswa->keyBy('id');
        foreach ($siswaUsers as $account) {
            if (is_array($account->terhubung_dengan)) {
                foreach ($account->terhubung_dengan as $sId) {
                    $siswaLinkedSet[(int) $sId] = true;
                }
            }
            if (filled($account->nama_pengguna)) {
                $siswaUsernameSet[strtolower((string) $account->nama_pengguna)] = true;
            }
            $studentClasses[$account->id] = trim((string) ($account->kelas_mata_pelajaran
                ?: $byId->get($account->terhubung_dengan[0] ?? null)?->kelas
                ?: ($classByLogin[strtolower((string) $account->nama_pengguna)] ?? '')));
        }

        $allSiswaWithoutUser = $siswa->filter(function (Siswa $student) use ($siswaLinkedSet, $siswaUsernameSet): bool {
            if (isset($siswaLinkedSet[(int) $student->id])) {
                return false;
            }
            $nisn = strtolower(trim((string) $student->nisn));
            $nis = strtolower(trim((string) $student->nis));
            if ($nisn !== '' && isset($siswaUsernameSet[$nisn])) {
                return false;
            }
            if ($nis !== '' && (isset($siswaUsernameSet[$nis]) || isset($siswaUsernameSet['siswa'.$nis]))) {
                return false;
            }

            return true;
        })->values();

        $tanpaAkunCount = $allSiswaWithoutUser->count();

        $daftarKelasFilter = $siswa->pluck('kelas')
            ->merge($accountClasses)
            ->filter(fn ($v) => trim((string) $v) !== '')
            ->map(fn ($v) => trim((string) $v))
            ->unique()
            ->sort()
            ->values();

        $class = mb_strtolower(trim((string) ($filters['kelas'] ?? '')));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $indexPath = route('admin.users.index');

        if ($role === 'tanpa-akun') {
            $filteredWithoutUser = $this->filterSiswaWithoutUser($allSiswaWithoutUser, $class, $search);
            $currentPage = LengthAwarePaginator::resolveCurrentPage('page');
            $slice = $filteredWithoutUser->forPage($currentPage, $perPage)->values();

            $siswaWithoutUser = (new LengthAwarePaginator(
                $slice,
                $filteredWithoutUser->count(),
                $perPage,
                $currentPage,
                ['path' => $indexPath, 'pageName' => 'page']
            ))->appends($filters);

            $users = (new LengthAwarePaginator(
                [],
                0,
                $perPage,
                1,
                ['path' => $indexPath, 'pageName' => 'page']
            ))->appends($filters);
        } else {
            if ($role !== 'all') {
                $accounts->where('peran', $role);
            }
            if ($class !== '') {
                $classIds = array_keys(array_filter($studentClasses, fn ($label) => mb_strtolower($label) === $class));
                $accounts->where(fn ($query) => $query->whereRaw('LOWER(TRIM(kelas_mata_pelajaran)) = ?', [$class])
                    ->orWhereIntegerInRaw('id', $classIds));
            }
            if ($search !== '') {
                $matching = array_keys(array_filter($studentClasses, fn ($label) => str_contains(mb_strtolower($label), $search)));
                $accounts->where(function ($query) use ($search, $matching) {
                    foreach (['nama_lengkap', 'nama_pengguna', 'email', 'kelas_mata_pelajaran'] as $column) {
                        $query->orWhereRaw("LOWER($column) LIKE ? ESCAPE '!'", ['%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
                    }
                    $query->orWhereIntegerInRaw('id', $matching);
                });
            }

            $users = $accounts->select('id', 'uuid', 'nama_lengkap', 'nama_pengguna', 'email', 'peran', 'terhubung_dengan', 'kelas_mata_pelajaran', 'aktif', 'terakhir_masuk', 'dapodik_id', 'created_at')
                ->orderBy('peran')->orderBy('nama_lengkap')->orderBy('id')
                ->paginate($perPage)->appends($filters);

            $siswaWithoutUser = (new LengthAwarePaginator(
                [],
                $tanpaAkunCount,
                $perPage,
                1,
                ['path' => $indexPath, 'pageName' => 'page']
            ))->appends($filters);
        }

        return compact(
            'users',
            'siswa',
            'ptkList',
            'role',
            'roleCounts',
            'accountClasses',
            'siswaUsers',
            'studentClasses',
            'filters',
            'siswaWithoutUser',
            'tanpaAkunCount',
            'daftarKelasFilter'
        );
    }

    /**
     * @param  Collection<int, Siswa>  $students
     * @return Collection<int, Siswa>
     */
    private function filterSiswaWithoutUser(Collection $students, string $class, string $search): Collection
    {
        return $students->filter(function (Siswa $student) use ($class, $search): bool {
            if ($class !== '' && mb_strtolower(trim((string) $student->kelas)) !== $class) {
                return false;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    (string) $student->nama_peserta_didik,
                    (string) $student->nis,
                    (string) $student->nisn,
                    (string) $student->kelas,
                ]));

                return str_contains($haystack, $search);
            }

            return true;
        })->values();
    }
}
