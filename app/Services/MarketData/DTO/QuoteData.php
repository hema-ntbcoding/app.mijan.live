<?php

namespace App\Services\MarketData\DTO;

use Carbon\CarbonImmutable;

/**
 * Latest bid/ask snapshot for a symbol.
 */
final readonly class QuoteData
{
    public function __construct(
        public string $symbol,
        public float $bid,
        public float $ask,
        public CarbonImmutable $time,
        public array $extra = [],
    ) {}

    public function spread(): float
    {
        return round(max(0.0, $this->ask - $this->bid), 10);
    }

    public function mid(): float
    {
        return round(($this->bid + $this->ask) / 2, 10);
    }
}
