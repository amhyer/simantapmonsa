<?php

namespace Tests\Feature;

use App\Models\PengaturanGuru;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuruIntegrasiSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_guru_dapat_menghubungkan_google_sheet_dengan_url_dan_nama_sheet(): void
    {
        $guru = User::factory()->guru()->create();

        $url = 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/edit';

        $this->actingAs($guru)
            ->post(route('guru.integrasi.connect'), [
                'spreadsheet_url' => $url,
                'sheet_name' => 'Nilai Kelas 6A',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pengaturan = PengaturanGuru::where('guru_id', $guru->id)->firstOrFail();
        $this->assertSame($url, $pengaturan->sistem['google_sheet_url'] ?? null);
        $this->assertSame('Nilai Kelas 6A', $pengaturan->sistem['spreadsheet_name'] ?? null);

        $this->actingAs($guru)
            ->get(route('guru.integrasi.index'))
            ->assertOk()
            ->assertSee('Nilai Kelas 6A')
            ->assertSee('1AbCdEfGhIjKlMnOpQrStUvWxYz');
    }

    public function test_guru_dapat_menghubungkan_google_sheet_dengan_spreadsheet_id_mentah(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->post(route('guru.integrasi.connect'), [
                'spreadsheet_url' => '1AbCdEfGhIjKlMnOpQrStUvWxYz',
                'sheet_name' => 'Sheet1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pengaturan = PengaturanGuru::where('guru_id', $guru->id)->firstOrFail();
        $this->assertSame(
            'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/edit',
            $pengaturan->sistem['google_sheet_url'] ?? null
        );
    }

    public function test_connect_menolak_skema_url_berbahaya_atau_format_tidak_valid(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->post(route('guru.integrasi.connect'), [
                'spreadsheet_url' => 'javascript:alert(1)',
                'sheet_name' => 'Sheet1',
            ])
            ->assertSessionHasErrors('spreadsheet_url');
    }

    public function test_halaman_integrasi_aman_merender_riwayat_sinkron_format_lama_dan_baru(): void
    {
        $guru = User::factory()->guru()->create();

        PengaturanGuru::create([
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'sistem' => [
                'google_sheet_url' => 'https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/edit',
                'spreadsheet_name' => 'Sheet1',
                'riwayat_sinkron' => [
                    ['waktu' => '2027-01-02 08:00:00', 'tipe' => 'full_sync', 'jumlah' => 12, 'status' => 'berhasil'],
                    ['waktu' => '2027-01-02 09:00:00', 'jenis' => 'Full Sync', 'jumlah_baris' => 25, 'status' => 'berhasil'],
                ],
            ],
        ]);

        $this->actingAs($guru)
            ->get(route('guru.integrasi.index'))
            ->assertOk()
            ->assertSee('full_sync')
            ->assertSee('Full Sync');
    }
}
