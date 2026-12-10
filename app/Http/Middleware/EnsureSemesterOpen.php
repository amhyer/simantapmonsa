<?php

namespace App\Http\Middleware;

use App\Services\SemesterGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak mutasi data akademik/rapor bila semester target sudah dikunci.
 * Permintaan baca (GET, HEAD, OPTIONS) selalu lolos agar arsip tetap dapat dilihat/dicetak.
 */
class EnsureSemesterOpen
{
    public function __construct(
        private readonly SemesterGuard $guard,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $tahunAjaran = $request->input('tahun_ajaran');
        $semester = $request->input('semester');
        $semesterId = $request->input('semester_id');

        $this->guard->assertTerbuka(
            is_string($tahunAjaran) ? $tahunAjaran : null,
            is_string($semester) || is_numeric($semester) ? (string) $semester : null,
            is_numeric($semesterId) ? (int) $semesterId : null,
        );

        return $next($request);
    }
}
