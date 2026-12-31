<?php

use App\Livewire\Common\Chart\ChartPage;
use App\Livewire\Panels\Trader\Dashboard\DashboardPage;
use App\Livewire\Panels\Trader\PaperAccounts\PaperAccountsPage;
use Illuminate\Support\Facades\Route;

Route::prefix('trader')->name('trader.')->middleware(['auth', 'role:trader'])->group(function () {
    Route::get('/dashboard', DashboardPage::class)->name('dashboard');
    Route::get('/chart', ChartPage::class)->name('chart');
    Route::get('/paper-accounts', PaperAccountsPage::class)->name('paper-accounts');
});
