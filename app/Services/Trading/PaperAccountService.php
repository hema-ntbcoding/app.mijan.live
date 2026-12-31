<?php

namespace App\Services\Trading;

use App\Models\AccountProviderBinding;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Self-service paper trading accounts. Every account gets a public Mijan number
 * (MJ-XXXXXX) and is bound internally to the simulated provider — provider details
 * never reach trader-facing payloads.
 */
class PaperAccountService
{
    public const PROVIDER_SIMULATED = 'simulated';

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $user, array $data): TradingAccount
    {
        $payload = $this->validatePayload($data, withBalance: true);

        $this->assertActiveCapacity($user);

        return DB::transaction(function () use ($user, $payload) {
            $account = TradingAccount::create([
                'user_id' => $user->id,
                'name' => $payload['name'],
                'purpose' => $payload['purpose'],
                'currency' => (string) config('paper.currency', 'USD'),
                'starting_balance' => $payload['starting_balance'],
                'balance' => $payload['starting_balance'],
                'equity' => $payload['starting_balance'],
                'leverage' => $payload['leverage'],
                'status' => TradingAccount::STATUS_ACTIVE,
            ]);

            AccountProviderBinding::create([
                'trading_account_id' => $account->id,
                'provider' => self::PROVIDER_SIMULATED,
                'provider_meta' => ['engine' => 'mijan-paper'],
            ]);

            return $account->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $user, TradingAccount $account, array $data): TradingAccount
    {
        $this->ensureOwned($user, $account);

        $payload = $this->validatePayload($data, withBalance: false);

        $account->name = $payload['name'];
        $account->purpose = $payload['purpose'];

        // Leverage can only be changed while the account is flat (no open exposure).
        if ($account->isFlat()) {
            $account->leverage = $payload['leverage'];
        }

        $account->save();

        return $account->refresh();
    }

    /**
     * Reset balance/equity back to the starting balance. Only allowed while flat.
     *
     * @throws ValidationException
     */
    public function reset(User $user, TradingAccount $account): TradingAccount
    {
        $this->ensureOwned($user, $account);

        if (! $account->isFlat()) {
            throw ValidationException::withMessages([
                'account' => 'Open positions ya pending orders hone par account reset nahi ho sakta.',
            ]);
        }

        $account->balance = $account->starting_balance;
        $account->equity = $account->starting_balance;
        $account->save();

        return $account->refresh();
    }

    /**
     * Archive an account. Only allowed while flat.
     *
     * @throws ValidationException
     */
    public function archive(User $user, TradingAccount $account): TradingAccount
    {
        $this->ensureOwned($user, $account);

        if (! $account->isFlat()) {
            throw ValidationException::withMessages([
                'account' => 'Open positions ya pending orders hone par account archive nahi ho sakta.',
            ]);
        }

        $account->status = TradingAccount::STATUS_ARCHIVED;
        $account->save();

        return $account->refresh();
    }

    /**
     * Bring an archived account back to active (counts toward the active account cap).
     *
     * @throws ValidationException
     */
    public function restore(User $user, TradingAccount $account): TradingAccount
    {
        $this->ensureOwned($user, $account);

        if (! $account->isArchived()) {
            return $account;
        }

        $this->assertActiveCapacity($user);

        $account->status = TradingAccount::STATUS_ACTIVE;
        $account->save();

        return $account->refresh();
    }

    /**
     * @throws AuthorizationException
     */
    protected function ensureOwned(User $user, TradingAccount $account): void
    {
        if ((int) $account->user_id !== (int) $user->id) {
            throw new AuthorizationException('Ye paper account aapka nahi hai.');
        }
    }

    /**
     * @throws ValidationException
     */
    protected function assertActiveCapacity(User $user): void
    {
        $activeCount = TradingAccount::query()
            ->where('user_id', $user->id)
            ->where('status', TradingAccount::STATUS_ACTIVE)
            ->count();

        $max = (int) config('paper.max_accounts_per_trader', 20);

        if ($activeCount >= $max) {
            throw ValidationException::withMessages([
                'account' => "Maximum {$max} active paper accounts allowed hain. Purana account archive karke naya banao.",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, purpose: ?string, starting_balance: float, leverage: int}
     *
     * @throws ValidationException
     */
    protected function validatePayload(array $data, bool $withBalance): array
    {
        $nameMax = (int) config('paper.name_max', 60);
        $purposeMax = (int) config('paper.purpose_max', 200);
        $leverageMin = (int) config('paper.leverage_min', 1);
        $leverageMax = (int) config('paper.leverage_max', 500);

        $rules = [
            'name' => ['required', 'string', 'max:'.$nameMax],
            'purpose' => ['nullable', 'string', 'max:'.$purposeMax],
            'leverage' => ['required', 'integer', 'min:'.$leverageMin, 'max:'.$leverageMax],
        ];

        if ($withBalance) {
            $balanceMin = (float) config('paper.balance_min', 100);
            $balanceMax = (float) config('paper.balance_max', 10_000_000);

            $rules['starting_balance'] = ['required', 'numeric', 'min:'.$balanceMin, 'max:'.$balanceMax];
        }

        $validator = Validator::make($data, $rules, [
            'name.required' => 'Account ka naam likhna zaroori hai.',
            'name.max' => "Account ka naam {$nameMax} characters se zyada nahi ho sakta.",
            'purpose.max' => "Purpose {$purposeMax} characters se zyada nahi ho sakta.",
            'leverage.min' => 'Leverage kam se kam 1:'.$leverageMin.' hona chahiye.',
            'leverage.max' => 'Leverage maximum 1:'.$leverageMax.' tak allowed hai.',
            'leverage.integer' => 'Leverage ek whole number hona chahiye.',
            'starting_balance.min' => 'Starting balance kam se kam '.number_format((float) config('paper.balance_min', 100)).' hona chahiye.',
            'starting_balance.max' => 'Starting balance maximum '.number_format((float) config('paper.balance_max', 10_000_000)).' tak allowed hai.',
            'starting_balance.numeric' => 'Starting balance ek valid number hona chahiye.',
        ]);

        $validated = $validator->validate();

        return [
            'name' => trim((string) $validated['name']),
            'purpose' => filled($validated['purpose'] ?? null) ? trim((string) $validated['purpose']) : null,
            'starting_balance' => $withBalance ? round((float) $validated['starting_balance'], 2) : 0.0,
            'leverage' => (int) $validated['leverage'],
        ];
    }
}
