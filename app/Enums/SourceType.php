<?php

namespace App\Enums;

enum SourceType: string
{
    case Broker = 'broker';
    case Exchange = 'exchange';
    case Synthetic = 'synthetic';
}
