<?php

namespace App\Services\MarketData;

use App\Models\DataSource;
use App\Services\MarketData\Contracts\MarketDataProvider;
use App\Services\MarketData\Exceptions\ProviderNotConfiguredException;
use Illuminate\Contracts\Container\Container;

/**
 * Resolves the market data provider registered for a data source code.
 */
class MarketDataManager
{
    /** @var array<string, MarketDataProvider> */
    protected array $resolved = [];

    public function __construct(protected Container $app) {}

    public function forSource(DataSource|string $source): MarketDataProvider
    {
        return $this->driver($source instanceof DataSource ? $source->code : $source);
    }

    public function driver(string $code): MarketDataProvider
    {
        $code = strtolower($code);

        if (isset($this->resolved[$code])) {
            return $this->resolved[$code];
        }

        $config = config("market.providers.{$code}");

        if (! is_array($config) || empty($config['driver'])) {
            throw new ProviderNotConfiguredException(
                "Market data provider [{$code}] is not configured yet — add its API credentials to .env and register a driver in config/market.php."
            );
        }

        $class = $config['driver'];

        if (! is_string($class) || ! class_exists($class)) {
            throw new ProviderNotConfiguredException("Market data provider [{$code}] has an invalid driver class.");
        }

        $provider = $this->app->make($class, ['config' => $config]);

        if (! $provider instanceof MarketDataProvider) {
            throw new ProviderNotConfiguredException(
                "Market data provider [{$code}] must implement ".MarketDataProvider::class.'.'
            );
        }

        return $this->resolved[$code] = $provider;
    }

    /**
     * Source codes that currently have a configured driver.
     *
     * @return array<int, string>
     */
    public function available(): array
    {
        return collect(config('market.providers', []))
            ->filter(fn ($config) => is_array($config) && ! empty($config['driver']))
            ->keys()
            ->values()
            ->all();
    }

    public function forget(?string $code = null): void
    {
        if ($code === null) {
            $this->resolved = [];

            return;
        }

        unset($this->resolved[strtolower($code)]);
    }
}
