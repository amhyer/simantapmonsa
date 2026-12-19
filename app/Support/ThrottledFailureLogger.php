<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Pencatat kegagalan ter-throttle untuk jalur fallback senyap (hot path).
 *
 * - Log dibatasi satu kali per kunci (bagian + tenant + kelas/baris eksepsi) per TTL.
 * - Jika store cache gagal (mis. CACHE_STORE=database saat DB terputus), tetap mencatat
 *   log dan TIDAK melempar eksepsi baru (agar fallback tidak berubah menjadi HTTP 500).
 * - Konteks bebas PII: tidak pernah memuat $e->getMessage().
 */
final class ThrottledFailureLogger
{
    public const DEFAULT_TTL_SECONDS = 300;

    public static function report(
        string $pesan,
        string $cachePrefix,
        string $bagian,
        \Throwable $e,
        ?int $tenantId = null,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS,
    ): void {
        $cacheKey = $cachePrefix.sha1(implode('|', [
            $bagian,
            $tenantId === null ? 'global' : (string) $tenantId,
            $e::class,
            basename($e->getFile()),
            (string) $e->getLine(),
        ]));

        $cacheExceptionClass = null;

        try {
            $bolehLog = Cache::add($cacheKey, 1, now()->addSeconds($ttlSeconds));
        } catch (\Throwable $cacheException) {
            // Store cache gagal: tetap catat log, jangan lempar eksepsi baru.
            $bolehLog = true;
            $cacheExceptionClass = $cacheException::class;
        }

        if (! $bolehLog) {
            return;
        }

        $konteks = [
            'bagian' => $bagian,
            'exception' => $e::class,
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
            'sqlstate' => $e instanceof QueryException ? ($e->errorInfo[0] ?? null) : null,
            'tenant_id' => $tenantId,
        ];

        if ($cacheExceptionClass !== null) {
            $konteks['cache_exception'] = $cacheExceptionClass;
        }

        Log::warning($pesan, $konteks);
    }
}
