<?php

namespace Tests\Feature;

use App\Providers\TelescopeServiceProvider;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\Watchers\RequestWatcher;
use Tests\TestCase;

class TelescopeRedactionTest extends TestCase
{
    public function test_parameter_qr_otp_dan_sandi_disamarkan(): void
    {
        $provider = new TelescopeServiceProvider($this->app);
        $provider->register();

        $parameterSensitif = [
            'qr_payload',
            'qr_token',
            'code',
            'otp',
            'otp_code',
            'recovery_code',
            'mfa_code',
            'kata_sandi',
            'kata_sandi_confirmation',
            'kata_sandi_saat_ini',
            'kata_sandi_baru',
            'kata_sandi_baru_confirmation',
            'password',
            'password_confirmation',
            'password_baru',
            'password_baru_confirmation',
            'new_password',
            'new_password_confirmation',
            'current_password',
            'admin_password',
            'token',
        ];

        foreach ($parameterSensitif as $parameter) {
            $this->assertContains($parameter, Telescope::$hiddenRequestParameters, "Parameter {$parameter} belum disamarkan Telescope.");
        }

        $watcher = new class extends RequestWatcher
        {
            public function payloadUji(array $payload): array
            {
                return $this->payload($payload);
            }
        };

        $payload = [
            'qr_payload' => 'QR-RAW-RAHASIA',
            'code' => '123456',
            'kata_sandi_saat_ini' => 'sandi-lama',
            'password_baru' => 'sandi-baru',
            'password_baru_confirmation' => 'sandi-baru',
            'nama' => 'Nilai aman',
        ];

        $hasil = $watcher->payloadUji($payload);

        foreach (['qr_payload', 'code', 'kata_sandi_saat_ini', 'password_baru', 'password_baru_confirmation'] as $parameter) {
            $this->assertSame('********', $hasil[$parameter], "Nilai {$parameter} tidak disamarkan.");
        }
        $this->assertSame('Nilai aman', $hasil['nama']);
    }
}
