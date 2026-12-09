<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi Audit UI P0 (reduced-motion tidak mematikan fitur fungsional JS)
 * dan P3 (aksesibilitas dropdown profil/notifikasi & modal konfirmasi di layout).
 */
class UiAuditP0P3Test extends TestCase
{
    use RefreshDatabase;

    public function test_p0_reduced_motion_hanya_menonaktifkan_animasi_bukan_fitur_fungsional(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertIsString($js);

        // Guard lama yang mengembalikan seluruh initSimantapUI tidak boleh ada lagi.
        $this->assertStringNotContainsString(
            "if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;",
            $js
        );

        // Fitur behavior berjalan di luar guard !prefersReducedMotion; motion di dalamnya.
        $posBehaviorSearch = strpos($js, 'initTableSearch();');
        $posBehaviorAccordion = strpos($js, 'initSidebarAccordion();');
        $posMotionGuard = strpos($js, 'if (!prefersReducedMotion)');
        $posMotionReveal = strpos($js, 'initReveal();');

        $this->assertNotFalse($posBehaviorSearch);
        $this->assertNotFalse($posBehaviorAccordion);
        $this->assertNotFalse($posMotionGuard);
        $this->assertNotFalse($posMotionReveal);

        $this->assertLessThan($posMotionGuard, $posBehaviorSearch);
        $this->assertLessThan($posMotionGuard, $posBehaviorAccordion);
        $this->assertGreaterThan($posMotionGuard, $posMotionReveal);
    }

    public function test_p3_topbar_dropdown_dan_notifikasi_memakai_button_semantik_dan_aria(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk();

        $html = $response->getContent();
        $this->assertIsString($html);

        // Tombol sidebar mobile, notifikasi, dan profil pengguna memakai <button type="button"> + ARIA
        $this->assertStringContainsString('id="sidebarToggleBtn"', $html);
        $this->assertStringContainsString('aria-controls="sidebar"', $html);

        $this->assertStringContainsString('id="notifBtn"', $html);
        $this->assertStringContainsString('aria-controls="notifPanel"', $html);
        $this->assertStringContainsString('id="notifPanel" role="region"', $html);

        $this->assertStringContainsString('id="userMenuBtn"', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('aria-controls="userMenuPanel"', $html);
        $this->assertStringContainsString('id="userMenuPanel" role="menu"', $html);

        // Tidak ada lagi <div class="user-dropdown" ... onclick=...>
        $this->assertDoesNotMatchRegularExpression('/<div[^>]*class="user-dropdown"[^>]*onclick=/', $html);

        // Handler Escape & pemulihan fokus pada modal konfirmasi tersedia
        $this->assertStringContainsString('function closeTopbarPanels(', $html);
        $this->assertStringContainsString('const previousFocus = document.activeElement;', $html);
    }
}
