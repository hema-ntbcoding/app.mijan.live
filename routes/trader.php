<?php

use App\Http\Controllers\Trading\PaperTradingController;
use App\Livewire\Common\Chart\ChartPage;
use App\Livewire\Panels\Trader\Dashboard\DashboardPage;
use App\Livewire\Panels\Trader\PaperAccounts\PaperAccountsPage;
use Illuminate\Support\Facades\Route;

Route::prefix('trader')->name('trader.')->middleware(['auth', 'role:trader'])->group(function () {
    Route::get('/dashboard', DashboardPage::class)->name('dashboard');
    Route::get('/chart', ChartPage::class)->name('chart');
    Route::get('/paper-accounts', PaperAccountsPage::class)->name('paper-accounts');

    // Paper trading engine API (consumed by the Fast Entry Deck).
    Route::prefix('paper')->name('paper.')->group(function () {
        Route::get('/accounts/{accountNo}', [PaperTradingController::class, 'snapshot'])->name('accounts.snapshot');
        Route::post('/accounts/{accountNo}/orders', [PaperTradingController::class, 'placeOrder'])->name('orders.store');
        Route::post('/accounts/{accountNo}/orders/cancel-all', [PaperTradingController::class, 'cancelAllOrders'])->name('orders.cancel-all');
        Route::post('/accounts/{accountNo}/orders/{orderId}/cancel', [PaperTradingController::class, 'cancelOrder'])->name('orders.cancel');
        Route::post('/accounts/{accountNo}/positions/close-all', [PaperTradingController::class, 'closeAll'])->name('positions.close-all');
        Route::post('/accounts/{accountNo}/positions/{positionId}/close', [PaperTradingController::class, 'closePosition'])->name('positions.close');
        Route::patch('/accounts/{accountNo}/positions/{positionId}/protection', [PaperTradingController::class, 'updateProtection'])->name('positions.protection');
    });
});
