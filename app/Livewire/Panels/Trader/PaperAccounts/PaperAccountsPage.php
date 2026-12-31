<?php

namespace App\Livewire\Panels\Trader\PaperAccounts;

use App\Livewire\Panels\CorePanelComponent;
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

    public string $starting_balance = '';

    public string $leverage = '';

    public function mount(): void
    {
        $this->starting_balance = (string) (int) config('paper.default_balance', 10000);
        $this->leverage = (string) (int) config('paper.default_leverage', 100);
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
     * @return array{total: int, active: int, archived: int, balance: float, equity: float, max: int}
     */
    #[Computed]
    public function summary(): array
    {
        $accounts = $this->accounts;
        $active = $accounts->where('status', TradingAccount::STATUS_ACTIVE);

        return [
            'total' => $accounts->count(),
            'active' => $active->count(),
            'archived' => $accounts->count() - $active->count(),
            'balance' => (float) $active->sum(fn (TradingAccount $account) => (float) $account->balance),
            'equity' => (float) $active->sum(fn (TradingAccount $account) => (float) $account->equity),
            'max' => (int) config('paper.max_accounts_per_trader', 20),
        ];
    }

    #[On('paper-account-create')]
    public function openCreate(): void
    {
        $this->resetValidation();
        $this->editing = false;
        $this->editingId = null;
        $this->name = '';
        $this->purpose = '';
        $this->starting_balance = (string) (int) config('paper.default_balance', 10000);
        $this->leverage = (string) (int) config('paper.default_leverage', 100);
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
        $this->starting_balance = (string) (float) $account->starting_balance;
        $this->leverage = (string) (int) $account->leverage;
    }

    public function save(): void
    {
        $user = auth()->user();
        $service = app(PaperAccountService::class);

        $data = [
            'name' => trim($this->name),
            'purpose' => trim($this->purpose),
            'starting_balance' => $this->starting_balance,
            'leverage' => $this->leverage,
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

            return "{$account->name} balance reset ho gaya (".$this->money((float) $account->starting_balance).').';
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

    protected function money(float $value): string
    {
        return '$'.number_format($value, 2);
    }

    public function render()
    {
        return view('livewire.panels.trader.paper-accounts.paper-accounts-page', [
            'currency' => (string) config('paper.currency', 'USD'),
            'leveragePresets' => (array) config('paper.leverage_presets', [10, 25, 50, 100, 200, 300, 500]),
            'balancePresets' => (array) config('paper.balance_presets', [1000, 10000, 50000, 100000]),
            'leverageMin' => (int) config('paper.leverage_min', 1),
            'leverageMax' => (int) config('paper.leverage_max', 500),
            'balanceMin' => (float) config('paper.balance_min', 100),
            'balanceMax' => (float) config('paper.balance_max', 10_000_000),
        ]);
    }
}
