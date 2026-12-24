<?php

namespace App\Console\Commands;

use App\Services\MarketData\FyersSymbolSyncService;
use Illuminate\Console\Command;

class MarketFyersSyncSymbolsCommand extends Command
{
    protected $signature = 'market:fyers:sync-symbols
        {--segments=NSE_CM : Comma separated Fyers symbol master segments (NSE_CM,NSE_FO,NSE_CD,BSE_CM,MCX_COM)}
        {--limit=0 : Maximum symbols per segment (0 = all active symbols)}';

    protected $description = 'Sync Fyers public symbol master JSON files into the local symbols catalog';

    public function handle(FyersSymbolSyncService $service): int
    {
        // NSE_FO symbol master is very large (~100MB JSON) — keep enough headroom for decode + upsert rows.
        @ini_set('memory_limit', '1024M');

        $segments = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('segments')))));
        $limit = max(0, (int) $this->option('limit'));

        if ($segments === []) {
            $this->error('Provide at least one segment, e.g. --segments=NSE_CM');

            return self::FAILURE;
        }

        $this->line('Syncing Fyers symbols: '.implode(', ', $segments).($limit > 0 ? " (limit {$limit}/segment)" : ''));

        $results = $service->sync($segments, $limit, function (string $segment, string $stage, mixed $detail = null) {
            if ($stage === 'start') {
                $this->line("  {$segment}: downloading symbol master...");
            } elseif ($stage === 'done') {
                $this->info("  {$segment}: {$detail} symbols synced");
            } else {
                $this->warn("  {$segment}: {$detail}");
            }
        });

        $failed = false;

        foreach ($results as $segment => $result) {
            if (is_array($result)) {
                $this->line("{$segment}: {$result['count']} synced, {$result['skipped']} skipped");
            } else {
                $failed = true;
                $this->error("{$segment}: {$result}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
