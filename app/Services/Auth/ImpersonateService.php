<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ImpersonateService
{
    /**
     * Start impersonating a target user (policy-checked).
     */
    public function start(User $user, Request $request): RedirectResponse
    {
        /** @var User|null $currentUser */
        $currentUser = Auth::user();

        if (! $currentUser) {
            abort(403, 'Unauthorized action.');
        }

        // No chained impersonation — leave current session first
        if ($request->session()->has('impersonated_by')) {
            return back()->with('error', 'Leave the current impersonation session before starting another.');
        }

        if ($currentUser->id === $user->id) {
            return back()->with('error', 'You cannot impersonate your own account.');
        }

        if (! Gate::forUser($currentUser)->allows('impersonate', $user)) {
            abort(403, 'You are not allowed to impersonate this account.');
        }

        $request->session()->put('impersonated_by', $currentUser->id);
        $request->session()->put('impersonated_by_name', $currentUser->full_name);

        Log::warning('auth:impersonation-started', [
            'impersonator_id' => $currentUser->id,
            'impersonator_role' => $currentUser->role,
            'target_user_id' => $user->id,
            'target_role' => $user->role,
            'ip' => $request->ip(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route(LoginRedirectService::getRoute($user));
    }

    /**
     * Revert back to the original admin/sadmin session.
     */
    public function leave(Request $request): RedirectResponse
    {
        if (! $request->session()->has('impersonated_by')) {
            return redirect()->route('auth.login');
        }

        $originalAdminId = $request->session()->pull('impersonated_by');
        $request->session()->forget('impersonated_by_name');

        /** @var User|null $originalAdmin */
        $originalAdmin = User::find($originalAdminId);

        if (! $originalAdmin || $originalAdmin->trashed() || $originalAdmin->status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('auth.login');
        }

        Auth::login($originalAdmin);
        $request->session()->regenerate();

        Log::info('auth:impersonation-ended', [
            'admin_id' => $originalAdmin->id,
            'ip' => $request->ip(),
        ]);

        return redirect()->route(LoginRedirectService::getRoute($originalAdmin));
    }
}
