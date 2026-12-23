<?php

namespace App\Enums;

enum SyncType: string
{
    case Backfill = 'backfill';
    case Incremental = 'incremental';
    case Live = 'live';
}
