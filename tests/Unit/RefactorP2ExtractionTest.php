<?php

namespace Tests\Unit;

use App\Models\NilaiErapot;
use App\Services\Dapodik\Sync\DapodikPreviewBuilder;
use App\Services\Dapodik\Sync\PesertaDidikSync;
use App\Services\MesinPresensi\OdbcAttendanceReader;
use App\Services\MesinPresensi\PowerShellAttendanceReader;
use App\Services\MesinPresensi\TcpAttendanceReader;
use App\Services\Presensi\Laporan\PresensiLaporanExporter;
use App\Services\Presensi\Laporan\PresensiRekapQuery;
use App\Services\Referensi\FotoSiswaReferensiService;
use App\Services\Tka\Analytics\TkaClassHeatmapBuilder;
use App\Services\Tka\Analytics\TkaEraporSyncService;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class RefactorP2ExtractionTest extends TestCase
{
    public function test_kelas_ekstraksi_dapat_diresolve_dari_container(): void
    {
        $this->assertInstanceOf(TcpAttendanceReader::class, app(TcpAttendanceReader::class));
        $this->assertInstanceOf(PowerShellAttendanceReader::class, app(PowerShellAttendanceReader::class));
        $this->assertInstanceOf(OdbcAttendanceReader::class, app(OdbcAttendanceReader::class));
        $this->assertInstanceOf(DapodikPreviewBuilder::class, app(DapodikPreviewBuilder::class));
        $this->assertInstanceOf(PesertaDidikSync::class, app(PesertaDidikSync::class));
        $this->assertInstanceOf(TkaEraporSyncService::class, app(TkaEraporSyncService::class));
        $this->assertInstanceOf(TkaClassHeatmapBuilder::class, app(TkaClassHeatmapBuilder::class));
        $this->assertInstanceOf(PresensiRekapQuery::class, app(PresensiRekapQuery::class));
        $this->assertInstanceOf(PresensiLaporanExporter::class, app(PresensiLaporanExporter::class));
        $this->assertInstanceOf(FotoSiswaReferensiService::class, app(FotoSiswaReferensiService::class));
    }

    public function test_peserta_didik_sync_map_gender(): void
    {
        $this->assertSame('L', PesertaDidikSync::mapGender('Laki-laki'));
        $this->assertSame('L', PesertaDidikSync::mapGender('l'));
        $this->assertSame('P', PesertaDidikSync::mapGender('Perempuan'));
        $this->assertSame('P', PesertaDidikSync::mapGender('pr'));
        $this->assertNull(PesertaDidikSync::mapGender(null));
    }

    public function test_tka_class_heatmap_builder_helpers(): void
    {
        $this->assertSame('Kelas 6', TkaClassHeatmapBuilder::extractTingkat('VI-A'));
        $this->assertSame('Kelas 4', TkaClassHeatmapBuilder::extractTingkat('4B'));
        $this->assertSame('Lainnya', TkaClassHeatmapBuilder::extractTingkat('  '));

        $this->assertSame('A', TkaClassHeatmapBuilder::inferFaseFromKelas('2A'));
        $this->assertSame('B', TkaClassHeatmapBuilder::inferFaseFromKelas('4B'));
        $this->assertSame('C', TkaClassHeatmapBuilder::inferFaseFromKelas('VI'));

        $this->assertSame('unggul', TkaClassHeatmapBuilder::heatmapSeverity(90.0, 70.0));
        $this->assertSame('memadai', TkaClassHeatmapBuilder::heatmapSeverity(72.0, 70.0));
        $this->assertSame('waspada', TkaClassHeatmapBuilder::heatmapSeverity(60.0, 70.0));
        $this->assertSame('kritis', TkaClassHeatmapBuilder::heatmapSeverity(40.0, 70.0));
    }

    public function test_presensi_laporan_exporter_menulis_bom_dan_header_csv(): void
    {
        $exporter = new PresensiLaporanExporter;
        $stream = fopen('php://memory', 'r+');
        $this->assertIsResource($stream);

        $exporter->writeCsv($stream, [
            'kategori' => 'guru',
            'periode' => 'harian',
            'tanggal' => '2026-12-08',
            'bulan' => 12,
            'tahun' => 2026,
        ], ['rows' => []]);

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        $this->assertIsString($csv);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Nama Pegawai', $csv);
    }

    public function test_komponen_chart_data_melakukan_hex_escaping_aman(): void
    {
        $rendered = trim(Blade::render('<x-chart-data :value="$data" />', [
            'data' => ['label' => "</script><img src=x onerror=alert('x')>&\""],
        ]));

        $this->assertStringNotContainsString('</script>', $rendered);
        $this->assertStringContainsString('\u003C', $rendered);
        $this->assertStringContainsString('\u0027', $rendered);
        $this->assertStringContainsString('\u0026', $rendered);
        $this->assertSame(
            ['label' => "</script><img src=x onerror=alert('x')>&\""],
            json_decode($rendered, true),
        );
    }

    public function test_scope_semester_case_insensitive_pada_nilai_erapor(): void
    {
        $query = NilaiErapot::query()->semesterCaseInsensitive(' Ganjil ');

        $this->assertStringContainsString('LOWER(semester) = ?', $query->toSql());
        $this->assertContains('ganjil', $query->getBindings());
    }
}
