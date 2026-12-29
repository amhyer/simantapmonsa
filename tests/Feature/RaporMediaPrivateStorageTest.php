<?php

namespace Tests\Feature;

use App\Models\SekolahSettings;
use App\Models\User;
use App\Services\Cetak\RaporMediaConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RaporMediaPrivateStorageTest extends TestCase
{
    use RefreshDatabase;

    private function fakePng(string $name = 'ttd.png'): UploadedFile
    {
        $tinyPng = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return UploadedFile::fake()->createWithContent($name, (string) $tinyPng);
    }

    public function test_logo_ttd_stores_wali_signature_on_private_local_disk_not_base64(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->admin()->create(['aktif' => true]);
        $guru = User::factory()->guru()->create(['aktif' => true]);

        $sekolah = SekolahSettings::create([
            'guru_id' => $admin->id,
            'nama_sekolah' => 'SDN Uji Media Privat',
            'pengaturan' => [],
        ]);

        // 1. Unggah pertama -> disimpan ke disk local privat, bukan base64 di DB
        $this->actingAs($admin)->post(route('admin.referensi.logo-ttd.store'), [
            'ttd_wali' => [$guru->id => $this->fakePng('wali1.png')],
        ])->assertRedirect(route('admin.referensi.logo-ttd'));

        $storedFirst = $sekolah->fresh()->pengaturan['ttd_wali_kelas'][(string) $guru->id] ?? null;
        $this->assertIsString($storedFirst);
        $this->assertStringStartsWith('private/identitas/ttd-wali/', $storedFirst);
        $this->assertFalse(str_starts_with($storedFirst, 'data:image/'));
        Storage::disk('local')->assertExists($storedFirst);

        // Resolver menghasilkan data URI untuk tampilan HTML/PDF
        $resolvedMap = app(RaporMediaConfigService::class)->resolveTtdWaliMap($sekolah->fresh());
        $this->assertArrayHasKey((string) $guru->id, $resolvedMap);
        $this->assertStringStartsWith('data:image/png;base64,', $resolvedMap[(string) $guru->id]);

        // 2. Unggah pengganti -> berkas lama otomatis terhapus
        $this->actingAs($admin)->post(route('admin.referensi.logo-ttd.store'), [
            'ttd_wali' => [$guru->id => $this->fakePng('wali2.png')],
        ])->assertRedirect(route('admin.referensi.logo-ttd'));

        $storedSecond = $sekolah->fresh()->pengaturan['ttd_wali_kelas'][(string) $guru->id] ?? null;
        $this->assertNotSame($storedFirst, $storedSecond);
        Storage::disk('local')->assertMissing($storedFirst);
        Storage::disk('local')->assertExists((string) $storedSecond);
    }

    public function test_modifikasi_tampilan_stores_watermark_on_private_local_disk_and_supports_legacy_fallback(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create(['aktif' => true]);
        $sekolah = SekolahSettings::create([
            'guru_id' => $admin->id,
            'nama_sekolah' => 'SDN Uji Watermark',
            'pengaturan' => [
                'tampilan_rapor' => [
                    'watermark_data_uri' => 'data:image/png;base64,LEGACYDATA',
                ],
                'ttd_wali_kelas' => [
                    '99' => 'data:image/png;base64,LEGACYWALI',
                ],
            ],
        ]);

        // Fallback baca data Base64 lama tetap berfungsi mulus
        $service = app(RaporMediaConfigService::class);
        $this->assertSame('data:image/png;base64,LEGACYDATA', $service->ambilTampilanRapor($sekolah)['watermark_data_uri']);
        $this->assertSame('data:image/png;base64,LEGACYWALI', $service->resolveTtdWaliMap($sekolah)['99']);

        // Unggah watermark baru -> pindah ke disk local privat & hapus legacy base64 di DB
        $this->actingAs($admin)->post(route('admin.cetak.modifikasi-tampilan.simpan'), [
            'font_family' => 'Arial',
            'size_judul_rapor' => 18,
            'size_judul_tabel' => 13,
            'size_isi_tabel' => 12,
            'warna_bg_header' => '#f0f0f0',
            'warna_bg_cell' => '#ffffff',
            'table_opacity' => 0,
            'warna_text_header' => '#000000',
            'warna_text_cell' => '#000000',
            'warna_border' => '#000000',
            'show_watermark' => '1',
            'file_watermark' => $this->fakePng('wm.png'),
            'watermark_opacity' => 75,
            'watermark_size' => 65,
            'kop_preset' => 'set_1',
            'pts_formatif_masuk' => '0',
            'pts_ttd_kepsek' => '1',
            'pts_tabel_ekskul' => '1',
        ])->assertRedirect(route('admin.cetak.modifikasi-tampilan'));

        $tampilanDb = $sekolah->fresh()->pengaturan['tampilan_rapor'] ?? [];
        $this->assertIsString($tampilanDb['watermark_path'] ?? null);
        $this->assertStringStartsWith('private/identitas/watermark/', $tampilanDb['watermark_path']);
        $this->assertNull($tampilanDb['watermark_data_uri'] ?? null);
        Storage::disk('local')->assertExists($tampilanDb['watermark_path']);

        $resolved = $service->ambilTampilanRapor($sekolah->fresh());
        $this->assertStringStartsWith('data:image/png;base64,', (string) $resolved['watermark_data_uri']);
    }
}
