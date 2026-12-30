<?php

namespace App\Http\Middleware;

use App\Support\CspPolicyBuilder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memasang header Content-Security-Policy-Report-Only pada respons HTML web
 * saat `config('security.csp.enabled')` aktif dan mode enforce tidak aktif.
 */
class CspReportOnlyHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! config('security.csp.enabled', false) || CspPolicyBuilder::isEnforcing()) {
            return $response;
        }

        if (! CspPolicyBuilder::shouldApply($request, $response)) {
            return $response;
        }

        $policy = CspPolicyBuilder::build();
        if ($policy !== '') {
            $response->headers->set('Content-Security-Policy-Report-Only', $policy);
        }

        return $response;
    }
}
