<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class LoginRedirectService
{
    /**
     * Resolve the landing route for a given user based on role + optional custom login_redirect.
     */
    public static function getRoute(User $user): string
    {
        $suffix = ! empty($user->login_redirect) ? $user->login_redirect : 'dashboard';

        $prefixedRoute = $user->role.'.'.$suffix;
        if (Route::has($prefixedRoute)) {
            return $prefixedRoute;
        }

        if (Route::has($suffix)) {
            return $suffix;
        }

        if (Route::has($user->role.'.dashboard')) {
            return $user->role.'.dashboard';
        }

        if (Route::has('auth.login')) {
            return 'auth.login';
        }

        return '/';
    }
}
