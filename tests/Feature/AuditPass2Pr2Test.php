<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\Siswa;
use App\Models\TranskripNilai;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Verifikasi PR 2 Audit Pass 2 (#5 / P2-4):
 * Menghilangkan query per-baris (N+1) pada jalur impor Excel e-Rapor dan CSV/input transkrip.
 */
class AuditPass2Pr2Test extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Import Preload',
            'subdomain' => 'sdn-import-preload',
            'aktif' => true,
        ]);
        TenantContext::set($this->tenant->id);

        $this->admin = User::factory()->admin()->create(['tenant_id' => $this->tenant->id]);
        $this->guru = User::factory()->guru()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_import_erapor_excel_preload_siswa_dalam_satu_query(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['No', 'NISN', 'Nama', 'Formatif', 'Sumatif', 'Sumatif Akhir'], null, 'A1');

        for ($i = 1; $i <= 20; $i++) {
            $nis = sprintf('2026%04d', $i);
            $nisn = sprintf('0099%06d', $i);
            Siswa::create([
                'tenant_id' => $this->tenant->id,
                'guru_id' => $this->guru->id,
                'nis' => $nis,
                'nisn' => $nisn,
                'nama_peserta_didik' => "Siswa Erapor {$i}",
                'jenis_kelamin' => 'L',
                'kelas' => '6A',
                'aktif' => true,
            ]);

            // 10 baris pakai NISN, 10 baris pakai NIS untuk verifikasi fallback lookup in-memory
            $lookupKey = $i <= 10 ? $nisn : $nis;
            $sheet->fromArray([$i, $lookupKey, "Siswa Erapor {$i}", 80, 85, 90], null, 'A'.($i + 1));
        }

        // Tambah 1 baris NISN tidak dikenal
        $sheet->fromArray([21, '9999999999', 'Tidak Ada', 70, 70, 70], null, 'A22');

        $tmpPath = tempnam(sys_get_temp_dir(), 'erapor_').'.xlsx';
        (new Xlsx($spreadsheet))->save($tmpPath);

        try {
            $file = new UploadedFile(
                $tmpPath,
                'nilai-erapor.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            DB::flushQueryLog();
            DB::enableQueryLog();

            $response = $this->actingAs($this->guru)->postJson(route('guru.nilai-erapor.import'), [
                'file' => $file,
                'kelas' => '6A',
                'mapel' => 'Matematika',
                'semester' => 'Ganjil',
                'tahun_ajaran' => '2026/2027',
            ]);

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $response->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('berhasil', 20);
            $this->assertCount(1, $response->json('errors'));

            $siswaSelects = array_filter(
                $queries,
                static fn (array $q): bool => str_starts_with(strtolower(ltrim($q['query'])), 'select')
                    && (str_contains(strtolower($q['query']), '"siswa"') || str_contains(strtolower($q['query']), '`siswa`'))
            );

            $this->assertLessThanOrEqual(2, count($siswaSelects), 'Import e-Rapor tidak boleh men-query tabel siswa per baris.');
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_transkrip_import_nomor_dan_nilai_serta_store_input_bebas_n_plus_1(): void
    {
        $siswaList = [];
        $csvNomor = ['nisn,nomor_ijazah'];
        for ($i = 1; $i <= 20; $i++) {
            $nisn = sprintf('0088%06d', $i);
            $siswaList[] = Siswa::create([
                'tenant_id' => $this->tenant->id,
                'guru_id' => $this->guru->id,
                'nis' => sprintf('3026%04d', $i),
                'nisn' => $nisn,
                'nama_peserta_didik' => "Siswa Transkrip {$i}",
                'jenis_kelamin' => 'P',
                'kelas' => '6B',
                'aktif' => true,
            ]);
            $csvNomor[] = "{$nisn},DN-01-{$i}";
        }

        // Baris bentrok: siswa ke-20 mencoba mengambil nomor ijazah siswa ke-1 (harus ditolak in-memory)
        $csvNomor[] = sprintf('0088%06d,DN-01-1', 20);

        $fileNomor = UploadedFile::fake()->createWithContent('nomor.csv', implode("\n", $csvNomor));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)
            ->post(route('admin.transkrip.nomor.import'), ['file' => $fileNomor])
            ->assertRedirect();

        $nomorQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame('DN-01-1', $siswaList[0]->fresh()->nomor_ijazah);
        $this->assertSame('DN-01-20', $siswaList[19]->fresh()->nomor_ijazah);

        $siswaSelectsNomor = array_filter(
            $nomorQueries,
            static fn (array $q): bool => str_starts_with(strtolower(ltrim($q['query'])), 'select')
                && (str_contains(strtolower($q['query']), '"siswa"') || str_contains(strtolower($q['query']), '`siswa`'))
        );
        $this->assertLessThanOrEqual(3, count($siswaSelectsNomor), 'importNomor tidak boleh query siswa per baris.');

        // 2. storeInput untuk 10 mapel tidak boleh MataPelajaran::find per mapel
        $nilaiPayload = [];
        $mapels = [];
        for ($m = 1; $m <= 10; $m++) {
            $mapel = MataPelajaran::create([
                'tenant_id' => $this->tenant->id,
                'nama' => "Mapel Transkrip {$m}",
                'kode' => "M{$m}",
                'masuk_transkrip' => true,
                'aktif' => true,
                'urutan' => $m,
            ]);
            $mapels[] = $mapel;
            $nilaiPayload[$mapel->id] = 85 + ($m % 10);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)
            ->put(route('admin.transkrip.input.store', $siswaList[0]), ['nilai' => $nilaiPayload])
            ->assertRedirect(route('admin.transkrip.input'));

        $inputQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(10, TranskripNilai::where('siswa_id', $siswaList[0]->id)->count());

        $mapelSelects = array_filter(
            $inputQueries,
            static fn (array $q): bool => str_starts_with(strtolower(ltrim($q['query'])), 'select')
                && (str_contains(strtolower($q['query']), '"mata_pelajaran"') || str_contains(strtolower($q['query']), '`mata_pelajaran`'))
        );
        $this->assertLessThanOrEqual(1, count($mapelSelects), 'storeInput tidak boleh memanggil MataPelajaran::find per mapel.');

        // 3. storeImportNilai 20 baris siswa hanya 1 SELECT siswa
        $csvNilai = ['nisn,kode_mapel,nilai_akhir'];
        for ($i = 1; $i <= 20; $i++) {
            $csvNilai[] = sprintf('0088%06d,M1,88.5', $i);
        }
        $fileNilai = UploadedFile::fake()->createWithContent('nilai.csv', implode("\n", $csvNilai));

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)
            ->post(route('admin.transkrip.import.store'), ['file' => $fileNilai])
            ->assertRedirect();

        $importNilaiQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(20, TranskripNilai::where('mata_pelajaran_id', $mapels[0]->id)->count());

        $siswaSelectsNilai = array_filter(
            $importNilaiQueries,
            static fn (array $q): bool => str_starts_with(strtolower(ltrim($q['query'])), 'select')
                && (str_contains(strtolower($q['query']), '"siswa"') || str_contains(strtolower($q['query']), '`siswa`'))
        );
        $this->assertLessThanOrEqual(2, count($siswaSelectsNilai), 'storeImportNilai tidak boleh query siswa per baris.');
    }
}
