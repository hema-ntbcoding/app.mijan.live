<?php

use App\Http\Controllers\Chart\FyersCallbackController;
use App\Livewire\Common\Chart\ChartPage;
use App\Livewire\Panels\Admin\Dashboard\DashboardPage;
use App\Livewire\Panels\Admin\Integrations\AiSettingsPage;
use App\Livewire\Panels\Admin\Integrations\FyersPage;
use App\Livewire\Panels\Admin\Prompts\AiConversationsPage;
use App\Livewire\Panels\Admin\Prompts\AiPromptsPage;
use App\Livewire\Panels\Admin\Traders\TradersPage;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/dashboard', DashboardPage::class)->name('dashboard');
    Route::get('/chart', ChartPage::class)->name('chart');
    Route::get('/traders', TradersPage::class)->name('traders');
    Route::get('/ai-prompts', AiPromptsPage::class)->name('ai-prompts');
    Route::get('/ai-conversations', AiConversationsPage::class)->name('ai-conversations');
    Route::get('/integrations/fyers', FyersPage::class)->name('integrations.fyers');
    Route::get('/integrations/ai', AiSettingsPage::class)->name('integrations.ai');
});

Route::middleware(['auth', 'role:admin'])->get('/integrations/fyers/callback', [FyersCallbackController::class, 'callback'])
    ->name('integrations.fyers.callback');
