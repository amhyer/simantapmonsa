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
            $mock->shouldReceive('syncBatch')->andReturnUsing(
                function (string $spreadsheetId, string $tab, array $rows) use (&$calls): void {
                    $calls[] = compact('spreadsheetId', 'tab', 'rows');
                },
            );
        });

        $this->artisan('sheets:full-sync')->assertSuccessful();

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
}
