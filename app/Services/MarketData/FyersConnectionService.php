<?php

namespace App\Services\MarketData;

use App\Models\MarketConnection;
use App\Services\MarketData\Exceptions\MarketDataRequestException;
use App\Services\MarketData\Exceptions\ProviderNotConfiguredException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared admin Fyers OAuth connection (single data-only account for the platform).
 * Tokens are stored encrypted in market_connections and expire daily at 6:30 AM IST.
 */
class FyersConnectionService
{
    public const PROVIDER = 'fyers';

    public function config(): array
    {
        return (array) config('market.providers.fyers', []);
    }

    public function configured(): bool
    {
        $config = $this->config();

        return ! empty($config['client_id']) && ! empty($config['secret_key']) && ! empty($config['redirect_uri']);
    }

    public function connection(): ?MarketConnection
    {
        return MarketConnection::query()->where('provider', self::PROVIDER)->first();
    }

    public function accessToken(): string
    {
        if (! $this->configured()) {
            throw new ProviderNotConfiguredException('Fyers credentials are missing. Add FYERS_CLIENT_ID, FYERS_SECRET_KEY and FYERS_REDIRECT_URI to .env.');
        }

        $connection = $this->connection();

        if (! $connection || empty($connection->access_token)) {
            throw new ProviderNotConfiguredException('Fyers is not connected. Open Admin -> Fyers Integration and connect your account.');
        }

        if ($connection->token_expires_at && $connection->token_expires_at->isPast()) {
            throw new ProviderNotConfiguredException('Fyers access token expired (daily 6:30 AM IST). Reconnect Fyers from Admin -> Fyers Integration.');
        }

        return (string) $connection->access_token;
    }

