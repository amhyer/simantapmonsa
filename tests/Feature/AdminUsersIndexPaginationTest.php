<?php

namespace Tests\Feature;

use App\Models\Ptk;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminUsersIndexPaginationTest extends TestCase
{
    use RefreshDatabase;

    private function createStudents(User $guru, int $count, string $kelas = '6A', int $offset = 1): void
    {
        for ($i = $offset; $i < $offset + $count; $i++) {
            $pad = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            Siswa::create([
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'nis' => 'NIS'.$pad,
                'nisn' => '009900'.$pad,
                'nama_peserta_didik' => "Siswa Tanpa Akun {$pad}",
                'kelas' => $kelas,
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);
        }
    }

    public function test_tab_tanpa_akun_terpaginasi_server_side_dan_mendukung_filter_kelas_dan_pencarian(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();

        $this->createStudents($guru, 12, '6A', 1);
        $this->createStudents($guru, 3, '5B', 20);

        // Buat 1 akun siswa yang menautkan NIS001 agar tidak masuk tab tanpa-akun.
        $linkedSiswa = Siswa::where('nis', 'NIS001')->firstOrFail();
        User::factory()->siswa()->create([
            'nama_pengguna' => '009900001',
            'terhubung_dengan' => [$linkedSiswa->id],
            'kelas_mata_pelajaran' => '6A',
        ]);

        // Total siswa tanpa akun = 14 (11 di 6A + 3 di 5B). Halaman 1 default per_page=10.
        $resPage1 = $this->actingAs($admin)->get(route('admin.users.index', [
            'peran' => 'tanpa-akun',
            'per_page' => 10,
        ]));
        $resPage1->assertOk();
        $resPage1->assertViewHas('tanpaAkunCount', 14);
        $resPage1->assertViewHas('siswaWithoutUser', function ($paginator): bool {
            return $paginator instanceof LengthAwarePaginator
                && $paginator->total() === 14
                && $paginator->perPage() === 10
                && $paginator->count() === 10;
        });
        $resPage1->assertSee('Menampilkan 1 sampai 10 dari 14 data');
        $resPage1->assertSee('data-no-search', false);

        // Halaman 2 memuat sisa 4 siswa.
        $resPage2 = $this->actingAs($admin)->get(route('admin.users.index', [
            'peran' => 'tanpa-akun',
            'per_page' => 10,
            'page' => 2,
        ]));
        $resPage2->assertOk();
        $resPage2->assertViewHas('siswaWithoutUser', function ($paginator): bool {
            return $paginator instanceof LengthAwarePaginator
                && $paginator->currentPage() === 2
                && $paginator->count() === 4;
        });
        $resPage2->assertSee('Menampilkan 11 sampai 14 dari 14 data');

        // Filter kelas=5B dan pencarian q=021 menyaring server-side, sementara badge total tetap 14.
        $resFiltered = $this->actingAs($admin)->get(route('admin.users.index', [
            'peran' => 'tanpa-akun',
            'kelas' => '5B',
            'q' => '021',
            'per_page' => 20,
        ]));
        $resFiltered->assertOk();
        $resFiltered->assertViewHas('tanpaAkunCount', 14);
        $resFiltered->assertViewHas('siswaWithoutUser', function ($paginator): bool {
            return $paginator instanceof LengthAwarePaginator
                && $paginator->total() === 1
                && $paginator->first()?->nis === 'NIS021';
        });
        $resFiltered->assertSee('Menampilkan 1 sampai 1 dari 1 data');
        $html = $resFiltered->getContent();
        $tableStart = strpos($html, 'id="siswaTanpaAkunTable"');
        $tableEnd = strpos($html, '</table>', (int) $tableStart);
        $tableHtml = substr($html, (int) $tableStart, (int) $tableEnd - (int) $tableStart);
        $this->assertStringContainsString('Siswa Tanpa Akun 021', $tableHtml);
        $this->assertStringNotContainsString('Siswa Tanpa Akun 020', $tableHtml);
    }

    public function test_index_tidak_menjalankan_eager_load_guru_dan_tetap_memuat_data_modal(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create(['nama_lengkap' => 'Guru Referensi']);
        $this->createStudents($guru, 2, '6A', 1);

        Ptk::create([
            'nama' => 'Budi Santoso',
            'nip' => '198001012005011001',
            'jenis_ptk' => 'Guru Kelas',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->actingAs($admin)->get(route('admin.users.index'));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertOk();
        $res->assertSee('id="userTable" data-no-search', false);
        $res->assertViewHas('siswa', fn ($siswa) => $siswa->count() === 2 && ! $siswa->first()->relationLoaded('guru'));
        $res->assertViewHas('ptkList', fn ($ptk) => $ptk->count() === 1);
        $res->assertSee('Budi Santoso');

        // Pastikan tidak ada query eager-load `select "id", "nama_lengkap" from "users" where "users"."id" in (...)`.
        $hasUnusedGuruEagerLoad = collect($queries)->contains(function (array $entry): bool {
            $sql = strtolower($entry['query'] ?? '');

            return str_contains($sql, 'from "users"')
                && str_contains($sql, '"nama_lengkap"')
                && str_contains($sql, 'in (');
        });
        $this->assertFalse($hasUnusedGuruEagerLoad, 'Query eager-load relasi guru pada siswa seharusnya sudah dihapus.');
    }

    public function test_tab_tanpa_akun_tidak_menjalankan_query_paginasi_daftar_users(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();
        $this->createStudents($guru, 3, '6A', 1);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->actingAs($admin)->get(route('admin.users.index', ['peran' => 'tanpa-akun']));

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertOk();
        $res->assertViewHas('users', fn ($users) => $users instanceof LengthAwarePaginator && $users->total() === 0);

        $hasUsersPaginateOrder = collect($queries)->contains(function (array $entry): bool {
            $sql = strtolower($entry['query'] ?? '');

            return str_contains($sql, 'from "users"')
                && str_contains($sql, 'order by "peran"');
        });
        $this->assertFalse($hasUsersPaginateOrder, 'Query paginasi daftar akun users seharusnya dilewati saat tab tanpa-akun aktif.');
    }
}
