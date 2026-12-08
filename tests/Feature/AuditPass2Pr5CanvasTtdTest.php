<?php

namespace Tests\Feature;

use App\Models\SekolahSettings;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Verifikasi PR 5 Audit Pass 2 (#7 / P3):
 * Hardening validasi kanvas TTD Pengawas (batas panjang max:, strict base64, PNG magic bytes, dan IMAGETYPE_PNG).
 */
class AuditPass2Pr5CanvasTtdTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $pengawas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Canvas TTD',
            'subdomain' => 'sdn-uji-canvas-ttd',
            'aktif' => true,
        ]);
        TenantContext::set($this->tenant->id);

        $this->pengawas = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'peran' => 'pengawas',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        // Hubungkan pengawas ke sekolah binaan agar lolos EnsureSchoolContext
        if (DB::getSchemaBuilder()->hasTable('pengawas_sekolah')) {
            DB::table('pengawas_sekolah')->insert([
                'pengawas_id' => $this->pengawas->id,
                'tenant_id' => $this->tenant->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_canvas_ttd_pengawas_menerima_png_valid_dan_menolak_payload_palsu_atau_terlalu_besar(): void
    {
        // 1. Payload palsu (bukan PNG magic bytes meski berawalan data:image/png;base64,) -> ditolak
        $fakePayload = 'data:image/png;base64,'.base64_encode(str_repeat('<script>alert(1)</script>', 10));
        $this->actingAs($this->pengawas)
            ->post(route('pengawas.ttd.store'), [
                'nama_pengawas' => 'Dr. Pengawas Uji',
                'nip_pengawas' => '197001011995011001',
                'ttd_pengawas_canvas' => $fakePayload,
            ])
            ->assertSessionHasErrors('ttd_pengawas_canvas');

        $this->assertEmpty(Storage::disk('local')->allFiles('private/identitas/ttd_pengawas'));

        // 2. Payload melebihi batas max:1500000 karakter -> ditolak di lapisan validasi
        $oversizedPayload = 'data:image/png;base64,'.str_repeat('A', 1500100);
        $this->actingAs($this->pengawas)
            ->post(route('pengawas.ttd.store'), [
                'nama_pengawas' => 'Dr. Pengawas Uji',
                'ttd_pengawas_canvas' => $oversizedPayload,
            ])
            ->assertSessionHasErrors('ttd_pengawas_canvas');

        // 3. PNG nyata (> 100 byte) -> diterima dan tersimpan ke disk local
        $img = imagecreatetruecolor(80, 40);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        $this->assertGreaterThan(100, strlen($pngBytes));
        $validCanvas = 'data:image/png;base64,'.base64_encode($pngBytes);

        $this->actingAs($this->pengawas)
            ->post(route('pengawas.ttd.store'), [
                'nama_pengawas' => 'Dr. Pengawas Uji',
                'nip_pengawas' => '197001011995011001',
                'ttd_pengawas_canvas' => $validCanvas,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $sekolah = SekolahSettings::where('tenant_id', $this->tenant->id)->firstOrFail();
        $savedPath = $sekolah->pengaturan['ttd_pengawas'] ?? null;
        $this->assertNotNull($savedPath);
        Storage::disk('local')->assertExists($savedPath);
    }
}
