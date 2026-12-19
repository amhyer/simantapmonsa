<?php

namespace Tests\Feature;

use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\GoogleSheetsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class ConsoleTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $npsn, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$npsn,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    private function buatSemester(Tenant $tenant, string $semesterId): Semester
    {
        return TenantContext::run($tenant->id, fn (): Semester => Semester::create([
            'semester_id' => $semesterId,
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]));
    }

    public function test_rekonsiliasi_rombel_tidak_menautkan_siswa_ke_rombel_sekolah_lain(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $sekolahA = $this->buatTenant('70100001', 'sekolah-a');
        $sekolahB = $this->buatTenant('70100002', 'sekolah-b');

        $semesterA = $this->buatSemester($sekolahA, '20261');
        $semesterB = $this->buatSemester($sekolahB, '20262');

        $guruA = User::factory()->guru()->create(['tenant_id' => $sekolahA->id]);
        $guruB = User::factory()->guru()->create(['tenant_id' => $sekolahB->id]);

        $rombelA = Rombel::create([
            'tenant_id' => $sekolahA->id,
            'dapodik_id' => 'ROMBEL-A',
            'semester_id' => $semesterA->id,
            'nama_rombel' => 'Kelas 1A',
            'guru_id' => $guruA->id,
        ]);
        $rombelB = Rombel::create([
            'tenant_id' => $sekolahB->id,
            'dapodik_id' => 'ROMBEL-B',
            'semester_id' => $semesterB->id,
            'nama_rombel' => 'Kelas 1A',
            'guru_id' => $guruB->id,
        ]);

        $siswaValid = Siswa::factory()->forGuru($guruA)->create([
            'tenant_id' => $sekolahA->id,
            'semester_id' => $semesterA->id,
            'kelas' => 'Kelas 1A',
            'rombel_id' => null,
            'rekaman' => ['nama_rombel' => 'Kelas 1A'],
        ]);

        // Data legacy yang salah menunjuk semester sekolah lain tidak boleh
        // membuat siswa tertaut ke rombel milik sekolah lain.
        $siswaLintas = Siswa::factory()->forGuru($guruA)->create([
            'tenant_id' => $sekolahA->id,
            'semester_id' => $semesterB->id,
            'kelas' => 'Kelas 1A',
            'rombel_id' => null,
            'rekaman' => ['nama_rombel' => 'Kelas 1A'],
        ]);

        $this->artisan('dapodik:reconcile-rombel')->assertSuccessful();

        $this->assertSame($rombelA->id, (int) $siswaValid->fresh()->rombel_id);
        $this->assertNull($siswaLintas->fresh()->rombel_id);
        $this->assertNotSame($rombelB->id, (int) $siswaLintas->fresh()->rombel_id);
    }

    public function test_full_sync_sheet_mengirim_data_sesuai_sekolah_masing_masing(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $sekolahA = $this->buatTenant('70100003', 'sekolah-c');
        $sekolahB = $this->buatTenant('70100004', 'sekolah-d');

        foreach ([
            [$sekolahA, 'sheet-sekolah-a'],
            [$sekolahB, 'sheet-sekolah-b'],
        ] as [$sekolah, $spreadsheetId]) {
            $admin = User::factory()->admin()->create(['tenant_id' => $sekolah->id]);

            TenantContext::run($sekolah->id, fn () => SekolahSettings::create([
                'tenant_id' => $sekolah->id,
                'guru_id' => $admin->id,
                'nama_sekolah' => $sekolah->nama_sekolah,
                'npsn' => $sekolah->npsn,
                'pengaturan' => [
                    'google_sheet' => [
                        'terhubung' => true,
                        'spreadsheet_id' => $spreadsheetId,
                    ],
                ],
            ]));
        }

        $calls = [];

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock) use (&$calls): void {
            $mock->shouldReceive('getOrCreateTab')->andReturnNull();
            $mock->shouldReceive('clearSheet')->andReturnNull();
            $mock->shouldReceive('ensureHeaders')->andReturnNull();
            $mock->shouldReceive('buildRow')->andReturnUsing(
                fn (string $type, $model): array => [$type, $model->tenant_id ?? null],
            );
            $mock->shouldReceive('replaceSheetRows')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $headers, array $rows) use (&$calls): void {
                    $calls[] = compact('spreadsheetId', 'tab', 'headers', 'rows');
                },
            );
        });

        $this->artisan('sheets:full-sync', ['--all-tenants' => true, '--force' => true])->assertSuccessful();

        $tabPengguna = config('google.sheet_tabs.pengguna');
        $penggunaA = collect($calls)
            ->where('spreadsheetId', 'sheet-sekolah-a')
            ->where('tab', $tabPengguna)
            ->flatMap(fn (array $call): array => $call['rows'])
            ->all();
        $penggunaB = collect($calls)
            ->where('spreadsheetId', 'sheet-sekolah-b')
            ->where('tab', $tabPengguna)
            ->flatMap(fn (array $call): array => $call['rows'])
            ->all();

        $this->assertNotSame([], $penggunaA);
        $this->assertNotSame([], $penggunaB);
        $this->assertSame([$sekolahA->id], array_values(array_unique(array_column($penggunaA, 1))));
        $this->assertSame([$sekolahB->id], array_values(array_unique(array_column($penggunaB, 1))));
    }

    public function test_full_sync_menolak_mode_multi_tenant_tanpa_tenant_eksplisit(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $this->buatTenant('70100005', 'sekolah-e');

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('replaceSheetRows');
        });

        $this->artisan('sheets:full-sync')->assertFailed();
        $this->artisan('sheets:full-sync', ['--force' => true])->assertFailed();
        $this->artisan('sheets:full-sync', ['--tenant' => 'bukan-angka', '--force' => true])->assertFailed();
        $this->artisan('sheets:full-sync', ['--tenant' => '999999', '--force' => true])->assertFailed();
    }

    public function test_full_sync_only_mengekspor_pengaturan_allowlist_tanpa_secret(): void
    {
        $admin = User::factory()->admin()->create(['tenant_id' => null]);

        $encryptedPayload = base64_encode((string) json_encode([
            'iv' => str_repeat('a', 16),
            'value' => 'ciphertext-rahasia',
            'mac' => str_repeat('b', 32),
        ]));

        SekolahSettings::create([
            'tenant_id' => null,
            'guru_id' => $admin->id,
            'nama_sekolah' => 'Sekolah Uji Allowlist',
            'npsn' => '70100099',
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'sheet-allowlist',
                ],
                'tka_simulasi_token' => 'TOKEN-PENGAWAS-RAHASIA',
                'gemini_api_key' => 'AI-KEY-PLAIN',
                'gemini_api_key_encrypted' => $encryptedPayload,
                'app_settings' => [
                    'secret_value' => 'APP-SECRET',
                    'tema' => 'terang',
                ],
                'presensi_mesin_unmapped' => ['guru_id' => 'PERSONAL-MAP'],
                'nama_operator' => 'Operator Uji',
                'gemini_model' => 'gemini-uji',
                'rapor' => [
                    'nip_kepala_sekolah' => '198001012005011001',
                    'nilai_terenkripsi' => $encryptedPayload,
                    'password_rapor' => 'PASSWORD-NESTED',
                ],
            ],
        ]);

        $calls = [];

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock) use (&$calls): void {
            $mock->shouldReceive('buildRow')->andReturnUsing(
                fn (string $type, $model): array => [$type, $model->tenant_id ?? null],
            );
            $mock->shouldReceive('replaceSheetRows')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $headers, array $rows) use (&$calls): void {
                    $calls[] = compact('spreadsheetId', 'tab', 'headers', 'rows');
                },
            );
        });

        $this->artisan('sheets:full-sync', ['--force' => true])->assertSuccessful();

        $tabSekolah = collect($calls)
            ->where('spreadsheetId', 'sheet-allowlist')
            ->where('tab', config('google.sheet_tabs.sekolah'))
            ->flatMap(fn (array $call): array => $call['rows'])
            ->all();

        $keys = array_column($tabSekolah, 1);
        $this->assertContains('Nama Sekolah', $keys);
        $this->assertContains('nama_operator', $keys);
        $this->assertContains('gemini_model', $keys);
        $this->assertContains('rapor', $keys);

        $payload = (string) json_encode($tabSekolah);
        $this->assertStringNotContainsString('TOKEN-PENGAWAS-RAHASIA', $payload);
        $this->assertStringNotContainsString('AI-KEY-PLAIN', $payload);
        $this->assertStringNotContainsString('ciphertext-rahasia', $payload);
        $this->assertStringNotContainsString('APP-SECRET', $payload);
        $this->assertStringNotContainsString('PERSONAL-MAP', $payload);
        $this->assertStringNotContainsString('PASSWORD-NESTED', $payload);
        $this->assertNotContains('tka_simulasi_token', $keys);
        $this->assertNotContains('gemini_api_key_encrypted', $keys);
        $this->assertNotContains('app_settings', $keys);
        $this->assertNotContains('presensi_mesin_unmapped', $keys);
        $this->assertNotContains('google_sheet', $keys);
    }

    public function test_full_sync_dengan_tenant_hanya_menyinkronkan_sekolah_terpilih(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $sekolahA = $this->buatTenant('70100006', 'sekolah-f');
        $sekolahB = $this->buatTenant('70100007', 'sekolah-g');

        foreach ([
            [$sekolahA, 'sheet-pilih-a'],
            [$sekolahB, 'sheet-pilih-b'],
        ] as [$sekolah, $spreadsheetId]) {
            $admin = User::factory()->admin()->create(['tenant_id' => $sekolah->id]);
            TenantContext::run($sekolah->id, fn () => SekolahSettings::create([
                'tenant_id' => $sekolah->id,
                'guru_id' => $admin->id,
                'nama_sekolah' => $sekolah->nama_sekolah,
                'npsn' => $sekolah->npsn,
                'pengaturan' => [
                    'google_sheet' => [
                        'terhubung' => true,
                        'spreadsheet_id' => $spreadsheetId,
                    ],
                ],
            ]));
        }

        $spreadsheets = [];
        $this->mock(GoogleSheetsService::class, function (MockInterface $mock) use (&$spreadsheets): void {
            $mock->shouldReceive('buildRow')->andReturnUsing(
                fn (string $type, $model): array => [$type, $model->tenant_id ?? null],
            );
            $mock->shouldReceive('replaceSheetRows')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $headers, array $rows) use (&$spreadsheets): void {
                    $spreadsheets[$spreadsheetId][] = compact('tab', 'rows');
                },
            );
        });

        $this->artisan('sheets:full-sync', [
            '--tenant' => (string) $sekolahA->id,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertArrayHasKey('sheet-pilih-a', $spreadsheets);
        $this->assertArrayNotHasKey('sheet-pilih-b', $spreadsheets);
    }

    public function test_full_sync_dibatalkan_saat_admin_menolak_konfirmasi(): void
    {
        $admin = User::factory()->admin()->create(['tenant_id' => null]);
        SekolahSettings::create([
            'tenant_id' => null,
            'guru_id' => $admin->id,
            'nama_sekolah' => 'Sekolah Batal',
            'npsn' => '70100098',
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'sheet-batal',
                ],
            ],
        ]);

        $this->mock(GoogleSheetsService::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('replaceSheetRows');
        });

        $this->artisan('sheets:full-sync')
            ->expectsConfirmation('Lanjutkan full sync ke spreadsheet sheet-batal?', 'no')
            ->assertSuccessful();
    }
}
