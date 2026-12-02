<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class TenantCommandOptionsIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function auditedCommandsProvider(): array
    {
        return [
            'AnalisisButir (exam:analisis-butir)' => ['exam:analisis-butir'],
            'ExamBackfill (exam:backfill)' => ['exam:backfill'],
            'ExamReconciliation (exam:rekonsiliasi)' => ['exam:rekonsiliasi'],
            'FullSyncSheet (sheets:full-sync)' => ['sheets:full-sync'],
            'VerifikasiAuditNilai (nilai:audit:verifikasi)' => ['nilai:audit:verifikasi'],
            'IntegrasiDapodikCheck (integrasi:dapodik:cek)' => ['integrasi:dapodik:cek'],
            'IntegrasiSheetsCheck (integrasi:sheets:cek)' => ['integrasi:sheets:cek'],
        ];
    }

    #[DataProvider('auditedCommandsProvider')]
    public function test_2d_command_operasional_wajib_mendukung_opsi_tenant(string $commandName): void
    {
        $all = Artisan::all();
        $this->assertArrayHasKey($commandName, $all, "Command {$commandName} tidak terdaftar.");

        $definition = $all[$commandName]->getDefinition();
        $this->assertTrue(
            $definition->hasOption('tenant'),
            "Command {$commandName} belum memiliki opsi --tenant untuk membatasi eksekusi ke satu sekolah."
        );
    }
}
