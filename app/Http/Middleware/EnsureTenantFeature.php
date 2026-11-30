<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menegakkan izin modul per sekolah (Feature Flags dari Super Admin):
 * erapor, cbt, ai, presensi.
 */
class EnsureTenantFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (auth()->check() && auth()->user()->peran === 'super_admin') {
            return $next($request);
        }

        if (! tenantFeatureEnabled($feature)) {
            $label = match ($feature) {
                'erapor' => 'e-Rapor & Transkrip',
                'cbt' => 'CBT, Tryout & TKA',
                'ai' => 'AI Pembelajaran (Gemini)',
                'presensi' => 'Presensi QR & Mesin',
                default => strtoupper($feature),
            };

            $message = "Modul layanan '{$label}' sedang dinonaktifkan pada paket sekolah Anda. Silakan hubungi Pengelola Platform (Super Admin).";

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
