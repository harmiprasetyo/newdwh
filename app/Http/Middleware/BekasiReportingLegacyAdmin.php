<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class BekasiReportingLegacyAdmin
{
    public function handle(Request $request, Closure $next)
    {
        // Legacy raw/monitoring endpoints were not designed for facility scoping.
        abort_unless($request->user() && (int) $request->user()->groupid === 1, 403);
        return $next($request);
    }
}
