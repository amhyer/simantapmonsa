<?php

namespace Tests\Feature;

use App\Jobs\SyncGoogleSheetBatchJob;
use App\Models\Kehadiran;
use App\Models\PembelajaranMendalam\AiUsageLog;
use App\Models\Ptk;
use App\Models\SekolahSettings;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\UserBulkGeneratorService;
use App\Services\PembelajaranMendalam\GeminiPembelajaranService;
use App\Traits\SyncableToSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditTahap3PerfTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_c2_user_bulk_generator_tidak_membuat_email_fiktif_dan_terisolasi_per_tenant(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $tenantA = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40393001',
            'nama_sekolah' => 'SDN Bulk A',
            'subdomain' => 'sdnbulka',
            'aktif' => true,
        ]);
        $tenantB = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40393002',
            'nama_sekolah' => 'SDN Bulk B',
            'subdomain' => 'sdnbulkb',
            'aktif' => true,
        ]);

        // Akun di tenant B memakai NIS yang sama dengan siswa di tenant A
        User::factory()->create([
            'tenant_id' => $tenantB->id,
            'nama_pengguna' => '1234567890',
            'peran' => 'siswa',
        ]);

        $adminA = User::factory()->create([
            'tenant_id' => $tenantA->id,
            'peran' => 'admin',
            'aktif' => true,
        ]);

        TenantContext::set($tenantA->id);

        Ptk::create([
            'tenant_id' => $tenantA->id,
            'dapodik_id' => 'ptk-bulk-1',
            'nama' => 'Guru Uji Bulk',
            'nip' => '198001012010011001',
            'jenis_ptk' => 'Guru Kelas',
        ]);
        Siswa::factory()->create([
            'tenant_id' => $tenantA->id,
            'nama_peserta_didik' => 'Siswa Bulk A',
            'nisn' => '1234567890',
            'aktif' => true,
        ]);

        $result = app(UserBulkGeneratorService::class)->generate($tenantA->id, $adminA->id);

        $this->assertSame(1, $result['guru_dibuat']);
        $this->assertSame(1, $result['siswa_dibuat']);

        $guruUser = User::where('tenant_id', $tenantA->id)->where('nama_pengguna', '198001012010011001')->first();
        $siswaUser = User::where('tenant_id', $tenantA->id)->where('nama_pengguna', '1234567890')->first();

        $this->assertNotNull($guruUser);
        $this->assertNotNull($siswaUser);
        // Email harus null, bukan @simantap.sch.id fiktif
        $this->assertNull($guruUser->email);
        $this->assertNull($siswaUser->email);
    }

    public function test_c3_sync_batch_to_google_sheet_mengirim_satu_batch_job_untuk_banyak_id(): void
    {
        Queue::fake();

        SekolahSettings::create([
            'nama_sekolah' => 'SDN Sheets Batch',
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'sheet-uji-123',
                ],
            ],
        ]);

        $harness = new class
        {
            use SyncableToSheet;

            /** @param array<int, int> $ids */
            public function triggerBatch(array $ids): bool
            {
                return $this->syncBatchToGoogleSheet('kehadiran', Kehadiran::class, $ids);
            }
        };
        $harness::resetSheetConfigMemo();

        $dispatched = $harness->triggerBatch([10, 11, 12, 12]);

        $this->assertTrue($dispatched);
        Queue::assertPushed(SyncGoogleSheetBatchJob::class, 1);
    }

    public function test_c4_superadmin_dashboard_dan_sidebar_badge_berjalan_tanpa_error(): void
    {
        Cache::flush();

        $superAdmin = User::factory()->create([
            'peran' => 'super_admin',
            'aktif' => true,
            'force_password_change' => false,
            'mfa_confirmed_at' => now(),
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
        ]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '40393010',
            'nama_sekolah' => 'SDN Agregasi C4',
            'subdomain' => 'sdnagregasic4',
            'aktif' => true,
        ]);
        User::factory()->create(['tenant_id' => $tenant->id, 'peran' => 'guru', 'aktif' => true]);
        Siswa::factory()->count(2)->create(['tenant_id' => $tenant->id]);

        $response = $this->actingAs($superAdmin)->get(route('superadmin.dashboard'));

        $response->assertOk();
        $response->assertSee('SDN Agregasi C4');
        $this->assertTrue(Cache::has('sidebar-superadmin-badges-v1'));
    }

    public function test_c5_gemini_service_memiliki_timeout_25s_dan_mencatat_kuota_atomik(): void
    {
        $this->assertSame(25, GeminiPembelajaranService::HTTP_TIMEOUT_SECONDS);

        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.gemini.daily_quota' => 10,
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'tema_judul' => 'Projek Hijau',
                                'dimensi_profil' => ['Kreativitas'],
                                'tujuan' => 'Menjaga lingkungan',
                                'rangkaian_kegiatan' => 'Tahap 1: Observasi',
                                'mitra' => 'Orang tua',
                                'refleksi_hasil' => 'Baik',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $guru = User::factory()->create(['peran' => 'guru', 'aktif' => true]);
        $service = app(GeminiPembelajaranService::class);
        $res = $service->susunKokurikuler(6, 'Kebun Sekolah', 'Projek', null, $guru->id);

        $this->assertSame('Projek Hijau', $res['tema_judul']);
        $this->assertDatabaseHas('pm_ai_usage_logs', [
            'user_id' => $guru->id,
            'fitur' => 'susun_kokurikuler',
            'status' => 'ok',
        ]);
        $this->assertSame(1, AiUsageLog::where('user_id', $guru->id)->count());
    }

    public function test_b5_helper_setting_menyimpan_ke_tabel_sekolah_settings_di_db(): void
    {
        Cache::flush();

        $admin = User::factory()->create([
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $this->actingAs($admin);

        $saved = setting(['kkm_default_uji' => 78, 'label_uji' => 'Simantap DB']);
        $this->assertTrue($saved);

        $row = SekolahSettings::whereNull('tenant_id')->first();
        $this->assertNotNull($row);
        $this->assertSame(78, $row->pengaturan['app_settings']['kkm_default_uji'] ?? null);

        Cache::flush();
        $this->assertSame(78, setting('kkm_default_uji'));
        $this->assertSame('Simantap DB', setting('label_uji'));
    }
}
