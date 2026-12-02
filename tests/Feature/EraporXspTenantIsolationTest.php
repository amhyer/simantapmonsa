<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Backup\EraporXspBackupService;
use App\Services\Tenant\TenantIntegrityAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;
use ZipArchive;

class EraporXspTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    /**
     * Buat berkas arsip `.xsp` sintetis terenkripsi menggunakan EraporXspBackupService.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function createSyntheticXsp(array $entries): string
    {
        $svc = app(EraporXspBackupService::class);
        $key = $svc->keyBinary();
        $idSekolah = '508de7c4-0d26-e111-afd3-abf2101f474f';
        $semesterId = (string) $this->tenantB['semester']->semester_id;

        $innerTmp = tempnam(sys_get_temp_dir(), 'simantap-xsp-in-');
        $outerBase = tempnam(sys_get_temp_dir(), 'simantap-xsp-out-');
        $this->assertNotFalse($innerTmp);
        $this->assertNotFalse($outerBase);
        $outerTmp = $outerBase.'.xsp';
        @unlink($outerBase);
        $this->tempFiles[] = $innerTmp;
        $this->tempFiles[] = $outerTmp;

        $zIn = new ZipArchive;
        $this->assertSame(true, $zIn->open($innerTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($entries as $idx => $spec) {
            $env = [[
                'id_sekolah' => $idSekolah,
                'nm_tabel' => $spec['nm_tabel'],
                'semester' => $semesterId,
                'tahun' => '2026',
                'tabel' => $spec['tabel'],
                'jumlah' => count($spec['data']),
                'data' => $spec['data'],
            ]];
            $plain = json_encode($env, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $zIn->addFromString("bcke_{$idx}.enc", $svc->encryptEntry($plain, $key));
        }
        $zIn->close();

        $zOut = new ZipArchive;
        $this->assertSame(true, $zOut->open($outerTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zOut->addFile($innerTmp, 'file_hasilbackuprsp.xsp');
        $zOut->close();

        return $outerTmp;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCollidingEntries(): array
    {
        $rombelB = $this->tenantB['rombel'];
        $siswaB = $this->tenantB['siswa'];
        $idSekolah = '508de7c4-0d26-e111-afd3-abf2101f474f';
        $ptkUuid = '6ac57284-ad42-4130-885e-45a6b6b99d56';
        $ptkTerdaftarUuid = '106a690a-9973-464d-b193-70721820c0be';
        $anggotaUuid = 'eafb1f31-1566-48d7-a2c0-aca47ee74226';
        $siswaUuid = 'a09e6253-ff49-46e7-88a8-0826161e1c6d';

        return [
            1 => ['nm_tabel' => 'semester', 'tabel' => 'public.semester', 'data' => [[
                'semester_id' => $this->tenantB['semester']->semester_id,
                'tahun_ajaran_id' => '2026',
                'nama_semester' => '2026/2027 Ganjil',
                'semester' => '1',
                'periode_aktif' => '1',
            ]]],
            2 => ['nm_tabel' => 'tabel sekolah', 'tabel' => 'public.tabel_sekolah', 'data' => [[
                'sekolah_id' => $idSekolah,
                'nama' => 'SDN Impor XSP A',
                'npsn' => $this->tenantA['tenant']->npsn,
                'alamat' => 'Jl. Pengujian A',
                'nm_kepsek' => 'Kepala Sekolah A',
                'jenjang' => 'SD',
            ]]],
            3 => ['nm_tabel' => 'tabel ptk', 'tabel' => 'public.tabel_ptk', 'data' => [[
                'ptk_id' => $ptkUuid,
                'nama' => 'Guru Impor XSP A',
                'nip' => '198705172020121099',
                'nuptk' => '6849765666130299',
                'jenis_kelamin' => 'L',
            ]]],
            4 => ['nm_tabel' => 'tabel terdaftar', 'tabel' => 'public.tabel_ptk_terdaftar', 'data' => [[
                'ptk_terdaftar_id' => $ptkTerdaftarUuid,
                'ptk_id' => $ptkUuid,
                'tahun_ajaran_id' => '2026',
            ]]],
            6 => ['nm_tabel' => 'tabel siswa', 'tabel' => 'public.tabel_siswa', 'data' => [[
                'peserta_didik_id' => $siswaUuid,
                // Sengaja menabrak NIS milik siswa Tenant B.
                'nis' => $siswaB->nis,
                'nisn' => '3134143999',
                'nm_siswa' => 'Siswa Tabrakan Dari XSP A',
                'tempat_lahir' => 'Makassar',
                'tanggal_lahir' => '2014-01-10',
                'jenis_kelamin' => 'L',
                'agama' => 'Islam',
            ]]],
            9 => ['nm_tabel' => 'tabel kelas', 'tabel' => 'public.tabel_kelas', 'data' => [[
                // Sengaja menabrak dapodik_id rombel milik Tenant B.
                'rombongan_belajar_id' => $rombelB->dapodik_id,
                'sekolah_id' => $idSekolah,
                'semester_id' => $this->tenantB['semester']->semester_id,
                'ptk_id' => $ptkUuid,
                'nm_kelas' => '6A-XSP-A',
                'tingkat_pendidikan_id' => '6',
                'jenis_rombel' => '1',
            ]]],
            11 => ['nm_tabel' => 'tabel anggotakelas', 'tabel' => 'public.tabel_anggotakelas', 'data' => [[
                'anggota_rombel_id' => $anggotaUuid,
                'peserta_didik_id' => $siswaUuid,
                'rombongan_belajar_id' => $rombelB->dapodik_id,
                'semester_id' => $this->tenantB['semester']->semester_id,
            ]]],
            12 => ['nm_tabel' => 'tabel mapel', 'tabel' => 'public.tabel_mapel', 'data' => [[
                'mata_pelajaran_id' => '401000000',
                'nm_mapel' => 'Matematika',
                'nm_lokal' => 'Matematika',
                'kelompok' => 'A',
                'urut_rapor' => '1',
            ]]],
            13 => ['nm_tabel' => 'tabel pembelajaran', 'tabel' => 'public.tabel_pembelajaran', 'data' => [[
                'pembelajaran_id' => 'faae94ae-5e6c-4c68-be44-a34d24bbe18d',
                'rombongan_belajar_id' => $rombelB->dapodik_id,
                'mata_pelajaran_id' => '401000000',
                'semester_id' => $this->tenantB['semester']->semester_id,
                'ptk_terdaftar_id' => $ptkTerdaftarUuid,
                'nama_mata_pelajaran' => 'Matematika',
            ]]],
        ];
    }

    public function test_admin_tenant_a_impor_xsp_dengan_kunci_bertabrakan_tidak_mengubah_data_tenant_b_dan_lolos_audit_integritas(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $siswaB = $this->tenantB['siswa'];
        $rombelB = $this->tenantB['rombel'];

        $xspPath = $this->createSyntheticXsp($this->buildCollidingEntries());
        $upload = new UploadedFile($xspPath, 'erapor-tabrakan.xsp', 'application/octet-stream', null, true);

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $upload,
        ]);

        // Status assertion
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('success');

        // Data assertion: record Tenant B tetap utuh dan tidak tertimpa.
        $siswaBFresh = Siswa::withoutGlobalScopes()->find($siswaB->id);
        $rombelBFresh = Rombel::withoutGlobalScopes()->find($rombelB->id);

        $this->assertSame('Siswa Isolasi B', $siswaBFresh->nama_peserta_didik);
        $this->assertSame($tenantBId, (int) $siswaBFresh->tenant_id);
        $this->assertSame('6A', $rombelBFresh->nama_rombel);
        $this->assertSame($tenantBId, (int) $rombelBFresh->tenant_id);

        // Record hasil impor masuk ke Tenant A.
        $this->assertSame(
            1,
            Siswa::withoutGlobalScopes()
                ->where('tenant_id', $tenantAId)
                ->where('nama_peserta_didik', 'Siswa Tabrakan Dari XSP A')
                ->count()
        );

        // Tautan hasil impor lolos TenantIntegrityAuditService tanpa mismatch pada kedua tenant.
        $audit = app(TenantIntegrityAuditService::class);
        $this->assertSame([], $audit->scanTenant($tenantAId));
        $this->assertSame([], $audit->scanTenant($tenantBId));

        // Setelah request web selesai, TenantContext bersih.
        $this->assertFalse(TenantContext::check());
    }

    public function test_tenant_context_bersih_setelah_impor_xsp_via_web_gagal(): void
    {
        $adminA = $this->tenantA['admin'];

        $brokenPath = tempnam(sys_get_temp_dir(), 'simantap-xsp-broken-');
        $this->assertNotFalse($brokenPath);
        file_put_contents($brokenPath, "PK\x03\x04corrupted-zip-data");
        $this->tempFiles[] = $brokenPath;

        $upload = new UploadedFile($brokenPath, 'rusak.xsp', 'application/octet-stream', null, true);

        $response = $this->actingAs($adminA)->post(route('admin.backup.import'), [
            'backup_file' => $upload,
        ]);

        // Status assertion
        $response->assertRedirect(route('admin.backup.index'));
        $response->assertSessionHas('error');

        // Data/context assertion
        $this->assertFalse(TenantContext::check());
    }

    public function test_tenant_context_bersih_setelah_restore_from_xsp_dipanggil_langsung(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $xspPath = $this->createSyntheticXsp($this->buildCollidingEntries());

        TenantContext::clear();
        app(EraporXspBackupService::class)->restoreFromXsp($xspPath, $tenantAId);

        // TenantContext harus bersih setelah restoreFromXsp selesai (tidak tertinggal di worker).
        $this->assertFalse(TenantContext::check());
        $this->assertNull(TenantContext::id());
    }
}
