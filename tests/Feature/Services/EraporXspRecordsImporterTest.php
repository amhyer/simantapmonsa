<?php

namespace Tests\Feature\Services;

use App\Models\MataPelajaran;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\TranskripNilai;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Backup\EraporXspRecordsImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EraporXspRecordsImporterTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    /**
     * @return array<string, int>
     */
    private function emptyStats(): array
    {
        return [
            'capaian_pembelajaran' => 0,
            'nilai_erapor' => 0,
            'transkrip_nilai' => 0,
            'ekstrakurikuler' => 0,
            'siswa_ekstrakurikuler' => 0,
            'kenaikan_kelas' => 0,
            'kehadiran' => 0,
            'catatan' => 0,
            'tanggal_rapor' => 0,
            'tema_kokurikuler' => 0,
            'kegiatan_kokurikuler' => 0,
            'kelompok_kokurikuler' => 0,
            'p5_projek' => 0,
            'p5_penilaian' => 0,
        ];
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::query()->create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '7200'.$code,
            'nama_sekolah' => 'Sekolah XSP '.$code,
            'subdomain' => 'xsp-imp-'.$code,
            'aktif' => true,
        ]);
    }

    /**
     * @return array{
     *     guru: User,
     *     semester: Semester,
     *     mapel: MataPelajaran,
     *     siswa1: Siswa,
     *     siswa2: Siswa,
     *     ctx: array<string, mixed>,
     *     resolveSemester: \Closure
     * }
     */
    private function seedContext(?int $tenantId, string $tag): array
    {
        $guru = User::factory()->guru()->create([
            'tenant_id' => $tenantId,
            'nama_pengguna' => 'guru.xsp.'.$tag,
        ]);

        $semester = Semester::create([
            'tenant_id' => $tenantId,
            'semester_id' => '20252',
            'tahun_ajaran' => '2025/2026',
            'nama_semester' => 'genap',
        ]);

        $mapel = MataPelajaran::create([
            'tenant_id' => $tenantId,
            'nama' => 'Matematika',
            'kode' => 'MTK',
            'jenjang' => 'SD',
            'aktif' => true,
        ]);

        $siswa1 = Siswa::create([
            'tenant_id' => $tenantId,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'XSP1-'.$tag,
            'nisn' => '001100'.$tag.'1',
            'nama_peserta_didik' => 'Siswa Satu '.$tag,
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        $siswa2 = Siswa::create([
            'tenant_id' => $tenantId,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => 'XSP2-'.$tag,
            'nisn' => '001100'.$tag.'2',
            'nama_peserta_didik' => 'Siswa Dua '.$tag,
            'kelas' => '6A',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        $pd1 = 'pd-'.$tag.'-1';
        $pd2 = 'pd-'.$tag.'-2';

        $ctx = [
            'mapelCodeToName' => ['MTK' => 'Matematika'],
            'mapelCodeToModelId' => ['MTK' => $mapel->id],
            'rombelUuidToInfo' => [
                'r-'.$tag => ['guru_id' => $guru->id, 'kelas' => '6A', 'tingkat' => 6],
            ],
            'anggotaUuidToInfo' => [
                'a-'.$tag.'-1' => [
                    'peserta_didik_id' => $pd1,
                    'rombongan_belajar_id' => 'r-'.$tag,
                    'guru_id' => $guru->id,
                    'kelas' => '6A',
                    'tingkat' => 6,
                    'semester_code' => '20252',
                    'semester_id' => $semester->id,
                    'nama_semester' => 'Genap',
                    'tahun_ajaran' => '2025/2026',
                ],
                'a-'.$tag.'-2' => [
                    'peserta_didik_id' => $pd2,
                    'rombongan_belajar_id' => 'r-'.$tag,
                    'guru_id' => $guru->id,
                    'kelas' => '6A',
                    'tingkat' => 6,
                    'semester_code' => '20252',
                    'semester_id' => $semester->id,
                    'nama_semester' => 'Genap',
                    'tahun_ajaran' => '2025/2026',
                ],
            ],
            'siswaUuidToId' => [
                $pd1 => $siswa1->id,
                $pd2 => $siswa2->id,
            ],
            'siswaUuidToName' => [
                $pd1 => $siswa1->nama_peserta_didik,
                $pd2 => $siswa2->nama_peserta_didik,
            ],
            'jadwalLookup' => [],
        ];

        $resolveSemester = static fn (string $code): array => [
            'semester_id' => $semester->id,
            'nama_semester' => str_ends_with($code, '1') ? 'Ganjil' : 'Genap',
            'tahun_ajaran' => '2025/2026',
        ];

        return compact('guru', 'semester', 'mapel', 'siswa1', 'siswa2', 'ctx', 'resolveSemester');
    }

    public function test_deduplikasi_intra_arsip_last_write_wins_clamping_nilai_dan_predikat_otomatis(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $seed = $this->seedContext(null, 'D1');
        $stats = $this->emptyStats();

        $tables = [
            'public.tabel_capaiantp' => [
                'rows' => [
                    ['mata_pelajaran_id' => 'MTK', 'tingkat_pendidikan_id' => 6, 'kd_kompetensi' => 'CP-01', 'kompetensi' => 'Deskripsi Awal'],
                    ['mata_pelajaran_id' => 'MTK', 'tingkat_pendidikan_id' => 6, 'kd_kompetensi' => 'CP-01', 'kompetensi' => 'Deskripsi Akhir'],
                ],
            ],
            'public.tabel_nilaiakhir' => [
                'rows' => [
                    // Duplikat untuk siswa1: nilai awal 55, ditimpa nilai ekstrem > 100 -> clamp ke 100 (A).
                    ['peserta_didik_id' => 'pd-D1-1', 'anggota_rombel_id' => 'a-D1-1', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 55],
                    ['peserta_didik_id' => 'pd-D1-1', 'anggota_rombel_id' => 'a-D1-1', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 125.789],
                    // Siswa2: nilai negatif -> clamp ke 0 (D).
                    ['peserta_didik_id' => 'pd-D1-2', 'anggota_rombel_id' => 'a-D1-2', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => -15.5],
                ],
            ],
            'public.tabel_nilaiskl' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-D1-1', 'mata_pelajaran_id' => 'MTK', 'nilai' => 70],
                    ['peserta_didik_id' => 'pd-D1-1', 'mata_pelajaran_id' => 'MTK', 'nilai' => 140.4],
                    ['peserta_didik_id' => 'pd-D1-2', 'mata_pelajaran_id' => 'MTK', 'nilai' => -9.2],
                ],
            ],
            'public.tabel_kenaikan' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-D1-1', 'semester_id' => '20252', 'kenaikan' => '0'],
                    ['peserta_didik_id' => 'pd-D1-1', 'semester_id' => '20252', 'kenaikan' => '1'],
                ],
            ],
        ];

        (new EraporXspRecordsImporter)->importAcademicRecords(
            $tables,
            null,
            $seed['ctx'],
            $seed['resolveSemester'],
            $stats
        );

        // Capaian TP: 1 baris (last-write-wins).
        $cpRows = DB::table('capaian_pembelajaran')->where('kode_cp', 'CP-01')->get();
        $this->assertCount(1, $cpRows);
        $this->assertSame('Deskripsi Akhir', $cpRows->first()->deskripsi);
        $this->assertSame('C', trim((string) $cpRows->first()->fase));

        // Nilai e-Rapor: tepat 2 baris (siswa1 clamped 100/A, siswa2 clamped 0/D).
        $this->assertSame(2, $stats['nilai_erapor']);
        $this->assertSame(2, DB::table('nilai_erapor')->count());

        $nilai1 = DB::table('nilai_erapor')->where('siswa_id', $seed['siswa1']->id)->first();
        $this->assertEquals(100.0, (float) $nilai1->nilai_akhir);
        $this->assertSame('A', $nilai1->predikat);

        $nilai2 = DB::table('nilai_erapor')->where('siswa_id', $seed['siswa2']->id)->first();
        $this->assertEquals(0.0, (float) $nilai2->nilai_akhir);
        $this->assertSame('D', $nilai2->predikat);

        // Transkrip nilai: tepat 2 baris, clamped & predikat otomatis sesuai TranskripNilai::tentukanPredikat().
        $this->assertSame(2, $stats['transkrip_nilai']);
        $this->assertSame(2, DB::table('transkrip_nilai')->count());

        $tr1 = DB::table('transkrip_nilai')->where('siswa_id', $seed['siswa1']->id)->first();
        $this->assertEquals(100.0, (float) $tr1->nilai_akhir);
        $this->assertSame(TranskripNilai::tentukanPredikat(100.0), $tr1->predikat);

        $tr2 = DB::table('transkrip_nilai')->where('siswa_id', $seed['siswa2']->id)->first();
        $this->assertEquals(0.0, (float) $tr2->nilai_akhir);
        $this->assertSame(TranskripNilai::tentukanPredikat(0.0), $tr2->predikat);

        // Kenaikan kelas: 1 baris (last-write-wins = true).
        $kenaikanRows = DB::table('kenaikan_kelas')->where('siswa_id', $seed['siswa1']->id)->get();
        $this->assertCount(1, $kenaikanRows);
        $this->assertTrue((bool) $kenaikanRows->first()->naik_kelas);
    }

    public function test_idempotensi_impor_dua_kali_menjaga_uuid_created_at_dan_rekap_kehadiran_semester_lain(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $seed = $this->seedContext(null, 'IDM');

        // Rekap kehadiran semester lain (20251) yang sudah ada sebelumnya tidak boleh terhapus.
        DB::table('kehadiran')->insert([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => null,
            'guru_id' => $seed['guru']->id,
            'siswa_id' => $seed['siswa1']->id,
            'tanggal' => '2025-07-10',
            'status' => 'S',
            'keterangan' => 'Rekap e-Rapor (.xsp) 20251',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tables = [
            'public.tabel_capaiantp' => [
                'rows' => [
                    ['mata_pelajaran_id' => 'MTK', 'tingkat_pendidikan_id' => 6, 'kd_kompetensi' => 'CP-IDM', 'kompetensi' => 'Memahami pecahan'],
                ],
            ],
            'public.tabel_nilaiakhir' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-IDM-1', 'anggota_rombel_id' => 'a-IDM-1', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 86],
                ],
            ],
            'public.tabel_nilaiskl' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-IDM-1', 'mata_pelajaran_id' => 'MTK', 'nilai' => 88],
                ],
            ],
            'public.tabel_kelas_ekskul' => [
                'rows' => [
                    ['id_kelas_ekskul' => 'eks-1', 'nm_ekskul' => 'Pramuka', 'sk_ekskul' => 'Wajib'],
                ],
            ],
            'public.tabel_kenaikan' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-IDM-1', 'semester_id' => '20252', 'kenaikan' => '1'],
                ],
            ],
            'public.tabel_kehadiran' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-IDM-1', 'anggota_rombel_id' => 'a-IDM-1', 'semester_id' => '20252', 'sakit' => 1, 'izin' => 2, 'tanpa_keterangan' => 0],
                ],
            ],
        ];

        $importer = new EraporXspRecordsImporter;

        $stats1 = $this->emptyStats();
        $importer->importAcademicRecords($tables, null, $seed['ctx'], $seed['resolveSemester'], $stats1);

        $nilaiBefore = DB::table('nilai_erapor')->where('siswa_id', $seed['siswa1']->id)->first();
        $transkripBefore = DB::table('transkrip_nilai')->where('siswa_id', $seed['siswa1']->id)->first();

        // Geser waktu sebelum impor kedua agar terbukti uuid & created_at tidak ditimpa.
        $this->travel(5)->seconds();

        $stats2 = $this->emptyStats();
        $importer->importAcademicRecords($tables, null, $seed['ctx'], $seed['resolveSemester'], $stats2);

        $this->assertSame(1, DB::table('capaian_pembelajaran')->count());
        $this->assertSame(1, DB::table('nilai_erapor')->count());
        $this->assertSame(1, DB::table('transkrip_nilai')->count());
        $this->assertSame(1, DB::table('ekstrakurikuler')->count());
        $this->assertSame(1, DB::table('kenaikan_kelas')->count());

        // 1 baris semester 20251 (utuh) + 3 baris semester 20252 (1 sakit + 2 izin, tidak berlipat).
        $this->assertSame(1, DB::table('kehadiran')->where('keterangan', 'Rekap e-Rapor (.xsp) 20251')->count());
        $this->assertSame(3, DB::table('kehadiran')->where('keterangan', 'Rekap e-Rapor (.xsp) 20252')->count());

        $nilaiAfter = DB::table('nilai_erapor')->where('siswa_id', $seed['siswa1']->id)->first();
        $transkripAfter = DB::table('transkrip_nilai')->where('siswa_id', $seed['siswa1']->id)->first();

        $this->assertSame($nilaiBefore->uuid, $nilaiAfter->uuid);
        $this->assertSame($nilaiBefore->created_at, $nilaiAfter->created_at);
        $this->assertSame($transkripBefore->uuid, $transkripAfter->uuid);
        $this->assertSame($transkripBefore->created_at, $transkripAfter->created_at);
    }

    public function test_mengabaikan_data_yatim_dan_baris_tidak_lengkap_tanpa_exception(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        TenantContext::clear();

        $seed = $this->seedContext(null, 'ORP');
        $stats = $this->emptyStats();

        $tables = [
            'public.tabel_capaiantp' => [
                'rows' => [
                    ['mata_pelajaran_id' => 'MTK', 'tingkat_pendidikan_id' => 6, 'kd_kompetensi' => 'CP-KOSONG', 'kompetensi' => '   '],
                    ['mata_pelajaran_id' => '', 'tingkat_pendidikan_id' => 6, 'kd_kompetensi' => 'CP-NOMAPEL', 'kompetensi' => 'Ada deskripsi tanpa mapel'],
                ],
            ],
            'public.tabel_nilaiakhir' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-tidak-dikenal', 'anggota_rombel_id' => 'a-tidak-dikenal', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 85],
                    ['peserta_didik_id' => 'pd-ORP-1', 'anggota_rombel_id' => 'a-ORP-1', 'mata_pelajaran_id' => '', 'semester_id' => '20252', 'nilai_peng' => 85],
                ],
            ],
            'public.tabel_nilaiskl' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-tidak-dikenal', 'mata_pelajaran_id' => 'MTK', 'nilai' => 90],
                ],
            ],
            'public.tabel_kenaikan' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-tidak-dikenal', 'semester_id' => '20252', 'kenaikan' => '1'],
                ],
            ],
            'public.tabel_kehadiran' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-tidak-dikenal', 'anggota_rombel_id' => 'a-tidak-dikenal', 'semester_id' => '20252', 'sakit' => 2, 'izin' => 1, 'tanpa_keterangan' => 0],
                ],
            ],
        ];

        (new EraporXspRecordsImporter)->importAcademicRecords(
            $tables,
            null,
            $seed['ctx'],
            $seed['resolveSemester'],
            $stats
        );

        $this->assertSame(0, DB::table('capaian_pembelajaran')->count());
        $this->assertSame(0, DB::table('nilai_erapor')->count());
        $this->assertSame(0, DB::table('transkrip_nilai')->count());
        $this->assertSame(0, DB::table('kenaikan_kelas')->count());
        $this->assertSame(0, DB::table('kehadiran')->count());
    }

    public function test_isolasi_multi_tenant_tidak_saling_menimpa_atau_menghapus_antar_sekolah(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = $this->createTenant('0001');
        $tenantB = $this->createTenant('0002');

        $seedA = TenantContext::run((int) $tenantA->id, fn (): array => $this->seedContext((int) $tenantA->id, 'TA'));
        $seedB = TenantContext::run((int) $tenantB->id, fn (): array => $this->seedContext((int) $tenantB->id, 'TB'));

        $importer = new EraporXspRecordsImporter;

        $tablesA = [
            'public.tabel_nilaiakhir' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TA-1', 'anggota_rombel_id' => 'a-TA-1', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 91],
                ],
            ],
            'public.tabel_nilaiskl' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TA-1', 'mata_pelajaran_id' => 'MTK', 'nilai' => 92],
                ],
            ],
            'public.tabel_kelas_ekskul' => [
                'rows' => [
                    ['id_kelas_ekskul' => 'eks-shared-key', 'nm_ekskul' => 'Pramuka', 'sk_ekskul' => 'Ekskul A'],
                ],
            ],
            'public.tabel_kenaikan' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TA-1', 'semester_id' => '20252', 'kenaikan' => '1'],
                ],
            ],
            'public.tabel_kehadiran' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TA-1', 'anggota_rombel_id' => 'a-TA-1', 'semester_id' => '20252', 'sakit' => 2, 'izin' => 0, 'tanpa_keterangan' => 0],
                ],
            ],
        ];

        $tablesB = [
            'public.tabel_nilaiakhir' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TB-1', 'anggota_rombel_id' => 'a-TB-1', 'mata_pelajaran_id' => 'MTK', 'semester_id' => '20252', 'nilai_peng' => 74],
                ],
            ],
            'public.tabel_nilaiskl' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TB-1', 'mata_pelajaran_id' => 'MTK', 'nilai' => 76],
                ],
            ],
            'public.tabel_kelas_ekskul' => [
                'rows' => [
                    ['id_kelas_ekskul' => 'eks-shared-key', 'nm_ekskul' => 'Pramuka', 'sk_ekskul' => 'Ekskul B'],
                ],
            ],
            'public.tabel_kenaikan' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TB-1', 'semester_id' => '20252', 'kenaikan' => '0'],
                ],
            ],
            'public.tabel_kehadiran' => [
                'rows' => [
                    ['peserta_didik_id' => 'pd-TB-1', 'anggota_rombel_id' => 'a-TB-1', 'semester_id' => '20252', 'sakit' => 0, 'izin' => 1, 'tanpa_keterangan' => 1],
                ],
            ],
        ];

        $statsA = $this->emptyStats();
        TenantContext::run((int) $tenantA->id, function () use ($importer, $tablesA, $tenantA, $seedA, &$statsA): void {
            $importer->importAcademicRecords($tablesA, (int) $tenantA->id, $seedA['ctx'], $seedA['resolveSemester'], $statsA);
        });

        $statsB = $this->emptyStats();
        TenantContext::run((int) $tenantB->id, function () use ($importer, $tablesB, $tenantB, $seedB, &$statsB): void {
            $importer->importAcademicRecords($tablesB, (int) $tenantB->id, $seedB['ctx'], $seedB['resolveSemester'], $statsB);
        });

        // Nilai & Transkrip: terpisah per tenant.
        $this->assertEquals(91.0, (float) DB::table('nilai_erapor')->where('tenant_id', $tenantA->id)->value('nilai_akhir'));
        $this->assertEquals(74.0, (float) DB::table('nilai_erapor')->where('tenant_id', $tenantB->id)->value('nilai_akhir'));
        $this->assertEquals(92.0, (float) DB::table('transkrip_nilai')->where('tenant_id', $tenantA->id)->value('nilai_akhir'));
        $this->assertEquals(76.0, (float) DB::table('transkrip_nilai')->where('tenant_id', $tenantB->id)->value('nilai_akhir'));

        // Ekstrakurikuler: masing-masing sekolah punya baris 'Pramuka' sendiri.
        $this->assertSame('Ekskul A', DB::table('ekstrakurikuler')->where('tenant_id', $tenantA->id)->value('deskripsi'));
        $this->assertSame('Ekskul B', DB::table('ekstrakurikuler')->where('tenant_id', $tenantB->id)->value('deskripsi'));

        // Kenaikan kelas: status naik_kelas masing-masing sekolah tidak tertimpa.
        $this->assertTrue((bool) DB::table('kenaikan_kelas')->where('tenant_id', $tenantA->id)->value('naik_kelas'));
        $this->assertFalse((bool) DB::table('kenaikan_kelas')->where('tenant_id', $tenantB->id)->value('naik_kelas'));

        // Kehadiran: impor Tenant B dengan semester_id sama (20252) tidak menghapus 2 baris kehadiran Tenant A.
        $this->assertSame(2, DB::table('kehadiran')->where('tenant_id', $tenantA->id)->where('keterangan', 'Rekap e-Rapor (.xsp) 20252')->count());
        $this->assertSame(2, DB::table('kehadiran')->where('tenant_id', $tenantB->id)->where('keterangan', 'Rekap e-Rapor (.xsp) 20252')->count());
    }
}
