<?php

namespace App\Services\MarketData\DTO;

use App\Enums\BidAskSource;
use Carbon\CarbonImmutable;

/**
 * Normalised OHLCV candle — bid side is canonical, ask side is optional.
 */
final readonly class CandleData
{
    public function __construct(
        public CarbonImmutable $time,
        public float $open,
        public float $high,
        public float $low,
        public float $close,
        public ?float $askOpen = null,
        public ?float $askHigh = null,
        public ?float $askLow = null,
        public ?float $askClose = null,
        public ?int $spreadPoints = null,
        public ?float $spreadPrice = null,
        public ?int $tickVolume = null,
        public ?float $realVolume = null,
        public ?int $tradesCount = null,
        public BidAskSource $bidAskSource = BidAskSource::None,
        public bool $isFinal = true,
        public array $extra = [],
    ) {}

    public function hasAskSide(): bool
    {
        return $this->askOpen !== null
            && $this->askHigh !== null
            && $this->askLow !== null
            && $this->askClose !== null
            && $this->bidAskSource !== BidAskSource::None;
    }
}
