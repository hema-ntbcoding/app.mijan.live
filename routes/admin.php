<?php

use App\Livewire\Panels\Admin\Dashboard\DashboardPage;
use App\Livewire\Panels\Admin\Traders\TradersPage;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin'])->group(function () {
    Route::get('/dashboard', DashboardPage::class)->name('dashboard');
    Route::get('/traders', TradersPage::class)->name('traders');
});
