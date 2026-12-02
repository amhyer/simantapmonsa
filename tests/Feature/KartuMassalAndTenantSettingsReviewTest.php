<?php

namespace Tests\Feature;

use App\Jobs\GenerateKartuMassalPdfJob;
use App\Models\TenantSetting;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Presensi\CetakKartuMassalBatchStore;
use App\Services\Presensi\IdentityCardService;
use App\Services\TenantSettingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class KartuMassalAndTenantSettingsReviewTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $temporarySettingFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporarySettingFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->temporarySettingFiles = [];

        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    public function test_admin_tenant_a_ditolak_mengakses_status_batal_unduh_batch_tenant_b(): void
    {
        Storage::fake('local');

        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $adminB = $this->tenantB['admin'];

        $batchStore = app(CetakKartuMassalBatchStore::class);
        $batchId = (string) Str::uuid();
        $pdfPath = 'kartu-cetak-pdf/t'.$tenantBId.'/'.$batchId.'.pdf';
        $pdfBytes = '%PDF-1.4 dummy-kartu-tenant-b';

        Storage::disk('local')->put($pdfPath, $pdfBytes);

        $batchStore->init(
            $batchId,
            $tenantBId,
            $adminB->id,
            'siswa',
            ['rombel_id' => null, 'peran' => null, 'sisi' => 'depan'],
            1,
        );
        $batchStore->update($batchId, $tenantBId, [
            'status' => 'selesai',
            'diproses' => 1,
            'file_path' => $pdfPath,
            'filename' => 'kartu-siswa-tenant-b.pdf',
        ]);

        // Kontrol: pemilik sah (admin Tenant B) dapat mengakses status dan unduh.
        $statusPemilik = $this->actingAs($adminB)
            ->getJson(route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]));
        $statusPemilik->assertOk();

        $unduhPemilik = $this->actingAs($adminB)
            ->get(route('admin.presensi.kartu.cetak-massal.unduh', ['batchId' => $batchId]));
        $unduhPemilik->assertOk();

        // Status assertion: admin Tenant A ditolak pada status, batal, dan unduh.
        $statusLintas = $this->actingAs($adminA)
            ->getJson(route('admin.presensi.kartu.cetak-massal.status', ['batchId' => $batchId]));
        $statusLintas->assertNotFound();

        $batalLintas = $this->actingAs($adminA)
            ->postJson(route('admin.presensi.kartu.cetak-massal.batal', ['batchId' => $batchId]));
        $batalLintas->assertNotFound();

        $unduhLintas = $this->actingAs($adminA)
            ->get(route('admin.presensi.kartu.cetak-massal.unduh', ['batchId' => $batchId]));
        $unduhLintas->assertNotFound();

        // Data assertion: state batch dan file PDF milik Tenant B tidak terpengaruh.
        $stateTenantB = $batchStore->get($batchId, $tenantBId);
        $this->assertNotNull($stateTenantB);
        $this->assertSame('selesai', $stateTenantB['status']);
        $this->assertFalse($batchStore->isCancelled($batchId, $tenantBId));
        $this->assertNull($batchStore->get($batchId, $tenantAId));
        Storage::disk('local')->assertExists($pdfPath);
        $this->assertSame($pdfBytes, Storage::disk('local')->get($pdfPath));
    }

    public function test_job_cetak_kartu_massal_tenant_a_tidak_memuat_siswa_tenant_b_dan_membersihkan_tenant_context(): void
    {
        Storage::fake('local');

        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $adminA = $this->tenantA['admin'];
        $siswaA = $this->tenantA['siswa'];
        $siswaB = $this->tenantB['siswa'];

        $batchStore = app(CetakKartuMassalBatchStore::class);
        $batchId = (string) Str::uuid();

        $batchStore->init(
            $batchId,
            $tenantAId,
            $adminA->id,
            'siswa',
            ['rombel_id' => null, 'peran' => null, 'sisi' => 'depan'],
            1,
        );

        $capturedCards = [];
        $pdfMock = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdfMock->shouldReceive('setPaper')
            ->once()
            ->with('a4', 'portrait')
            ->andReturnSelf();
        $pdfMock->shouldReceive('output')
            ->once()
            ->andReturn('%PDF-1.4 kartu-tenant-a');

        Pdf::shouldReceive('loadView')
            ->once()
            ->withArgs(function (string $view, array $data) use (&$capturedCards): bool {
                $capturedCards = $data['cards'] ?? [];

                return $view === 'presensi.kartu-cetak-pdf';
            })
            ->andReturn($pdfMock);

        TenantContext::clear();

        $job = new GenerateKartuMassalPdfJob(
            batchId: $batchId,
            tenantId: $tenantAId,
            adminId: $adminA->id,
            jenis: 'siswa',
            rombelId: null,
            peran: null,
            sisi: 'depan',
            terbitkanOtomatis: true,
        );

        $job->handle(app(IdentityCardService::class), $batchStore);

        // TenantContext harus bersih setelah job selesai.
        $this->assertFalse(TenantContext::check());
        $this->assertNull(TenantContext::id());

        // Kartu yang dikirim ke renderer PDF hanya milik siswa Tenant A, tidak pernah siswa Tenant B.
        $this->assertCount(1, $capturedCards);
        $serializedCards = json_encode($capturedCards, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString($siswaA->nama_peserta_didik, $serializedCards);
        $this->assertStringNotContainsString($siswaB->nama_peserta_didik, $serializedCards);
        $this->assertStringNotContainsString($siswaB->nis, $serializedCards);

        // State batch hanya memproses 1 siswa milik Tenant A.
        $state = $batchStore->get($batchId, $tenantAId);
        $this->assertNotNull($state);
        $this->assertSame('selesai', $state['status'], 'Job error: '.(string) ($state['error'] ?? 'none'));
        $this->assertSame(1, $state['total']);
        $this->assertSame(1, $state['diproses']);

        $expectedPath = 'kartu-cetak-pdf/t'.$tenantAId.'/'.$batchId.'.pdf';
        $this->assertSame($expectedPath, $state['file_path']);
        Storage::disk('local')->assertExists($expectedPath);
        Storage::disk('local')->assertMissing('kartu-cetak-pdf/t'.$tenantBId.'/'.$batchId.'.pdf');

        // Data assertion: hanya siswa Tenant A yang diterbitkan & ditandai tercetak; siswa Tenant B tidak tersentuh.
        $siswaAFresh = $siswaA->withoutGlobalScopes()->find($siswaA->id);
        $siswaBFresh = $siswaB->withoutGlobalScopes()->find($siswaB->id);

        $this->assertNotNull($siswaAFresh->qr_token_hash);
        $this->assertGreaterThan(0, (int) $siswaAFresh->printed_version);

        $this->assertNull($siswaBFresh->qr_token_hash);
        $this->assertSame(0, (int) $siswaBFresh->printed_version);
    }

    public function test_setting_terisolasi_antar_tenant_dan_fallback_dual_read_saat_db_kosong(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;
        $service = app(TenantSettingService::class);

        // Tulis pengaturan milik Tenant B ke DB.
        $service->put(['nama_instansi' => 'Nilai Rahasia Tenant B'], $tenantBId);

        // Saat DB Tenant A kosong & JSON legacy belum ada, Tenant A tidak pernah menerima nilai Tenant B.
        $nilaiA = TenantContext::run($tenantAId, fn () => setting('nama_instansi', 'default-a'));
        $this->assertSame('default-a', $nilaiA);

        // Siapkan berkas JSON legacy milik Tenant A untuk menguji fallback dual-read saat baris DB kosong.
        $legacyPathA = storage_path('app/settings-t'.$tenantAId.'.json');
        $this->temporarySettingFiles[] = $legacyPathA;
        file_put_contents($legacyPathA, json_encode([
            'kunci_legacy' => 'nilai-dari-json-a',
            'kunci_override' => 'nilai-json-lama',
        ], JSON_THROW_ON_ERROR));

        Cache::forget('app_settings:t'.$tenantAId);
        Cache::forget('app_settings:t'.$tenantBId);

        $dariJsonA = TenantContext::run($tenantAId, fn () => setting('kunci_legacy', 'kosong'));
        $this->assertSame('nilai-dari-json-a', $dariJsonA);

        // Tenant B tidak pernah membaca berkas JSON legacy milik Tenant A.
        $dariTenantB = TenantContext::run($tenantBId, fn () => setting('kunci_legacy', 'kosong'));
        $this->assertSame('kosong', $dariTenantB);

        // Saat kunci yang sama ditulis ke DB Tenant A, nilai DB mengalahkan JSON, sedangkan kunci JSON lain tetap fallback.
        $service->put(['kunci_override' => 'nilai-dari-db-a'], $tenantAId);

        $overrideA = TenantContext::run($tenantAId, fn () => setting('kunci_override'));
        $legacyMasihAda = TenantContext::run($tenantAId, fn () => setting('kunci_legacy'));
        $nilaiB = TenantContext::run($tenantBId, fn () => setting('nama_instansi'));

        $this->assertSame('nilai-dari-db-a', $overrideA);
        $this->assertSame('nilai-dari-json-a', $legacyMasihAda);
        $this->assertSame('Nilai Rahasia Tenant B', $nilaiB);
    }

    public function test_migrasi_settings_ke_db_dengan_opsi_tenant_hanya_menyentuh_tenant_target(): void
    {
        $tenantAId = $this->tenantA['tenant']->id;
        $tenantBId = $this->tenantB['tenant']->id;

        $jsonPathA = storage_path('app/settings-t'.$tenantAId.'.json');
        $jsonPathB = storage_path('app/settings-t'.$tenantBId.'.json');
        $this->temporarySettingFiles[] = $jsonPathA;
        $this->temporarySettingFiles[] = $jsonPathB;

        file_put_contents($jsonPathA, json_encode([
            'kunci_a' => 'nilai-awal-a',
            'angka_a' => 42,
        ], JSON_THROW_ON_ERROR));

        file_put_contents($jsonPathB, json_encode([
            'kunci_b' => 'nilai-awal-b',
        ], JSON_THROW_ON_ERROR));

        // 1. Dry-run tidak menulis ke DB untuk tenant mana pun.
        $this->artisan('settings:migrasi-ke-db', [
            '--tenant' => (string) $tenantAId,
            '--dry-run' => true,
        ])->assertSuccessful();

        $this->assertSame(0, TenantSetting::query()->where('scope', 't'.$tenantAId)->count());
        $this->assertSame(0, TenantSetting::query()->where('scope', 't'.$tenantBId)->count());

        // 2. Eksekusi nyata hanya memigrasi Tenant A; Tenant B tidak tersentuh.
        $this->artisan('settings:migrasi-ke-db', [
            '--tenant' => (string) $tenantAId,
        ])->assertSuccessful();

        $this->assertSame(2, TenantSetting::query()->where('scope', 't'.$tenantAId)->count());
        $this->assertSame(0, TenantSetting::query()->where('scope', 't'.$tenantBId)->count());

        $rowA = TenantSetting::query()
            ->where('scope', 't'.$tenantAId)
            ->where('key', 'kunci_a')
            ->first();
        $this->assertNotNull($rowA);
        $this->assertSame($tenantAId, $rowA->tenant_id);
        $this->assertSame('nilai-awal-a', json_decode((string) $rowA->value, true));

        // 3. Idempotensi: tanpa --overwrite, nilai yang sudah ada di DB tidak ditimpa.
        file_put_contents($jsonPathA, json_encode([
            'kunci_a' => 'nilai-berubah-di-json',
            'angka_a' => 99,
        ], JSON_THROW_ON_ERROR));

        $this->artisan('settings:migrasi-ke-db', [
            '--tenant' => (string) $tenantAId,
        ])->assertSuccessful();

        $rowAAfter = TenantSetting::query()
            ->where('scope', 't'.$tenantAId)
            ->where('key', 'kunci_a')
            ->first();
        $this->assertSame('nilai-awal-a', json_decode((string) $rowAAfter->value, true));
        $this->assertSame(0, TenantSetting::query()->where('scope', 't'.$tenantBId)->count());
    }
}
