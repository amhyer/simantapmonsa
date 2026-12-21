<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi perbaikan audit UI menyeluruh (layout, tombol, badge, sidebar,
 * tab, header, paginasi kustom, flash alert, auth screens, dan dark mode landing).
 */
class UiAuditComponentsAndLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_css_inti_memuat_fa7_chevron_disabled_button_kelas_hilang_dan_tailwind_class_strategy(): void
    {
        $layoutCss = file_get_contents(resource_path('css/layout.css'));
        $bootstrapCss = file_get_contents(resource_path('css/padanan-bootstrap.css'));
        $tailwindCfg = file_get_contents(base_path('tailwind.config.js'));
        $appJs = file_get_contents(resource_path('js/app.js'));

        $this->assertIsString($layoutCss);
        $this->assertIsString($bootstrapCss);
        $this->assertIsString($tailwindCfg);
        $this->assertIsString($appJs);

        // FA7 chevron fix & komponen lengkap
        $this->assertStringContainsString("font-family: 'Font Awesome 7 Free'", $layoutCss);
        $this->assertStringContainsString('.btn:disabled', $layoutCss);
        $this->assertStringContainsString('.btn-white', $layoutCss);
        $this->assertStringContainsString('.page-header', $layoutCss);
        $this->assertStringContainsString('.empty-state-title', $layoutCss);
        $this->assertStringContainsString('.simantap-pagination', $layoutCss);
        $this->assertStringContainsString('.tab-strip', $layoutCss);
        $this->assertStringContainsString('.admin-tabs', $layoutCss);
        $this->assertStringContainsString('.note-dismissible', $layoutCss);
        $this->assertStringContainsString('.main-content.has-impersonate-banner .topbar', $layoutCss);

        // Badge warna kelas digital / presensi / perangkat
        foreach (['.badge-blue', '.badge-green', '.badge-amber', '.badge-gray', '.badge-purple', '.badge-red', '.badge-ok', '.badge-neutral'] as $cls) {
            $this->assertStringContainsString($cls, $bootstrapCss);
        }

        // Tailwind anti OS dark-mode leak + scoped forms
        $this->assertStringContainsString("darkMode: 'class'", $tailwindCfg);
        $this->assertStringContainsString("forms({ strategy: 'class' })", $tailwindCfg);

        // Peningkatan JS behavior
        $this->assertStringContainsString('initSidebarScroll();', $appJs);
        $this->assertStringContainsString('initImpersonateOffset();', $appJs);
        $this->assertStringContainsString('initCustomModalEscape();', $appJs);
        $this->assertStringContainsString('form button[onclick]', $appJs);
    }

    public function test_sidebar_link_merender_badge_merah_kritis_dan_aria_current(): void
    {
        $html = Blade::render('<x-sidebar-link href="/tes" icon="lucide-bell" label="Notif" badge="4" badge-type="bad" :active="true" />');

        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('background:var(--bad)', $html);
        $this->assertStringContainsString('>4<', $html);
    }

    public function test_tema_admin_emerald_terpusat_flash_error_merah_dan_impersonate_class_aktif(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $res = $this->actingAs($admin)
            ->withSession([
                'error' => 'Terjadi galat uji',
                'impersonator_id' => $superAdmin->id,
            ])
            ->get(route('admin.users.index'));

        $res->assertOk();
        $html = $res->getContent();
        $this->assertIsString($html);

        // Tema emerald aktif pada halaman non-dasbor admin
        $this->assertStringContainsString('--navy: #065F46;', $html);
        // Flash error memakai note-bad (merah) & dismissible
        $this->assertStringContainsString('note note-bad note-dismissible', $html);
        $this->assertStringContainsString('Terjadi galat uji', $html);
        // Main content membawa class koordinasi sticky impersonate banner
        $this->assertStringContainsString('main-content has-impersonate-banner', $html);
        // Tab peran memakai .tab-strip & role="tablist"
        $this->assertStringContainsString('class="tab-strip" role="tablist"', $html);
    }

    public function test_paginasi_kustom_simantap_terpasang_global_tanpa_dark_bg_tailwind(): void
    {
        $paginator = new LengthAwarePaginator(
            items: collect(range(1, 10)),
            total: 30,
            perPage: 10,
            currentPage: 2,
            options: ['path' => '/contoh']
        );

        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('simantap-pagination', $html);
        $this->assertStringContainsString('Menampilkan', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringNotContainsString('dark:bg-gray-800', $html);
    }

    public function test_kelas_digital_guru_tidak_memiliki_double_h1_dan_sidebar_hormati_feature_flags(): void
    {
        $this->withoutVite();
        config(['simantap.multi_tenant_enabled' => true]);

        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => '77000101',
            'nama_sekolah' => 'SMPN Uji UI',
            'subdomain' => 'smpnujiui',
            'aktif' => true,
            'meta' => [
                'features' => [
                    'erapor' => false,
                    'cbt' => false,
                    'presensi' => false,
                ],
            ],
        ]);

        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id, 'aktif' => true]);
        $resGuru = $this->actingAs($guru)->get(route('guru.kelas-digital.index'));
        $resGuru->assertOk();
        $htmlGuru = (string) $resGuru->getContent();
        $this->assertSame(1, substr_count(strtolower($htmlGuru), '<h1'), 'Halaman Kelas Digital guru hanya boleh punya tepat satu tag <h1>.');

        $kepsek = User::factory()->create(['peran' => 'kepsek', 'tenant_id' => $tenant->id, 'aktif' => true, 'force_password_change' => false]);
        $resKepsek = $this->actingAs($kepsek)->get(route('kepsek.dashboard'));
        $resKepsek->assertOk();
        $resKepsek->assertDontSee('Presensi Saya');
        $resKepsek->assertDontSee('Daya Serap &amp; Benchmark TKA', false);
    }

    public function test_halaman_auth_terpadu_dan_landing_dark_mode_kontras_terjaga(): void
    {
        $this->withoutVite();

        $forgot = $this->get(route('password.request'));
        $forgot->assertOk();
        $forgot->assertSee('login-container');
        $forgot->assertSee('Kembali ke Halaman Masuk');

        $landing = $this->get(route('landing'));
        $landing->assertOk();
        $landingHtml = (string) $landing->getContent();
        $this->assertStringContainsString('[data-theme="dark"] .navbar .logo-text', $landingHtml);
        $this->assertStringContainsString('[data-theme="dark"] .btn-nav-outline', $landingHtml);
        $this->assertStringContainsString('[data-theme="dark"] .navbar .nav-links.open', $landingHtml);
        $this->assertStringContainsString('[data-theme="dark"] .features, [data-theme="dark"] .how-it-works, [data-theme="dark"] .testimonials', $landingHtml);
        $this->assertStringContainsString('[data-theme="dark"] .quiz-section', $landingHtml);
    }
}
