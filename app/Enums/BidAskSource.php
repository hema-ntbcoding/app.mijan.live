<?php

namespace App\Enums;

/**
 * How the ask-side candle was obtained.
 */
enum BidAskSource: string
{
    // Bid and ask both came from the source (tick/quote stream).
    case Exact = 'exact';

    // Ask was calculated from bid + spread (single spread value per candle).
    case Derived = 'derived';

    // Source provides bid candles only; no ask side available.
    case None = 'none';
}
