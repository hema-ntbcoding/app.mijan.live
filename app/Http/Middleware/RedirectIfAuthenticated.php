<?php

namespace App\Http\Middleware;

use App\Services\Auth\LoginRedirectService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return redirect()->route(LoginRedirectService::getRoute(Auth::user()));
        }

        return $next($request);
    }
}
