<?php

namespace Tests\Concerns;

use App\Services\Backup\BackupSignature;
use Illuminate\Http\UploadedFile;

trait SignsBackupPayloads
{
    protected string $testBackupSigningKey = 'simantap-test-backup-signing-key-32bytes';

    protected function enableBackupSigningKey(?string $key = null, array $previousKeys = []): void
    {
        config([
            'backup.signing_key' => $key ?? $this->testBackupSigningKey,
            'backup.signing_previous_keys' => $previousKeys,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function signBackupPayload(array $payload, ?string $key = null): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return app(BackupSignature::class)->signJsonString($json, $key ?? $this->testBackupSigningKey);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function makeSignedBackupUpload(
        array $payload,
        ?string $key = null,
        string $filename = 'backup-signed.json',
    ): UploadedFile {
        return UploadedFile::fake()->createWithContent(
            $filename,
            $this->signBackupPayload($payload, $key),
        );
    }
}
