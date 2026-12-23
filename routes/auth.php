<?php

use App\Livewire\Auth\LoginPage;
use App\Services\Auth\ImpersonateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Guest routes
Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => redirect()->route('auth.login'))->name('login');
    Route::get('/auth/login', LoginPage::class)->name('auth.login');
});

// Logout
Route::middleware('auth')->group(function () {
    Route::match(['GET', 'POST'], '/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login');
    })->name('logout');
});

// User impersonation (authorization enforced inside ImpersonateService via UserPolicy)
Route::middleware('auth')->group(function () {
    Route::get('/impersonate/{user}', [ImpersonateService::class, 'start'])->name('impersonate.start');
    Route::get('/impersonate-leave', [ImpersonateService::class, 'leave'])->name('impersonate.leave');
});
