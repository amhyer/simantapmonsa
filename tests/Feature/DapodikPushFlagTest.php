<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Navigation\CommandPaletteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
