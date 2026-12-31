<?php

namespace App\Livewire\Panels\Trader\PaperAccounts;

use App\Enums\MarketType;
use App\Livewire\Panels\CorePanelComponent;
use App\Models\DataSource;
use App\Models\Symbol;
use App\Models\TradingAccount;
use App\Services\Trading\PaperAccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;

class PaperAccountsPage extends CorePanelComponent
{
    public bool $editing = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $purpose = '';

    public string $currency = 'USD';

    public string $starting_balance = '';

    public string $leverage = '';

    /** @var array<int, string> USD accounts: selected symbol codes */
    public array $selectedSymbols = [];

    /** @var array<int, string> INR (Fyers) accounts: selected market segments */
    public array $selectedMarkets = [];

    public function mount(): void
    {
        $this->starting_balance = (string) (int) config('paper.default_balance', 10000);
        $this->leverage = (string) (int) config('paper.default_leverage', 100);
        $this->currency = (string) config('paper.default_currency', 'USD');
    }

    /**
     * @return Collection<int, TradingAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return TradingAccount::query()
            ->where('user_id', auth()->id())
            ->orderByRaw("CASE WHEN status = 'archived' THEN 1 ELSE 0 END")
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array{total: int, active: int, archived: int, balance: array<string, float>, equity: array<string, float>, max: int}
     */
    #[Computed]
    public function summary(): array
    {
        $accounts = $this->accounts;
        $active = $accounts->where('status', TradingAccount::STATUS_ACTIVE);

        $balance = ['USD' => 0.0, 'INR' => 0.0];
        $equity = ['USD' => 0.0, 'INR' => 0.0];

        foreach ($active as $account) {
            $key = $account->isInr() ? 'INR' : 'USD';
            $balance[$key] += (float) $account->balance;
            $equity[$key] += (float) $account->equity;
        }

        return [
            'total' => $accounts->count(),
            'active' => $active->count(),
            'archived' => $accounts->count() - $active->count(),
            'balance' => $balance,
            'equity' => $equity,
            'max' => (int) config('paper.max_accounts_per_trader', 20),
        ];
    }

    /**
     * USD symbol universe (Exness + Binance feeds) selectable per account.
     *
     * @return Collection<int, array{code: string, name: string, market: string, market_label: string}>
     */
    #[Computed]
    public function usdSymbols(): Collection
    {
        $sourceIds = DataSource::query()
            ->whereIn('code', (array) config('paper.usd_symbol_sources', ['exness', 'binance']))
            ->pluck('id');

        return Symbol::query()
            ->where('is_active', true)
            ->whereIn('data_source_id', $sourceIds)
            ->orderBy('market_type')
            ->orderBy('code')
            ->get()
            ->map(fn (Symbol $symbol) => [
                'code' => $symbol->code,
                'name' => (string) $symbol->name,
                'market' => $symbol->market_type instanceof MarketType ? $symbol->market_type->value : (string) $symbol->market_type,
                'market_label' => $symbol->market_type instanceof MarketType ? $symbol->market_type->label() : ucfirst((string) $symbol->market_type),
            ])
            ->values();
    }

    /**
     * Fyers segments selectable for INR accounts ('all' = every Fyers market).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function fyersMarketOptions(): array
    {
        $labels = ['all' => 'All markets'] + MarketType::labels();
        $options = [];

        foreach ((array) config('paper.fyers_markets', []) as $market) {
            $options[(string) $market] = $labels[$market] ?? ucfirst((string) $market);
        }

        return $options;
    }

    #[On('paper-account-create')]
    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editing = false;
        $this->editingId = null;
        $this->name = '';
        $this->purpose = '';
        $this->currency = (string) config('paper.default_currency', 'USD');
        $this->starting_balance = (string) (int) config('paper.default_balance', 10000);
        $this->leverage = (string) (int) config('paper.default_leverage', 100);
        $this->selectedSymbols = [];
        $this->selectedMarkets = [];
    }

    #[On('paper-account-edit')]
    public function openEdit(int $id): void
    {
        $account = $this->findOwned($id);

        if (! $account) {
            $this->dispatch('notify-toast', title: 'Not found', message: 'Paper account mila nahi.', type: 'danger');

            return;
        }

        $this->resetValidation();
        $this->editing = true;
        $this->editingId = $account->id;
        $this->name = (string) $account->name;
        $this->purpose = (string) ($account->purpose ?? '');
        $this->currency = (string) $account->currency;
        $this->starting_balance = (string) (float) $account->starting_balance;
        $this->leverage = (string) (int) $account->leverage;
        $this->selectedSymbols = array_values($account->allowed_symbols ?: []);
        $this->selectedMarkets = array_values($account->allowed_markets ?: []);
    }

    /**
     * Switching currency changes the venue: USD = global Exness/Binance, INR = Fyers (1x fixed).
     */
    public function updatedCurrency(string $value): void
    {
        $this->resetValidation();
        $this->selectedSymbols = [];
        $this->selectedMarkets = [];
        $this->leverage = $value === TradingAccount::CURRENCY_INR
            ? (string) (int) config('paper.fyers_leverage', 1)
            : (string) (int) config('paper.default_leverage', 100);
    }

