<?php

namespace Tests\Feature;

use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_tombol_sandi_dapat_ditab_dan_email_kirim_ulang_memiliki_label(): void
    {
        $response = $this->withSession(['pending_tenant_uuid' => fake()->uuid()])
            ->get(route('login'))->assertOk();

        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $toggle = $document->querySelector('button#btnTogglePassword');
        $this->assertNotNull($toggle);
        $this->assertFalse($toggle->hasAttribute('disabled'));
        $this->assertSame(0, (int) $toggle->getAttribute('tabindex'));
        $this->assertNotNull($document->querySelector('input#verification-email[type=email]'));
        $this->assertSame('Email operator terdaftar', $document->querySelector('label[for=verification-email]')?->textContent);
    }

    public function test_halaman_login_menampilkan_tombol_kembali_dan_toggle_mata_password(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Kembali ke Beranda');
        $response->assertSee(route('landing'));
        $response->assertSee('btnTogglePassword');
        $response->assertSee('eyeIcon');
        $response->assertSee('eyeSlashIcon');
    }
}
