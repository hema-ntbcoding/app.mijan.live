<?php

use App\Services\Auth\LoginRedirectService;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route(LoginRedirectService::getRoute(auth()->user()));
    }

    return redirect()->route('auth.login');
})->name('home');

require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
require __DIR__.'/trader.php';
