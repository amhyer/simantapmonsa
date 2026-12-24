<?php

namespace App\Services\Admin;

use App\Models\Ptk;
use App\Models\Siswa;
use App\Services\SemesterAktifService;

class UserIndexService
{
    public function __construct(private UserAccountService $accounts, private SemesterAktifService $semesterService) {}

    public function page(array $filters): array
    {
        $accounts = $this->accounts->accountsQuery();
        $role = $filters['peran'] ?? 'all';
        $roleCounts = (clone $accounts)->selectRaw('peran, count(*) as jumlah')->groupBy('peran')->pluck('jumlah', 'peran');
        $accountClasses = (clone $accounts)->distinct()->pluck('kelas_mata_pelajaran');
        $siswaUsers = (clone $accounts)->where('peran', 'siswa')->get(['id', 'nama_pengguna', 'terhubung_dengan', 'kelas_mata_pelajaran']);
        $semesterService = $this->semesterService;
        $activeSemesterId = $semesterService->currentId();
        $siswa = $semesterService->scopeSiswa(
            Siswa::select('id', 'nama_peserta_didik', 'nis', 'nisn', 'kelas', 'guru_id'),
            $activeSemesterId
        )
            ->with('guru:id,nama_lengkap')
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
                    $classByLogin[trim($number)] = $student->kelas;
                }
            }
            if (filled($student->nis)) {
                $classByLogin['siswa'.trim($student->nis)] = $student->kelas;
            }
        }
        $byId = $siswa->keyBy('id');
        foreach ($siswaUsers as $account) {
            $studentClasses[$account->id] = trim((string) ($account->kelas_mata_pelajaran
                ?: $byId->get($account->terhubung_dengan[0] ?? null)?->kelas
                ?: ($classByLogin[strtolower($account->nama_pengguna)] ?? '')));
        }

        if (! in_array($role, ['all', 'tanpa-akun'], true)) {
            $accounts->where('peran', $role);
        }
        $class = mb_strtolower($filters['kelas'] ?? '');
        $search = mb_strtolower($filters['q'] ?? '');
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
            ->paginate((int) ($filters['per_page'] ?? 10))->appends($filters);

        return compact(
            'users', 'siswa', 'ptkList', 'role', 'roleCounts', 'accountClasses', 'siswaUsers', 'studentClasses', 'filters'
        );
    }
}