    public function toggleSymbol(string $code): void
    {
        $this->resetValidation('allowed_symbols');

        $this->selectedSymbols = in_array($code, $this->selectedSymbols, true)
            ? array_values(array_diff($this->selectedSymbols, [$code]))
            : [...$this->selectedSymbols, $code];
    }

    public function selectAllSymbols(): void
    {
        $this->resetValidation('allowed_symbols');

        $this->selectedSymbols = $this->usdSymbols->pluck('code')->all();
    }

    public function clearSymbols(): void
    {
        $this->selectedSymbols = [];
    }

    public function toggleMarket(string $market): void
    {
        $this->resetValidation('allowed_markets');

        if ($market === 'all') {
            $this->selectedMarkets = in_array('all', $this->selectedMarkets, true) ? [] : ['all'];

            return;
        }

        $markets = array_values(array_diff($this->selectedMarkets, ['all']));

        $this->selectedMarkets = in_array($market, $markets, true)
            ? array_values(array_diff($markets, [$market]))
            : [...$markets, $market];
    }

    public function save(): void
    {
        $user = auth()->user();
        $service = app(PaperAccountService::class);
        $currency = $this->currency === TradingAccount::CURRENCY_INR ? 'INR' : 'USD';

        $data = [
            'name' => trim($this->name),
            'purpose' => trim($this->purpose),
            'currency' => $currency,
            'starting_balance' => $this->starting_balance,
            'leverage' => $currency === 'INR' ? (string) (int) config('paper.fyers_leverage', 1) : $this->leverage,
            'allowed_symbols' => $currency === 'USD' ? array_values($this->selectedSymbols) : [],
            'allowed_markets' => $currency === 'INR' ? array_values($this->selectedMarkets) : [],
        ];

        try {
            if ($this->editing && $this->editingId) {
                $account = $this->findOwned($this->editingId);

                if (! $account) {
                    $this->dispatch('notify-toast', title: 'Not found', message: 'Paper account mila nahi.', type: 'danger');

                    return;
                }

                $account = $service->update($user, $account, $data);
                $message = "{$account->name} ({$account->account_no}) update ho gaya.";
            } else {
                $account = $service->create($user, $data);
                $message = "Paper account {$account->account_no} ban gaya.";
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'Ye paper account aapka nahi hai.', type: 'danger');

            return;
        }

        $this->js("\$store.popup.close('paper-account-form')");
        $this->resetValidation();
        $this->editing = false;
        $this->editingId = null;

        unset($this->accounts, $this->summary);

        $this->dispatch('notify-toast', title: 'Paper account', message: $message, type: 'success');
    }

    public function resetAccount(int $id): void
    {
        $this->runAccountAction($id, function (PaperAccountService $service, TradingAccount $account) {
            $service->reset(auth()->user(), $account);

            return "{$account->name} balance reset ho gaya (".$account->currencySymbol().number_format((float) $account->starting_balance, 2).').';
        }, 'Account reset');
    }

    public function archiveAccount(int $id): void
    {
        $this->runAccountAction($id, function (PaperAccountService $service, TradingAccount $account) {
            $service->archive(auth()->user(), $account);

            return "{$account->name} archive ho gaya.";
        }, 'Account archived');
    }

    public function restoreAccount(int $id): void
    {
        $this->runAccountAction($id, function (PaperAccountService $service, TradingAccount $account) {
            $service->restore(auth()->user(), $account);

            return "{$account->name} wapas active ho gaya.";
        }, 'Account restored');
    }

    protected function runAccountAction(int $id, callable $callback, string $title): void
    {
        $account = $this->findOwned($id);

        if (! $account) {
            $this->dispatch('notify-toast', title: 'Not found', message: 'Paper account mila nahi.', type: 'danger');

            return;
        }

        try {
            $message = $callback(app(PaperAccountService::class), $account);
        } catch (ValidationException $e) {
            $this->dispatch('notify-toast', title: 'Not allowed', message: collect($e->errors())->flatten()->first() ?: 'Action allowed nahi hai.', type: 'danger');

            return;
        } catch (AuthorizationException) {
            $this->dispatch('notify-toast', title: 'Denied', message: 'Ye paper account aapka nahi hai.', type: 'danger');

            return;
        }

        unset($this->accounts, $this->summary);

        $this->dispatch('notify-toast', title: $title, message: $message, type: 'success');
    }

    protected function findOwned(int $id): ?TradingAccount
    {
        return TradingAccount::query()
            ->where('user_id', auth()->id())
            ->find($id);
    }

    public function render()
    {
        return view('livewire.panels.trader.paper-accounts.paper-accounts-page', [
            'currencySymbols' => (array) config('paper.currency_symbols', ['USD' => '$', 'INR' => '₹']),
            'currencies' => (array) config('paper.currencies', ['USD', 'INR']),
            'leveragePresets' => (array) config('paper.leverage_presets', [10, 20, 30, 50, 100, 200, 500, 2000]),
            'balancePresets' => (array) config('paper.balance_presets', [100, 200, 500, 1000, 5000, 10000, 50000, 100000]),
            'leverageMin' => (int) config('paper.leverage_min', 1),
            'leverageMax' => (int) config('paper.leverage_max', 2000),
            'balanceMin' => (float) config('paper.balance_min', 10),
            'balanceMax' => (float) config('paper.balance_max', 10_000_000),
            'fyersLeverage' => (int) config('paper.fyers_leverage', 1),
        ]);
    }
}
