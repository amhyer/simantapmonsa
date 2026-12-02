<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Elearning\KelasDigital;
use App\Models\Elearning\KelasDigitalMateriItem;
use App\Models\Elearning\KelasDigitalModul;
use App\Models\Elearning\KelasDigitalPertemuan;
use App\Models\PresensiPegawai;
use App\Models\RingkasanGuru;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Elearning\ElearningFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class ApiAndFilesTenantIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    /**
     * @param  list<string>  $abilities
     */
    private function issueApiKeyForUser(int $userId, array $abilities): string
    {
        $plain = 'sk_test_'.Str::random(40);
        ApiKey::create([
            'user_id' => $userId,
            'name' => 'Key Uji Isolasi',
            'key' => hash('sha256', $plain),
            'key_hash' => hash('sha256', $plain),
            'abilities' => $abilities,
            'is_active' => true,
        ]);

        return $plain;
    }

    /**
     * 1a-1: API key Tenant A tidak dapat membaca/mengubah data Dapodik Tenant B (termasuk lewat ID/NPSN di payload atau header subdomain).
     */
    public function test_1a_api_key_dapodik_tenant_a_tidak_bisa_membaca_atau_mengubah_data_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        SekolahSettings::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => $this->tenantB['admin']->id,
            'npsn' => $this->tenantB['tenant']->npsn,
            'nama_sekolah' => 'SDN Rahasia B',
            'pengaturan' => [],
        ]);
        TenantContext::clear();

        $keyA = $this->issueApiKeyForUser($this->tenantA['admin']->id, ['dapodik:import']);

        // Header subdomain Tenant B dengan API key Tenant A harus ditolak 403 oleh IdentifyTenant.
        $this->getJson('/api/dapodik/sync/status', [
            'X-API-Key' => $keyA,
            'X-Tenant-Subdomain' => $this->tenantB['tenant']->subdomain,
        ])->assertForbidden();

        // Kirim payload sekolah dengan NPSN Tenant B memakai API key Tenant A -> hanya menyentuh Tenant A, BUKAN Tenant B.
        $syncResp = $this->postJson('/api/dapodik/sync/sekolah', [
            'semester_id' => '20261',
            'data' => [
                [
                    'npsn' => $this->tenantB['tenant']->npsn,
                    'nama' => 'SDN Dibajak A',
                ],
            ],
        ], ['X-API-Key' => $keyA]);
        $this->assertContains($syncResp->status(), [200, 403, 422]);

        $settingsB = SekolahSettings::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantB['tenant']->id)
            ->first();
        $this->assertSame('SDN Rahasia B', $settingsB->nama_sekolah);

        // Status sync memakai API key Tenant A tidak boleh mengandung data/nama Tenant B.
        $statusResp = $this->getJson('/api/dapodik/sync/status', [
            'X-API-Key' => $keyA,
        ])->assertOk();

        $this->assertStringNotContainsString(
            $this->tenantB['siswa']->nama_peserta_didik,
            (string) $statusResp->getContent()
        );
        $this->assertStringNotContainsString(
            'SDN Rahasia B',
            (string) $statusResp->getContent()
        );
    }

    /**
     * 1a-2: API key presensi mesin Tenant A tidak dapat menulis kehadiran pegawai Tenant B.
     */
    public function test_1a_api_key_presensi_mesin_tenant_a_tidak_bisa_menulis_pegawai_tenant_b(): void
    {
        $this->tenantB['guru']->forceFill(['nik' => 'PIN-ONLY-B'])->save();
        $keyA = $this->issueApiKeyForUser($this->tenantA['admin']->id, ['presensi:import']);

        $this->withHeaders(['X-API-Key' => $keyA])
            ->postJson('/api/presensi/mesin/sinkron', [
                'scans' => [
                    [
                        'nik' => 'PIN-ONLY-B',
                        'waktu' => now()->format('Y-m-d 07:10:00'),
                        'jenis' => 'masuk',
                    ],
                ],
            ])
            ->assertOk();

        $this->assertSame(
            0,
            PresensiPegawai::withoutGlobalScopes()->where('user_id', $this->tenantB['guru']->id)->count()
        );
    }

    /**
     * 1a-3: POST /api/dapodik/ping tidak membocorkan nama tenant, subdomain, atau versi framework/PHP.
     */
    public function test_1a_dapodik_ping_tidak_membocorkan_nama_tenant_atau_versi(): void
    {
        $resp = $this->postJson('/api/dapodik/ping')
            ->assertOk()
            ->assertJson(['success' => true]);

        $body = (string) $resp->getContent();
        $this->assertStringNotContainsString($this->tenantA['tenant']->nama_sekolah, $body);
        $this->assertStringNotContainsString($this->tenantB['tenant']->nama_sekolah, $body);
        $this->assertStringNotContainsString($this->tenantA['tenant']->subdomain, $body);
        $this->assertStringNotContainsString(app()->version(), $body);
        $this->assertStringNotContainsString(PHP_VERSION, $body);
    }

    /**
     * 1b: E-Learning — Tenant A tidak dapat mengunggah ke kelas/pertemuan Tenant B dan tidak dapat mengunduh lampiran Tenant B.
     */
    public function test_1b_elearning_tenant_a_tidak_bisa_upload_atau_download_berkas_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        $kelasB = KelasDigital::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'guru_id' => $this->tenantB['guru']->id,
            'rombel_id' => $this->tenantB['rombel']->id,
            'semester_id' => $this->tenantB['semester']->id,
            'nama_kelas' => 'Kelas Digital Rahasia B',
            'mata_pelajaran' => $this->tenantB['mapel']->nama,
            'kelas' => '6A',
            'kode_kelas' => 'KD-B-001',
        ]);
        $modulB = KelasDigitalModul::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'kelas_digital_id' => $kelasB->id,
            'judul' => 'Modul Rahasia B',
            'urutan' => 1,
        ]);
        $pertemuanB = KelasDigitalPertemuan::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'modul_id' => $modulB->id,
            'judul' => 'Pertemuan Rahasia B',
            'urutan' => 1,
        ]);

        $secretBytes = 'RAHASIA-FILE-ELEARNING-TENANT-B';
        $stored = app(ElearningFileService::class)->store(
            UploadedFile::fake()->createWithContent('rahasia-b.txt', $secretBytes),
            'materi',
            $this->tenantB['tenant']->id
        );

        $itemB = KelasDigitalMateriItem::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $this->tenantB['tenant']->id,
            'pertemuan_id' => $pertemuanB->id,
            'judul' => 'Lampiran Rahasia B',
            'tipe' => 'file',
            'file_path' => $stored['path'],
            'file_name' => $stored['original_name'],
            'file_mime' => $stored['mime'],
            'file_size' => $stored['size'],
            'urutan' => 1,
        ]);
        TenantContext::clear();

        $beforeItems = KelasDigitalMateriItem::withoutGlobalScopes()->count();

        // Guru Tenant A mencoba upload ke kelas/pertemuan Tenant B -> ditolak 404
        $uploadResp = $this->actingAs($this->tenantA['guru'])
            ->post(route('guru.kelas-digital.item.store', [$kelasB->id, $pertemuanB->id]), [
                'judul' => 'Upload Ilegal A',
                'tipe' => 'file',
                'file' => UploadedFile::fake()->createWithContent('ilegal.txt', 'hack'),
            ]);
        $this->assertContains($uploadResp->status(), [403, 404]);
        $this->assertSame($beforeItems, KelasDigitalMateriItem::withoutGlobalScopes()->count());

        // Guru Tenant A & Siswa Tenant A mencoba unduh item Tenant B -> ditolak 404 & konten tidak bocor
        $dlGuru = $this->actingAs($this->tenantA['guru'])
            ->get(route('guru.kelas-digital.item.download', [$kelasB->id, $itemB->id]));
        $this->assertContains($dlGuru->status(), [403, 404]);
        $this->assertStringNotContainsString($secretBytes, (string) $dlGuru->getContent());

        $dlSiswa = $this->actingAs($this->tenantA['siswaAccount'])
            ->get(route('siswa.kelas-digital.item.download', [$kelasB->id, $itemB->id]));
        $this->assertContains($dlSiswa->status(), [403, 404]);
        $this->assertStringNotContainsString($secretBytes, (string) $dlSiswa->getContent());
    }

    /**
     * 1c-1: Siswa\DashboardController:120 (User::find) tidak boleh menampilkan nama guru Tenant B bila siswa.guru_id rusak lintas tenant.
     */
    public function test_1c_siswa_dashboard_tidak_membocorkan_nama_guru_tenant_b_lewat_user_find(): void
    {
        // Simulasikan data rusak historis: siswa Tenant A tanpa rombel_id namun guru_id menunjuk guru Tenant B.
        DB::table('siswa')
            ->where('id', $this->tenantA['siswa']->id)
            ->update([
                'rombel_id' => null,
                'kelas' => 'Kelas Tanpa Rombel',
                'guru_id' => $this->tenantB['guru']->id,
                'nama_guru' => null,
            ]);

        $resp = $this->actingAs($this->tenantA['siswaAccount'])
            ->get(route('siswa.dashboard'))
            ->assertOk();

        $this->assertStringNotContainsString(
            $this->tenantB['guru']->nama_lengkap,
            (string) $resp->getContent(),
            'Siswa\\DashboardController:120 memakai User::find() tanpa forSchool() sehingga membocorkan nama guru Tenant B.'
        );
    }

    /**
     * 1c-2: Guru\SiswaController:283 (withoutGlobalScope) tidak menimpa atau membocorkan RingkasanGuru Tenant B.
     */
    public function test_1c_guru_siswa_controller_ringkasan_guru_tidak_menimpa_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        $ringkasanB = RingkasanGuru::create([
            'guru_id' => $this->tenantB['guru']->id,
            'nama_guru' => 'Ringkasan Rahasia B',
            'jumlah_siswa' => 99,
            'rata_rata' => 88.5,
            'tuntas' => 90,
            'belum_tuntas' => 9,
            'ketuntasan_persen' => 90.91,
            'pembaruan' => now(),
        ]);
        TenantContext::clear();

        $this->actingAs($this->tenantA['guru'])
            ->post(route('guru.siswa.store'), [
                'nis' => 'NISA999',
                'nama_peserta_didik' => 'Siswa Baru A',
                'kelas' => '6A',
                'jenis_kelamin' => 'L',
            ]);

        $freshB = RingkasanGuru::withoutGlobalScopes()->find($ringkasanB->id);
        $this->assertSame('Ringkasan Rahasia B', $freshB->nama_guru);
        $this->assertSame(99, (int) $freshB->jumlah_siswa);
    }

    /**
     * 1d-1: Status — Admin Tenant A tidak boleh menyimpan spreadsheet_id yang sudah dipakai Tenant B (termasuk dalam bentuk URL), sementara Tenant B tetap boleh menyimpan ulang miliknya.
     */
    public function test_1d_admin_tenant_a_ditolak_saat_menyimpan_spreadsheet_id_milik_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        SekolahSettings::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'nama_sekolah' => 'SDN Isolasi B',
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'SHEET-ID-RAHASIA-TENANT-B',
                    'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B',
                ],
            ],
        ]);
        TenantContext::clear();

        $resp = $this->actingAs($this->tenantA['admin'])
            ->postJson(route('admin.sheet.connect'), [
                'spreadsheet_id' => '  SHEET-ID-RAHASIA-TENANT-B  ',
                'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B',
            ]);

        // (a) Status respons harus menolak (422) dengan pesan generik tanpa menyebut tenant lain
        $resp->assertUnprocessable()->assertJsonValidationErrors(['spreadsheet_id']);
        $this->assertStringNotContainsString('Isolasi B', (string) $resp->getContent());

        // Pengiriman dalam bentuk URL penuh juga harus ditolak
        $this->actingAs($this->tenantA['admin'])
            ->postJson(route('admin.sheet.connect'), [
                'spreadsheet_id' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B/edit#gid=0',
                'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B/edit',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['spreadsheet_id']);

        // Tenant B tetap boleh menyimpan ulang spreadsheet_id miliknya sendiri
        $this->actingAs($this->tenantB['admin'])
            ->post(route('admin.sheet.connect'), [
                'spreadsheet_id' => 'SHEET-ID-RAHASIA-TENANT-B',
                'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B/edit',
            ])
            ->assertRedirect(route('admin.sheet.index'));
    }

    /**
     * 1d-2: Data — Pengaturan Tenant A tidak boleh menyimpan spreadsheet_id milik Tenant B di DB.
     */
    public function test_1d_pengaturan_tenant_a_tidak_menyimpan_spreadsheet_id_milik_tenant_b(): void
    {
        TenantContext::set($this->tenantB['tenant']->id);
        SekolahSettings::create([
            'tenant_id' => $this->tenantB['tenant']->id,
            'nama_sekolah' => 'SDN Isolasi B',
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'SHEET-ID-RAHASIA-TENANT-B',
                    'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B',
                ],
            ],
        ]);
        TenantContext::clear();

        $this->actingAs($this->tenantA['admin'])
            ->postJson(route('admin.sheet.connect'), [
                'spreadsheet_id' => 'SHEET-ID-RAHASIA-TENANT-B',
                'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/SHEET-ID-RAHASIA-TENANT-B',
            ]);

        $settingsA = SekolahSettings::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA['tenant']->id)
            ->first();

        $savedIdA = $settingsA?->pengaturan['google_sheet']['spreadsheet_id'] ?? null;
        $this->assertNotSame(
            'SHEET-ID-RAHASIA-TENANT-B',
            $savedIdA,
            'Admin Tenant A berhasil menyimpan spreadsheet_id milik Tenant B ke SekolahSettings Tenant A.'
        );
    }
}
