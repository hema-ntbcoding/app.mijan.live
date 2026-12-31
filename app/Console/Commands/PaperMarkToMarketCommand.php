<?php

namespace App\Console\Commands;

use App\Services\Trading\PaperMatchingEngine;
use Illuminate\Console\Command;

class PaperMarkToMarketCommand extends Command
{
    protected $signature = 'paper:mark-to-market';

    protected $description = 'Mark open paper positions to latest quotes, trigger SL/TP and stop-out';

    public function handle(PaperMatchingEngine $engine): int
    {
        $stats = $engine->markAll();

        $this->info(sprintf(
            'Paper mark-to-market: accounts=%d checked=%d closed=%d sl=%d tp=%d stop_out=%d',
            $stats['accounts'],
            $stats['checked'],
            $stats['closed'],
            $stats['sl_triggered'],
            $stats['tp_triggered'],
            $stats['stop_out'],
        ));

        return self::SUCCESS;
    }
}
