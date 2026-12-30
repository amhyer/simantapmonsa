<?php

namespace Tests\Feature;

use Laravel\Telescope\Watchers\RequestWatcher;
use Tests\TestCase;

class TelescopeRedactionTest extends TestCase
{
    public function test_telescope_masks_credentials_and_headers_but_keeps_diagnostic_fields(): void
    {
        $watcher = new class extends RequestWatcher
        {
            public function redactPayload(array $input): array
            {
                return $this->payload($input);
            }

            public function redactHeaders(array $input): array
            {
                return $this->headers($input);
            }
        };

        $fields = [
            '_token', 'kata_sandi', 'kata_sandi_confirmation', 'kata_sandi_saat_ini',
            'kata_sandi_baru', 'kata_sandi_baru_confirmation', 'password', 'password_confirmation',
            'password_baru', 'password_baru_confirmation', 'new_password', 'new_password_confirmation',
            'current_password', 'admin_password', 'token', 'qr_payload', 'qr_token', 'code',
            'otp', 'otp_code', 'recovery_code', 'mfa_code',
        ];
        $payload = $watcher->redactPayload(array_fill_keys($fields, 'sensitive') + ['nama' => 'Nama uji']);
        foreach ($fields as $field) {
            $this->assertSame('********', $payload[$field], $field);
        }
        $this->assertSame('Nama uji', $payload['nama']);

        $headers = ['cookie', 'x-csrf-token', 'x-xsrf-token', 'x-api-key', 'authorization'];
        $redacted = $watcher->redactHeaders(array_fill_keys($headers, ['sensitive']) + ['accept' => ['text/html']]);
        foreach ($headers as $header) {
            $this->assertSame('********', $redacted[$header], $header);
        }
        $this->assertSame('text/html', $redacted['accept']);
    }
}
