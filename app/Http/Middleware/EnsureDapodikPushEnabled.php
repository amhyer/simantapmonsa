<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Pengaman sementara: push data ke Dapodik hanya aktif bila DAPODIK_PUSH_ENABLED=true.
 * Saat nonaktif (default), seluruh rute admin/dapodik/push/* dan api/dapodik/sync/export/* dijawab 404.
 */
class EnsureDapodikPushEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless((bool) config('dapodik.push_enabled', false), 404);

        return $next($request);
    }
}
