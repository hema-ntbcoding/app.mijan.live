<?php

namespace App\Http\Middleware;

use App\Services\Auth\LoginRedirectService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('auth.login');
        }

        // Super Admin impersonation bypass
        $isImpersonating = $request->session()->has('impersonated_by');

        if (! $isImpersonating && ($user->status !== 'active' || ! $user->hasPermission('can_login'))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login')->withErrors([
                'identity' => 'Your account is inactive or access is disabled.',
            ]);
        }

        if (! empty($roles) && ! in_array($user->role, $roles, true)) {
            $targetRoute = LoginRedirectService::getRoute($user);

            // Infinite loop prevention: if current route is already the target
            if ($request->routeIs($targetRoute)) {
                return $next($request);
            }

            return redirect()->route($targetRoute);
        }

        return $next($request);
    }
}
