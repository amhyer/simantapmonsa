<?php

namespace App\Services\Backup;

use App\Modules\Tenant\Contexts\TenantContext;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use UnexpectedValueException;

/**
 * Penandatanganan dan verifikasi HMAC-SHA256 streaming untuk berkas backup JSON.
 *
 * Format ekor berkas (tepat 118 byte, tanpa byte tambahan setelahnya):
 *   ,\n"signature": {"alg":"hmac-sha256","v":1,"mac":"<64 hex>"}\n}\n
 *
 * MAC dihitung atas seluruh byte persis sebelum anggota "signature" (dari '{'
 * pembuka hingga penutup ']' tabel terakhir), termasuk "metadata" dan seluruh
 * baris data, menggunakan hash_init/hash_update per chunk (memori konstan).
 */
class BackupSignature
{
    public const TAIL_BYTES = 118;

    public const CHUNK_SIZE = 65536;

    private const TAIL_REGEX = '/\A,\n"signature": \{"alg":"hmac-sha256","v":1,"mac":"([0-9a-f]{64})"\}\n\}\n\z/';

    private const MAX_METADATA_PEEK_BYTES = 65536;

    public function isMultiTenantMode(?int $tenantId = null): bool
    {
        return $tenantId !== null
            || (bool) config('simantap.multi_tenant_enabled', false)
            || TenantContext::check();
    }

    public function primaryKey(): ?string
    {
        $raw = trim((string) config('backup.signing_key', ''));

        return $raw !== '' ? $raw : null;
    }

    /**
     * @return list<string>
     */
    public function verificationKeys(): array
    {
        $keys = [];
        $primary = $this->primaryKey();
        if ($primary !== null) {
            $keys[] = $primary;
        }

        $previous = config('backup.signing_previous_keys', []);
        if (is_string($previous)) {
            $previous = explode(',', $previous);
        }

        if (is_array($previous)) {
            foreach ($previous as $candidate) {
                $trimmed = trim((string) $candidate);
                if ($trimmed !== '' && ! in_array($trimmed, $keys, true)) {
                    $keys[] = $trimmed;
                }
            }
        }

        return $keys;
    }

    /**
     * Ambil kunci utama untuk ekspor. Pada mode multi-tenant, kunci kosong gagal keras.
     */
    public function requirePrimaryKeyForExport(?int $tenantId = null): ?string
    {
        $key = $this->primaryKey();
        if ($key !== null) {
            return $key;
        }

        if ($this->isMultiTenantMode($tenantId)) {
            throw new BackupSigningConfigurationException(
                'Konfigurasi BACKUP_SIGNING_KEY wajib diisi untuk ekspor backup pada mode multi-tenant.'
            );
        }

        return null;
    }

    public function formatSignatureTail(string $mac): string
    {
        return ",\n\"signature\": {\"alg\":\"hmac-sha256\",\"v\":1,\"mac\":\"{$mac}\"}\n}\n";
    }

    /**
     * Tanda tangani string JSON objek root (mis. dari json_encode) menjadi berkas
     * bertanda tangan dengan format ekor kanonik.
     */
    public function signJsonString(string $jsonObject, string $key): string
    {
        $trimmed = rtrim($jsonObject);
        if (! str_starts_with($trimmed, '{') || ! str_ends_with($trimmed, '}')) {
            throw new RuntimeException('Payload backup harus berupa objek JSON.');
        }

        $body = rtrim(substr($trimmed, 0, -1));
        $ctx = hash_init('sha256', HASH_HMAC, $key);
        hash_update($ctx, $body);
        $mac = hash_final($ctx);

        return $body.$this->formatSignatureTail($mac);
    }

