<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfLbReportAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('tally')->check()) {
            return redirect()->route('lbreport.workspace');
        }

        return $next($request);
    }
}