    /**
     * Build the FYERS login URL and remember the random state for CSRF validation.
     *
     * @return array{url: string, state: string}
     */
    public function authUrl(): array
    {
        if (! $this->configured()) {
            throw new ProviderNotConfiguredException('Fyers credentials are missing in .env.');
        }

        $config = $this->config();
        $state = bin2hex(random_bytes(16));

        Cache::put($this->stateCacheKey($state), true, now()->addMinutes(30));

        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'state' => $state,
        ]);

        return [
            'url' => rtrim((string) ($config['base_url'] ?? 'https://api-t1.fyers.in'), '/').'/api/v3/generate-authcode?'.$query,
            'state' => $state,
        ];
    }

    public function verifyState(?string $state): bool
    {
        if (! $state) {
            return false;
        }

        $key = $this->stateCacheKey($state);
        $valid = Cache::pull($key) === true;

        return $valid;
    }

    /**
     * Exchange an auth code (or a pasted full redirect URL) for an access token and store it encrypted.
     *
     * @return array<string, mixed>
     */
    public function connectWithAuthCode(string $input, ?string $state = null): array
    {
        if (! $this->configured()) {
            throw new ProviderNotConfiguredException('Fyers credentials are missing in .env.');
        }

        [$code, $parsedState] = $this->extractCodeAndState($input);
        $state ??= $parsedState;

        if ($code === '') {
            throw new MarketDataRequestException('Paste a valid Fyers auth code or the full redirect URL.');
        }

        if ($state && ! $this->verifyState($state)) {
            throw new MarketDataRequestException('Fyers state verification failed or expired. Generate a fresh login link and try again.');
        }

        $config = $this->config();
        $baseUrl = rtrim((string) ($config['base_url'] ?? 'https://api-t1.fyers.in'), '/');
        $appIdHash = hash('sha256', trim((string) $config['client_id']).':'.trim((string) $config['secret_key']));

        try {
            $response = Http::baseUrl($baseUrl)
                ->acceptJson()
                ->timeout((int) ($config['timeout'] ?? 15))
                ->retry((int) ($config['retries'] ?? 2), 150, throw: false)
                ->post('/api/v3/validate-authcode', [
                    'grant_type' => 'authorization_code',
                    'appIdHash' => $appIdHash,
                    'code' => $code,
                ]);
        } catch (Throwable $e) {
            throw new MarketDataRequestException('Fyers token request failed: '.$e->getMessage(), previous: $e);
        }

        $payload = $response->json();

        if (is_array($payload) && ($payload['s'] ?? null) === 'error') {
            throw new MarketDataRequestException('Fyers auth error: '.($payload['message'] ?? 'invalid response'));
        }

        if ($response->failed() || ! is_array($payload) || empty($payload['access_token'])) {
            $message = is_array($payload) ? ($payload['message'] ?? $response->body()) : $response->body();

            throw new MarketDataRequestException('Fyers token exchange failed: '.$message);
        }

        $expiresAt = $this->nextExpiry();
        $connection = MarketConnection::updateOrCreate(
            ['provider' => self::PROVIDER],
            [
                'access_token' => $payload['access_token'],
                'refresh_token' => $payload['refresh_token'] ?? null,
                'token_expires_at' => $expiresAt,
                'connected_at' => now(),
                'last_error' => null,
                'last_error_at' => null,
                'meta' => [
                    'account' => $payload['account_id'] ?? null,
                    'scope' => $payload['scope'] ?? null,
                ],
            ]
        );

        return [
            'connected' => true,
            'code' => (int) ($payload['code'] ?? 200),
            'expires_at' => $expiresAt->toIso8601String(),
            'connection' => $connection,
        ];
    }

    public function disconnect(): void
    {
        MarketConnection::query()->where('provider', self::PROVIDER)->delete();
    }

    public function recordError(string $message): void
    {
        $connection = $this->connection();

        if ($connection) {
            $connection->update([
                'last_error' => $message,
                'last_error_at' => now(),
            ]);
        }
    }

    /**
     * Clear a previous API error once Fyers answers successfully again, so stale
     * rate-limit messages never linger next to the current token state.
     */
    public function recordSuccess(): void
    {
        $connection = $this->connection();

        if ($connection && ($connection->last_error !== null || $connection->last_error_at !== null)) {
            $connection->update([
                'last_error' => null,
                'last_error_at' => null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $connection = $this->connection();
        $config = $this->config();

        return [
            'configured' => $this->configured(),
            'client_id' => $this->mask((string) ($config['client_id'] ?? '')),
            'redirect_uri' => $config['redirect_uri'] ?? null,
            'connected' => (bool) ($connection && ! empty($connection->access_token)),
            'expired' => (bool) ($connection?->token_expires_at && $connection->token_expires_at->isPast()),
            'expires_at' => $connection?->token_expires_at?->toIso8601String(),
            'connected_at' => $connection?->connected_at?->toIso8601String(),
            'last_error' => $connection?->last_error,
            'last_error_at' => $connection?->last_error_at?->toIso8601String(),
        ];
    }

    protected function nextExpiry(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Kolkata');
        $expiry = $now->setTime(6, 30, 0);

        if ($now->greaterThanOrEqualTo($expiry)) {
            $expiry = $expiry->addDay();
        }

        return $expiry->utc();
    }

    protected function stateCacheKey(string $state): string
    {
        return 'fyers:oauth:state:'.hash('sha256', $state);
    }

    protected function mask(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (strlen($value) <= 6) {
            return str_repeat('*', strlen($value));
        }

        return substr($value, 0, 4).str_repeat('*', max(3, strlen($value) - 8)).substr($value, -4);
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    protected function extractCodeAndState(string $input): array
    {
        $input = trim($input);

        if ($input === '') {
            return ['', null];
        }

        if (str_starts_with($input, 'http://') || str_starts_with($input, 'https://')) {
            $query = parse_url($input, PHP_URL_QUERY);
            $fragment = parse_url($input, PHP_URL_FRAGMENT);

            foreach ([$query, $fragment] as $raw) {
                if (! is_string($raw) || $raw === '') {
                    continue;
                }

                parse_str($raw, $params);

                if (! empty($params['auth_code'])) {
                    return [urldecode((string) $params['auth_code']), isset($params['state']) ? (string) $params['state'] : null];
                }

                if (! empty($params['code'])) {
                    return [urldecode((string) $params['code']), isset($params['state']) ? (string) $params['state'] : null];
                }
            }
        }

        if (preg_match('/auth_code=([^&\s]+)/', $input, $matches)) {
            return [urldecode($matches[1]), null];
        }

        return [$input, null];
    }
}
