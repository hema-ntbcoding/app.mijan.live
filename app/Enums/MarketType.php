<?php

namespace App\Enums;

enum MarketType: string
{
    case Forex = 'forex';
    case Metal = 'metal';
    case Crypto = 'crypto';
    case Index = 'index';
    case Synthetic = 'synthetic';
}
