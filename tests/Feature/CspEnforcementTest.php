<?php

namespace Tests\Feature;

use App\Models\Siswa;
use App\Models\User;
use App\Support\CspPolicyBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class CspEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_directive_csp_bawaan_bebas_cdn_eksternal_dan_mempertahankan_kebutuhan_aplikasi(): void
    {
        $policy = CspPolicyBuilder::build();

        $this->assertStringNotContainsString('cdn.jsdelivr.net', $policy);
        $this->assertStringNotContainsString('unpkg.com', $policy);

        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' 'unsafe-eval'", $policy);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString("font-src 'self' data:", $policy);
        $this->assertStringContainsString("img-src 'self' data: blob:", $policy);
        $this->assertStringContainsString("media-src 'self' blob:", $policy);
        $this->assertStringContainsString("connect-src 'self'", $policy);
        $this->assertStringContainsString("frame-src 'self' https://www.youtube-nocookie.com", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString('report-uri /csp-report', $policy);
    }

    public function test_enforce_opt_in_memasang_csp_pada_html_dan_mencegah_header_ganda_report_only(): void
    {
        config([
            'security.csp.enabled' => true,
            'security.csp.enforce' => true,
            'security.content_security_policy' => '',
        ]);

        $response = $this->get(route('login'))->assertOk();

        $this->assertTrue($response->headers->has('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));

        $header = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $header);
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' 'unsafe-eval'", $header);
        $this->assertStringContainsString("media-src 'self' blob:", $header);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $header);
        $this->assertStringNotContainsString('unpkg.com', $header);
    }

    public function test_security_csp_tetap_berfungsi_sebagai_override_penuh(): void
    {
        $custom = "default-src 'self'; object-src 'none'; frame-ancestors 'none'";

        config([
            'security.csp.enabled' => true,
            'security.csp.enforce' => true,
            'security.content_security_policy' => $custom,
        ]);

        $response = $this->get(route('login'))->assertOk();

        $this->assertSame($custom, $response->headers->get('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_csp_enforce_dilewati_pada_json_media_biner_streaming_dan_docs_api_saat_dev_tools_aktif(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        config([
            'security.csp.enforce' => true,
            'security.csp.enabled' => false,
            'security.content_security_policy' => '',
        ]);

        // 1. Respons JSON melewati CSP.
        $jsonRes = $this->getJson('/api/tka-statistik')->assertOk();
        $this->assertFalse($jsonRes->headers->has('Content-Security-Policy'));

        // 2. Respons media biner (/media/siswa/{uuid}/foto) melewati CSP.
        $admin = User::factory()->create(['peran' => 'admin', 'aktif' => true, 'force_password_change' => false]);
        $siswa = Siswa::create([
            'nis' => '20269902',
            'nama_peserta_didik' => 'Siswa CSP Enforce Media',
            'jenis_kelamin' => 'L',
            'kelas' => '5A',
            'foto' => 'foto-siswa/cspenforce123.png',
            'aktif' => true,
        ]);
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('local')->put($siswa->foto, $png);

        $mediaRes = $this->actingAs($admin)->get(route('media.siswa.foto', $siswa))->assertOk();
        $this->assertFalse($mediaRes->headers->has('Content-Security-Policy'));

        // 3. StreamedResponse & BinaryFileResponse melewati CSP.
        $htmlReq = Request::create('/dashboard', 'GET');
        $this->assertFalse(CspPolicyBuilder::shouldApply($htmlReq, new StreamedResponse(fn () => null)));

        $tmpFile = tempnam(sys_get_temp_dir(), 'csp_bin_');
        $this->assertIsString($tmpFile);
        try {
            $this->assertFalse(CspPolicyBuilder::shouldApply($htmlReq, new BinaryFileResponse($tmpFile)));
        } finally {
            @unlink($tmpFile);
        }

        // 4. Pengecualian /docs/api HANYA berlaku bila Scramble dev tools aktif.
        $docsReq = Request::create('/docs/api', 'GET');
        $htmlRes = new Response('<html></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']);

        config(['scramble.dev_tools.enabled' => true]);
        $this->assertFalse(CspPolicyBuilder::shouldApply($docsReq, $htmlRes));

        config(['scramble.dev_tools.enabled' => false]);
        $this->assertTrue(CspPolicyBuilder::shouldApply($docsReq, $htmlRes));
    }

    public function test_mode_lokal_dengan_public_hot_mengizinkan_vite_dev_server(): void
    {
        $hotPath = public_path('hot');
        $hadHot = file_exists($hotPath);
        $prevEnv = $this->app['env'];

        if (! $hadHot) {
            file_put_contents($hotPath, 'http://127.0.0.1:5173');
        }
        $this->app['env'] = 'local';

        try {
            $policy = CspPolicyBuilder::build();
            $this->assertStringContainsString('http://localhost:5173', $policy);
            $this->assertStringContainsString('http://127.0.0.1:5173', $policy);
            $this->assertStringContainsString('ws://localhost:5173', $policy);
            $this->assertStringContainsString('ws://127.0.0.1:5173', $policy);
        } finally {
            $this->app['env'] = $prevEnv;
            if (! $hadHot && file_exists($hotPath)) {
                @unlink($hotPath);
            }
        }
    }
}
