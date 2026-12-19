<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\User;
use App\Services\Navigation\CommandPaletteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DapodikPushFlagTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function rutePushProvider(): array
    {
        return [
            'index' => ['GET', '/admin/dapodik/push'],
            'status' => ['GET', '/admin/dapodik/push/status'],
            'sekolah' => ['POST', '/admin/dapodik/push/sekolah'],
            'peserta-didik' => ['POST', '/admin/dapodik/push/peserta-didik'],
            'gtk' => ['POST', '/admin/dapodik/push/gtk'],
            'rombel' => ['POST', '/admin/dapodik/push/rombel'],
            'jadwal' => ['POST', '/admin/dapodik/push/jadwal'],
            'nilai-rapor' => ['POST', '/admin/dapodik/push/nilai-rapor'],
            'kehadiran' => ['POST', '/admin/dapodik/push/kehadiran'],
        ];
    }

    public function test_default_config_push_dinonaktifkan(): void
    {
        $this->assertFalse((bool) config('dapodik.push_enabled'));
    }

    #[DataProvider('rutePushProvider')]
    public function test_nonaktif_semua_rute_push_ditolak_404(string $metode, string $url): void
    {
        config(['dapodik.push_enabled' => false]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->json($metode, $url)->assertNotFound();
    }

    public function test_nonaktif_tautan_sidebar_dan_command_palette_disembunyikan(): void
    {
        config(['dapodik.push_enabled' => false]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.dapodik.push.index'), false);

        $rute = collect(app(CommandPaletteService::class)->itemsFor($admin))->pluck('route');
        $this->assertFalse($rute->contains('admin.dapodik.push.index'));
        $this->assertTrue($rute->contains('admin.dapodik.index'));
    }

    public function test_aktif_perilaku_lama_halaman_dan_status_terbuka_serta_menu_tampil(): void
    {
        config(['dapodik.push_enabled' => true]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin/dapodik/push')->assertOk();
        $this->actingAs($admin)->get('/admin/dapodik/push/status')->assertOk()->assertJsonPath('success', true);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.dapodik.push.index'), false);

        $rute = collect(app(CommandPaletteService::class)->itemsFor($admin))->pluck('route');
        $this->assertTrue($rute->contains('admin.dapodik.push.index'));
    }

    public function test_aktif_post_push_tidak_lagi_404(): void
    {
        config(['dapodik.push_enabled' => true]);
        $admin = User::factory()->admin()->create();

        $this->assertNotSame(404, $this->actingAs($admin)->postJson('/admin/dapodik/push/sekolah')->getStatusCode());
    }

    public function test_nonaktif_checklist_dasbor_disembunyikan_dan_dikeluarkan_dari_penyebut_progres(): void
    {
        config(['dapodik.push_enabled' => false]);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        /** @var array<int, array{label: string, done: bool, percent: float|int}> $statusKerja */
        $statusKerja = $response->viewData('statusKerja');
        $doneCount = collect($statusKerja)->where('done', true)->count();

        $this->assertGreaterThan(0, $doneCount);
        $this->assertCount(21, $statusKerja);
        $this->assertFalse(collect($statusKerja)->pluck('label')->contains('Kirim Nilai Ke Dapodik'));
        $this->assertSame(round((float) collect($statusKerja)->avg('percent'), 2), $response->viewData('progresKerja'));
        $this->assertNotSame(round((float) collect($statusKerja)->sum('percent') / 22, 2), $response->viewData('progresKerja'));
        $response->assertDontSee('Kirim Nilai Ke Dapodik');
    }

    public function test_aktif_checklist_dasbor_tampil_dan_masuk_penyebut_progres(): void
    {
        config(['dapodik.push_enabled' => true]);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        /** @var array<int, array{label: string, done: bool, percent: float|int}> $statusKerja */
        $statusKerja = $response->viewData('statusKerja');
        $doneCount = collect($statusKerja)->where('done', true)->count();

        $this->assertGreaterThan(0, $doneCount);
        $this->assertCount(22, $statusKerja);
        $this->assertTrue(collect($statusKerja)->pluck('label')->contains('Kirim Nilai Ke Dapodik'));
        $this->assertSame(round((float) collect($statusKerja)->avg('percent'), 2), $response->viewData('progresKerja'));
        $response->assertSee('Kirim Nilai Ke Dapodik');
    }

    public function test_nonaktif_endpoint_api_export_bridge_ditolak_404_json_setelah_apikey_dan_tenant(): void
    {
        config(['dapodik.push_enabled' => false]);
        $admin = User::factory()->admin()->create();
        $apiKey = ApiKey::generate($admin->id, 'Bridge Export Flag Test')['plaintext_key'];

        $exportRoute = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'api/dapodik/sync/export/{modul}');
        $this->assertNotNull($exportRoute);

        $middlewares = $exportRoute->gatherMiddleware();
        $idxApiKey = array_search('apikey:dapodik:import', $middlewares, true);
        $idxTenant = array_search('tenant', $middlewares, true);
        $idxPush = array_search('dapodik.push', $middlewares, true);

        $this->assertIsInt($idxApiKey);
        $this->assertIsInt($idxTenant);
        $this->assertIsInt($idxPush, 'Middleware dapodik.push wajib terpasang pada api/dapodik/sync/export/{modul}.');
        $this->assertGreaterThan($idxApiKey, $idxPush);
        $this->assertGreaterThan($idxTenant, $idxPush);

        // Tanpa API key tetap ditolak 401 terlebih dahulu oleh apikey:dapodik:import.
        $this->getJson('/api/dapodik/sync/export/nilai-rapor')->assertUnauthorized();

        foreach (['nilai-rapor', 'kehadiran', 'sekolah', 'peserta-didik'] as $modul) {
            $res = $this->withHeaders(['X-API-Key' => $apiKey])
                ->get("/api/dapodik/sync/export/{$modul}");

            $res->assertNotFound()
                ->assertHeader('content-type', 'application/json')
                ->assertJsonStructure(['message']);
        }
    }

    public function test_aktif_endpoint_api_export_bridge_mengembalikan_perilaku_lama(): void
    {
        config(['dapodik.push_enabled' => true]);
        $admin = User::factory()->admin()->create();
        $apiKey = ApiKey::generate($admin->id, 'Bridge Export Active Test')['plaintext_key'];

        $this->withHeaders(['X-API-Key' => $apiKey])
            ->getJson('/api/dapodik/sync/export/nilai-rapor')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'modul' => 'nilai-rapor',
                'total' => 0,
            ]);

        $this->withHeaders(['X-API-Key' => $apiKey])
            ->getJson('/api/dapodik/sync/export/modul-asing')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
