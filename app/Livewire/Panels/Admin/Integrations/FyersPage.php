<?php

namespace App\Livewire\Panels\Admin\Integrations;

use App\Livewire\Panels\CorePanelComponent;
use App\Services\MarketData\FyersConnectionService;
use App\Services\MarketData\FyersSymbolSyncService;
use Throwable;

class FyersPage extends CorePanelComponent
{
    public string $authCode = '';

    public ?string $loginUrl = null;

    public ?string $feedback = null;

    public ?string $error = null;

    public string $segments = 'NSE_CM';

    public int $limit = 0;

    public ?string $syncSummary = null;

    public function generateLogin(FyersConnectionService $service): void
    {
        $this->resetMessages();

        try {
            $this->loginUrl = $service->authUrl()['url'];
            $this->feedback = 'Login link ready. Open it in your browser, sign in to Fyers, then paste the auth_code (or full redirect URL) below.';
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function connect(FyersConnectionService $service): void
    {
        $this->resetMessages();
        $this->validate(['authCode' => ['required', 'string', 'max:4000']], ['authCode.required' => 'Paste the Fyers auth_code or full redirect URL.']);

        try {
            $result = $service->connectWithAuthCode($this->authCode);
            $this->authCode = '';
            $this->loginUrl = null;
            $this->feedback = 'Fyers connected successfully. Token expires at '.date('d M Y H:i', strtotime($result['expires_at'])).' UTC - reconnect daily after 6:30 AM IST.';
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function disconnect(FyersConnectionService $service): void
    {
        $this->resetMessages();
        $service->disconnect();
        $this->feedback = 'Fyers connection removed.';
    }

    public function syncSymbols(FyersSymbolSyncService $sync): void
    {
        $this->resetMessages();
        $segments = array_values(array_filter(array_map('trim', explode(',', strtoupper($this->segments)))));

        if ($segments === []) {
            $this->error = 'Provide at least one segment, e.g. NSE_CM.';

            return;
        }

        try {
            $results = $sync->sync($segments, max(0, (int) $this->limit));
            $parts = [];

            foreach ($results as $segment => $result) {
                $parts[] = is_array($result)
                    ? "{$segment}: {$result['count']} synced"
                    : "{$segment}: {$result}";
            }

            $this->syncSummary = implode(' · ', $parts);
            $this->feedback = 'Symbol master sync finished.';
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    protected function resetMessages(): void
    {
        $this->feedback = null;
        $this->error = null;
    }

    public function render(FyersConnectionService $service)
    {
        return view('livewire.panels.admin.integrations.fyers-page', [
            'status' => $service->status(),
        ]);
    }
}
