<?php

use App\Http\Controllers\Chart\ChartDataController;
use App\Services\Auth\LoginRedirectService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(LoginRedirectService::getRoute(auth()->user()));
    }

    return redirect()->route('auth.login');
})->name('home');

// Chart data API (session auth — consumed by the chart engine on panel pages)
Route::middleware('auth')->prefix('chart/data')->name('chart.data.')->group(function () {
    Route::get('/instruments', [ChartDataController::class, 'instruments'])->name('instruments');
    Route::get('/candles', [ChartDataController::class, 'candles'])->name('candles');
});

require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/trader.php';
