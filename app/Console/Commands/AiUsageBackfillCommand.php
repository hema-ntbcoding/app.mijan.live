<?php

namespace App\Console\Commands;

use App\Models\AiMessage;
use App\Services\Ai\AiUsageService;
use Illuminate\Console\Command;

class AiUsageBackfillCommand extends Command
{
    protected $signature = 'ai:usage:backfill';

    protected $description = 'Backfill AI token usage and cost records from existing assistant message metadata';

    public function handle(AiUsageService $usageService): int
    {
        $scanned = 0;
        $recorded = 0;

        AiMessage::query()
            ->where('role', 'assistant')
            ->whereNotNull('metadata')
            ->orderBy('id')
            ->chunkById(200, function ($messages) use ($usageService, &$scanned, &$recorded): void {
                foreach ($messages as $message) {
                    $scanned++;
                    $metadata = is_array($message->metadata) ? $message->metadata : [];
                    $usage = is_array($metadata['usage'] ?? null) ? $metadata['usage'] : [];

                    if ($usage === []) {
                        continue;
                    }

                    if ($usageService->recordForAssistantMessage($message, null, null, false) !== null) {
                        $recorded++;
                    }
                }
            });

        $this->info("AI usage backfill complete: scanned {$scanned} assistant messages, recorded {$recorded} usage rows.");

        return self::SUCCESS;
    }
}
