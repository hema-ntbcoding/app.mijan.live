<?php

use App\Livewire\Common\Chart\ChartPage;
use App\Livewire\Panels\Trader\Dashboard\DashboardPage;
use Illuminate\Support\Facades\Route;

Route::prefix('trader')->name('trader.')->middleware(['auth', 'role:trader'])->group(function () {
    Route::get('/dashboard', DashboardPage::class)->name('dashboard');
    Route::get('/chart', ChartPage::class)->name('chart');
});
