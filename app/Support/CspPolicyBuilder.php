<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pembangun dan penjaga penerapan header Content-Security-Policy (baik mode
 * Report-Only maupun Enforce) dari `config/security.php`.
 */
final class CspPolicyBuilder
{
    public static function isEnforcing(): bool
    {
        return trim((string) config('security.content_security_policy', '')) !== ''
            || (bool) config('security.csp.enforce', false);
    }

    /**
     * Tentukan policy enforce yang aktif:
     * 1. Override eksplisit `SECURITY_CSP` (`security.content_security_policy`).
     * 2. Mode opt-in self-hosted `SIMANTAP_CSP_ENFORCE=true` (`security.csp.enforce`).
     */
    public static function resolveEnforcePolicy(): string
    {
        $override = trim((string) config('security.content_security_policy', ''));
        if ($override !== '') {
            return $override;
        }

        if ((bool) config('security.csp.enforce', false)) {
            return self::build();
        }

        return '';
    }

    /**
     * CSP hanya diterapkan pada dokumen HTML. Respons biner/streaming/JSON
     * dan halaman dokumentasi Scramble (saat dev tools aktif) dilewati.
     */
    public static function shouldApply(Request $request, Response $response): bool
    {
        if ((bool) config('scramble.dev_tools.enabled', false) && $request->is('docs/api', 'docs/api/*')) {
            return false;
        }

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/xhtml+xml')) {
            return false;
        }

        return true;
    }

    /**
     * Bangun string header CSP dari `config('security.csp.directives')`.
     */
    public static function build(): string
    {
        $directives = (array) config('security.csp.directives', []);

        // Di lingkungan lokal saat Vite dev server aktif (public/hot ada), izinkan origin Vite.
        if (app()->environment('local') && file_exists(public_path('hot'))) {
            $viteHttp = ['http://localhost:5173', 'http://127.0.0.1:5173'];
            $viteWs = ['ws://localhost:5173', 'ws://127.0.0.1:5173'];

            $directives['script-src'] = array_values(array_unique(array_merge((array) ($directives['script-src'] ?? []), $viteHttp)));
            $directives['style-src'] = array_values(array_unique(array_merge((array) ($directives['style-src'] ?? []), $viteHttp)));
            $directives['connect-src'] = array_values(array_unique(array_merge((array) ($directives['connect-src'] ?? []), $viteHttp, $viteWs)));
        }

        $parts = [];
        foreach ($directives as $name => $sources) {
            $list = array_values(array_filter(array_map('trim', (array) $sources), fn (string $v): bool => $v !== ''));
            if ($list !== []) {
                $parts[] = $name.' '.implode(' ', $list);
            }
        }

        $reportUri = trim((string) config('security.csp.report_uri', '/csp-report'));
        if ($reportUri !== '') {
            $parts[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $parts);
    }
}
