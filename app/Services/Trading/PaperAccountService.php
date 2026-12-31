<?php

namespace App\Services\Trading;

use App\Models\AccountProviderBinding;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
        $currency = $this->resolveCurrency($data['currency'] ?? config('paper.default_currency', 'USD'));
        $payload = $this->validatePayload($data, $currency, withBalance: true);

        $this->assertActiveCapacity($user);

        return DB::transaction(function () use ($user, $payload) {
            $account = TradingAccount::create([
                'user_id' => $user->id,
                'name' => $payload['name'],
                'purpose' => $payload['purpose'],
                'currency' => $payload['currency'],
                'starting_balance' => $payload['starting_balance'],
                'balance' => $payload['starting_balance'],
                'equity' => $payload['starting_balance'],
                'leverage' => $payload['leverage'],
                'allowed_symbols' => $payload['allowed_symbols'],
                'allowed_markets' => $payload['allowed_markets'],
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

        // Currency (and its venue: USD = global feed, INR = Fyers) is fixed after creation.
        $data['currency'] = $account->currency;

        $payload = $this->validatePayload($data, (string) $account->currency, withBalance: false);

        $account->name = $payload['name'];
        $account->purpose = $payload['purpose'];
        $account->allowed_symbols = $payload['allowed_symbols'];
        $account->allowed_markets = $payload['allowed_markets'];

        // Leverage can only be changed while the account is flat (no open exposure).
        if ($account->isFlat()) {
            $account->leverage = $payload['leverage'];
        }

        $account->save();

        return $account->refresh();
    }

    /**
     * Active USD symbol universe (Exness + Binance feeds).
     *
     * @return array<int, string>
     */
    public function usdSymbolCodes(): array
    {
        $sourceIds = DataSource::query()
            ->whereIn('code', (array) config('paper.usd_symbol_sources', ['exness', 'binance']))
            ->pluck('id');

        return Symbol::query()
            ->where('is_active', true)
            ->whereIn('data_source_id', $sourceIds)
            ->orderBy('code')
            ->pluck('code')
            ->all();
    }

    /**
     * @throws ValidationException
     */
    protected function resolveCurrency(mixed $value): string
    {
        $currency = strtoupper(trim((string) $value));

        if (! in_array($currency, (array) config('paper.currencies', ['USD', 'INR']), true)) {
            throw ValidationException::withMessages([
                'currency' => 'Account currency USD ya INR honi chahiye.',
            ]);
        }

        return $currency;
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
     * @return array{name: string, purpose: ?string, currency: string, starting_balance: float, leverage: int, allowed_symbols: array<int, string>, allowed_markets: array<int, string>}
     *
     * @throws ValidationException
     */
    protected function validatePayload(array $data, string $currency, bool $withBalance): array
    {
        $nameMax = (int) config('paper.name_max', 60);
        $purposeMax = (int) config('paper.purpose_max', 200);
        $leverageMin = (int) config('paper.leverage_min', 1);
        $leverageMax = (int) config('paper.leverage_max', 2000);
        $balanceMin = (float) config('paper.balance_min', 10);
        $balanceMax = (float) config('paper.balance_max', 10_000_000);
        $fyersMarkets = (array) config('paper.fyers_markets', ['all', 'equity', 'futures', 'options', 'index', 'commodity', 'currency']);
        $isInr = $currency === TradingAccount::CURRENCY_INR;

        $rules = [
            'name' => ['required', 'string', 'max:'.$nameMax],
            'purpose' => ['nullable', 'string', 'max:'.$purposeMax],
        ];

        if ($withBalance) {
            $rules['starting_balance'] = ['required', 'numeric', 'min:'.$balanceMin, 'max:'.$balanceMax];
        }

        if ($isInr) {
            // Fyers accounts are always 1x — per-chart leverage is decided at position sizing time.
            $rules['allowed_markets'] = ['required', 'array', 'min:1'];
            $rules['allowed_markets.*'] = [Rule::in($fyersMarkets)];
        } else {
            $rules['leverage'] = ['required', 'integer', 'min:'.$leverageMin, 'max:'.$leverageMax];
            $rules['allowed_symbols'] = ['required', 'array', 'min:1'];
            $rules['allowed_symbols.*'] = [Rule::in($this->usdSymbolCodes())];
        }

        $messages = [
            'name.required' => 'Account ka naam likhna zaroori hai.',
            'name.max' => "Account ka naam {$nameMax} characters se zyada nahi ho sakta.",
            'purpose.max' => "Purpose {$purposeMax} characters se zyada nahi ho sakta.",
            'leverage.required' => 'Leverage select karo.',
            'leverage.min' => 'Leverage kam se kam 1:'.$leverageMin.' hona chahiye.',
            'leverage.max' => 'Leverage maximum 1:'.number_format($leverageMax).' tak allowed hai.',
            'leverage.integer' => 'Leverage ek whole number hona chahiye.',
            'starting_balance.required' => 'Starting balance likhna zaroori hai.',
            'starting_balance.min' => 'Starting balance kam se kam '.number_format($balanceMin).' hona chahiye.',
            'starting_balance.max' => 'Starting balance maximum '.number_format($balanceMax).' tak allowed hai.',
            'starting_balance.numeric' => 'Starting balance ek valid number hona chahiye.',
            'allowed_symbols.required' => 'Kam se kam ek instrument select karo jispe ye account trade karega.',
            'allowed_symbols.min' => 'Kam se kam ek instrument select karo jispe ye account trade karega.',
            'allowed_symbols.array' => 'Instruments valid nahi hain.',
            'allowed_symbols.*.in' => 'Selected instrument is account ke liye available nahi hai.',
            'allowed_markets.required' => 'Kam se kam ek Fyers segment select karo.',
            'allowed_markets.min' => 'Kam se kam ek Fyers segment select karo.',
            'allowed_markets.array' => 'Fyers segments valid nahi hain.',
            'allowed_markets.*.in' => 'Selected Fyers segment valid nahi hai.',
        ];

        $validated = Validator::make($data, $rules, $messages)->validate();

        $allowedSymbols = [];

        if (! $isInr) {
            $allowedSymbols = array_values(array_unique(array_map('strval', (array) ($validated['allowed_symbols'] ?? []))));
        }

        $allowedMarkets = [];

        if ($isInr) {
            $markets = array_values(array_unique(array_map('strval', (array) ($validated['allowed_markets'] ?? []))));
            // "All markets" is exclusive.
            $allowedMarkets = in_array('all', $markets, true) ? ['all'] : $markets;
        }

        return [
            'name' => trim((string) $validated['name']),
            'purpose' => filled($validated['purpose'] ?? null) ? trim((string) $validated['purpose']) : null,
            'currency' => $currency,
            'starting_balance' => $withBalance ? round((float) $validated['starting_balance'], 2) : 0.0,
            'leverage' => $isInr ? (int) config('paper.fyers_leverage', 1) : (int) $validated['leverage'],
            'allowed_symbols' => $allowedSymbols,
            'allowed_markets' => $allowedMarkets,
        ];
    }
}
