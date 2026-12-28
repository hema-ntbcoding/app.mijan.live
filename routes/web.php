<?php

use App\Http\Controllers\Account\HardResetController;
use App\Http\Controllers\Ai\AiChatController;
use App\Http\Controllers\Chart\ChartDataController;
use App\Http\Controllers\Chart\ChartDrawingController;
use App\Services\Auth\LoginRedirectService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(LoginRedirectService::getRoute(auth()->user()));
    }

    return redirect()->route('auth.login');
})->name('home');

// Personal hard reset: clears the signed-in user's drawings, AI history, private datasets and preferences.
Route::middleware('auth')->post('/app/hard-reset', HardResetController::class)->name('app.hard-reset');

// Chart data API (session auth — consumed by the chart engine on panel pages)
Route::middleware('auth')->prefix('chart/data')->name('chart.data.')->group(function () {
    Route::get('/instruments', [ChartDataController::class, 'instruments'])->name('instruments');
    Route::get('/search', [ChartDataController::class, 'search'])->name('search');
    Route::get('/candles', [ChartDataController::class, 'candles'])->name('candles');
    Route::get('/replay', [ChartDataController::class, 'replay'])->name('replay');
    Route::get('/replay/bounds', [ChartDataController::class, 'replayBounds'])->name('replay.bounds');
    Route::get('/replay/availability', [ChartDataController::class, 'replayAvailability'])->name('replay.availability');
    Route::get('/levels', [ChartDataController::class, 'levels'])->name('levels');
    Route::get('/fvg', [ChartDataController::class, 'fvg'])->name('fvg');
    Route::get('/blocks', [ChartDataController::class, 'blocks'])->name('blocks');
    Route::get('/live', [ChartDataController::class, 'live'])->name('live');
    Route::post('/timezone', [ChartDataController::class, 'saveTimezone'])->name('timezone');

    // Personal chart drawings (drawing engine persistence)
    Route::get('/drawings', [ChartDrawingController::class, 'index'])->name('drawings.index');
    Route::post('/drawings', [ChartDrawingController::class, 'store'])->name('drawings.store');
    Route::post('/drawings/batch', [ChartDrawingController::class, 'batchStore'])->name('drawings.batch.store');
    Route::delete('/drawings/batch', [ChartDrawingController::class, 'batchDestroy'])->name('drawings.batch.destroy');
    Route::put('/drawings/{drawing}', [ChartDrawingController::class, 'update'])->name('drawings.update');
    Route::delete('/drawings/{drawing}', [ChartDrawingController::class, 'destroy'])->name('drawings.destroy');
});

// Mijan AI chat (server-side gateway — provider keys never reach the browser)
Route::middleware(['auth', 'throttle:ai-chat'])->prefix('ai')->name('ai.')->group(function () {
    Route::post('/chat', [AiChatController::class, 'chat'])->name('chat');
});

require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/trader.php';
