<?php

namespace App\Http\Controllers\Chart;

use App\Http\Controllers\Controller;
use App\Services\MarketData\FyersConnectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class FyersCallbackController extends Controller
{
    public function callback(Request $request, FyersConnectionService $service): RedirectResponse
    {
        $code = (string) ($request->query('auth_code') ?? $request->query('code') ?? '');
        $state = $request->query('state');

        try {
            if ($code === '') {
                throw new \RuntimeException('Fyers callback did not include an auth_code.');
            }

            $service->connectWithAuthCode($code, is_string($state) ? $state : null);

            return redirect()->route('admin.integrations.fyers')->with('fyers_feedback', 'Fyers connected successfully.');
        } catch (Throwable $e) {
            return redirect()->route('admin.integrations.fyers')->with('fyers_error', $e->getMessage());
        }
    }
}
