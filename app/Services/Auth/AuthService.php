<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthService
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    /**
     * Authenticate with flexible identity (email or username) + password.
     *
     * @throws ValidationException
     */
    public function authenticate(array $credentials): User
    {
        $identity = strtolower(trim((string) ($credentials['identity'] ?? '')));
        $throttleKey = $this->resolveThrottleKey($identity);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->logSecurityEvent('rate-limited', $identity);

            throw ValidationException::withMessages([
                'identity' => "Too many login attempts. Try again in {$seconds} second(s).",
            ]);
        }

        $user = $this->resolveUser($identity, $credentials);

        if (! $user || ! Hash::check((string) ($credentials['password'] ?? ''), $user->password)) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            $this->logSecurityEvent('invalid-credentials', $identity);

            throw ValidationException::withMessages([
                'identity' => 'Invalid email/username or password.',
            ]);
        }

        if ($user->status !== 'active') {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            $this->logSecurityEvent('inactive-account', $identity, ['user_id' => $user->id]);

            throw ValidationException::withMessages([
                'identity' => $user->status_reason ?: 'Your account is currently inactive or suspended.',
            ]);
        }

        if (! $user->hasPermission('can_login')) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            $this->logSecurityEvent('login-permission-denied', $identity, ['user_id' => $user->id]);

            throw ValidationException::withMessages([
                'identity' => 'Your login access has been revoked by administration.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        $remember = (bool) ($credentials['remember'] ?? false);
        Auth::login($user, $remember);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->logSecurityEvent('success', $identity, ['user_id' => $user->id]);

        return $user;
    }

    public function resolveUser(string $identity, array $credentials = []): ?User
    {
        // Mobile lookup (optional)
        if (! empty($credentials['country_code']) && ! empty($credentials['mobile'])) {
            $digits = preg_replace('/\D+/', '', (string) $credentials['mobile']);

            return User::query()
                ->where('country_code', trim((string) $credentials['country_code']))
                ->where('mobile', $digits)
                ->first();
        }

        if ($identity === '') {
            return null;
        }

        if (filter_var($identity, FILTER_VALIDATE_EMAIL)) {
            return User::query()->where('email', $identity)->first();
        }

        return User::query()->where('username', $identity)->first();
    }

    private function resolveThrottleKey(string $identity): string
    {
        return 'auth-login:'.sha1(request()->ip().'|'.strtolower(trim($identity)));
    }

    private function logSecurityEvent(string $event, string $identity, array $extra = []): void
    {
        Log::warning("auth-login:{$event}", array_merge([
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'identity' => $identity !== '' ? $identity : 'unknown',
        ], $extra));
    }
}
