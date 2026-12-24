<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\Ai\Exceptions\AiAccessDisabledException;
use App\Services\Ai\Exceptions\AiPromptLimitException;
use Illuminate\Support\Facades\DB;

class AiAccessService
{
    public function isAllowed(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return (bool) User::query()->whereKey($user->getKey())->value('ai_access_enabled');
    }

    public function assertCanUseBot(User $user): void
    {
        if ($this->isAllowed($user)) {
            return;
        }

        throw new AiAccessDisabledException($this->disabledMessage(), 403);
    }

    /**
     * Atomically verify access + remaining quota and consume one prompt.
     */
    public function consumePrompt(User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        DB::transaction(function () use ($user) {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $locked || ! (bool) $locked->ai_access_enabled) {
                throw new AiAccessDisabledException($this->disabledMessage(), 403);
            }

            $limit = max(0, (int) $locked->ai_prompt_limit);
            $used = max(0, (int) $locked->ai_prompts_used);

            if ($used >= $limit) {
                throw new AiPromptLimitException(
                    "Aapki Trader Bot prompt limit poori ho gayi hai ({$used}/{$limit}). Admin se limit badhwane ke liye contact karo.",
                    429,
                );
            }

            $locked->ai_prompts_used = $used + 1;
            $locked->save();

            $user->forceFill([
                'ai_access_enabled' => (bool) $locked->ai_access_enabled,
                'ai_prompt_limit' => $limit,
                'ai_prompts_used' => (int) $locked->ai_prompts_used,
            ]);
            $user->syncOriginalAttributes(['ai_access_enabled', 'ai_prompt_limit', 'ai_prompts_used']);
        });
    }

    public function disabledMessage(): string
    {
        return 'Trader Bot access aapke account ke liye disabled hai. Admin se contact karo.';
    }
}