    /**
     * Verifikasi tanda tangan dan metadata berkas backup secara streaming
     * (memori konstan) sebelum pembacaan tabel sementara atau transaksi DB.
     *
     * @param  resource  $stream
     * @return array{signed: bool, metadata: array<string, mixed>|null}
     */
    public function verifyStream($stream, bool $multiTenant, ?int $expectedTenantId = null): array
    {
        if (! is_resource($stream)) {
            throw new RuntimeException('Backup stream tidak valid.');
        }

        if ($multiTenant && $this->primaryKey() === null) {
            throw new BackupSigningConfigurationException(
                'Konfigurasi BACKUP_SIGNING_KEY wajib diisi untuk restore backup pada mode multi-tenant.'
            );
        }

        $stat = fstat($stream);
        $size = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;

        if ($size <= 0) {
            $this->reject('empty_stream', $expectedTenantId);
        }

        $tailMatches = [];
        $hasValidTailFormat = false;
        if ($size > self::TAIL_BYTES) {
            if (fseek($stream, $size - self::TAIL_BYTES) !== 0) {
                throw new RuntimeException('Gagal membaca bagian akhir berkas backup.');
            }
            $tail = $this->readExact($stream, self::TAIL_BYTES);
            $hasValidTailFormat = preg_match(self::TAIL_REGEX, $tail, $tailMatches) === 1;
        }

        if (! $hasValidTailFormat) {
            if ($multiTenant) {
                $this->reject('missing_or_malformed_signature_tail', $expectedTenantId);
            }

            // Pada mode satu sekolah tanpa TenantContext, tetap tolak jika ekor memuat
            // anggota "signature" yang rusak atau memiliki byte tambahan setelahnya.
            $peekLen = min($size, 512);
            if ($peekLen > 0 && fseek($stream, $size - $peekLen) === 0) {
                $tailWindow = (string) fread($stream, $peekLen);
                if (str_contains($tailWindow, '"signature"')) {
                    $this->reject('malformed_signature_or_trailing_bytes', $expectedTenantId);
                }
            }

            rewind($stream);

            return ['signed' => false, 'metadata' => null];
        }

        $providedMac = $tailMatches[1];
        $keys = $this->verificationKeys();
        if ($keys === []) {
            throw new BackupSigningConfigurationException(
                'Berkas backup bertanda tangan memerlukan konfigurasi BACKUP_SIGNING_KEY.'
            );
        }

        $payloadLength = $size - self::TAIL_BYTES;
        $contexts = [];
        foreach ($keys as $key) {
            $contexts[] = hash_init('sha256', HASH_HMAC, $key);
        }

        if (fseek($stream, 0) !== 0) {
            throw new RuntimeException('Gagal memposisikan ulang stream backup.');
        }

        $remaining = $payloadLength;
        while ($remaining > 0) {
            $toRead = min(self::CHUNK_SIZE, $remaining);
            $chunk = fread($stream, $toRead);
            if ($chunk === false || $chunk === '') {
                $this->reject('unexpected_eof_during_hmac', $expectedTenantId);
            }

            foreach ($contexts as $ctx) {
                hash_update($ctx, $chunk);
            }

            $remaining -= strlen($chunk);
        }

        $matched = false;
        foreach ($contexts as $ctx) {
            $computed = hash_final($ctx);
            if (hash_equals($computed, $providedMac)) {
                $matched = true;
            }
        }

        if (! $matched) {
            $this->reject('invalid_hmac_signature', $expectedTenantId);
        }

        $metadata = $this->extractMetadataFromStream($stream);

        if ($expectedTenantId !== null) {
            $metaScope = is_array($metadata) ? ($metadata['scope'] ?? null) : null;
            $metaTenantId = is_array($metadata) && array_key_exists('tenant_id', $metadata)
                ? $metadata['tenant_id']
                : null;

            if (
                $metaScope !== 'tenant'
                || $metaTenantId === null
                || (int) $metaTenantId !== $expectedTenantId
            ) {
                $this->reject('metadata_tenant_mismatch', $expectedTenantId, [
                    'metadata_scope' => is_scalar($metaScope) ? (string) $metaScope : null,
                    'metadata_tenant_id' => is_numeric($metaTenantId) ? (int) $metaTenantId : null,
                ]);
            }
        }

        rewind($stream);

        return ['signed' => true, 'metadata' => $metadata];
    }

    /**
     * Ekstrak objek root "metadata" dari awal stream (dibatasi 64 KiB).
     *
     * @param  resource  $stream
     * @return array<string, mixed>|null
     */
    private function extractMetadataFromStream($stream): ?array
    {
        rewind($stream);
        $head = (string) fread($stream, self::MAX_METADATA_PEEK_BYTES);
        if ($head === '') {
            return null;
        }

        if (preg_match('/"metadata"\s*:\s*\{/', $head, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $startBrace = $m[0][1] + strlen($m[0][0]) - 1;
        $depth = 0;
        $inString = false;
        $escape = false;
        $len = strlen($head);

        for ($i = $startBrace; $i < $len; $i++) {
            $ch = $head[$i];

            if ($inString) {
                if ($escape) {
                    $escape = false;
                } elseif ($ch === '\\') {
                    $escape = true;
                } elseif ($ch === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($ch === '"') {
                $inString = true;
            } elseif ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth === 0) {
                    $raw = substr($head, $startBrace, $i - $startBrace + 1);
                    $decoded = json_decode($raw, true);

                    return is_array($decoded) ? $decoded : null;
                }
            }
        }

        return null;
    }

    /** @param resource $stream */
    private function readExact($stream, int $bytes): string
    {
        $buf = '';
        while (strlen($buf) < $bytes) {
            $chunk = fread($stream, $bytes - strlen($buf));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buf .= $chunk;
        }

        return $buf;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function reject(string $reason, ?int $expectedTenantId, array $extra = []): never
    {
        Log::warning('Verifikasi tanda tangan backup ditolak.', array_merge([
            'reason' => $reason,
            'expected_tenant_id' => $expectedTenantId,
        ], $extra));

        throw new UnexpectedValueException('Berkas backup tidak valid.');
    }
}
