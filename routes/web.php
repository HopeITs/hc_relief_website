<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Middleware\RequireCurrentAccount;
use App\Http\Middleware\RestrictToPermittedCenters;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

/*
 * M2: the shell of the site. Each module adds its routes here in M4, in the desktop menu order.
 * Every page lives under /{locale}/ (ar or en), like Micro Projects.
 */
Route::get('/', fn () => redirect()->route(auth()->check() ? 'home' : 'auth.login', ['locale' => 'ar']));

Route::prefix('{locale}')->where(['locale' => 'en|ar'])->middleware(SetLocale::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'show'])->name('auth.login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.attempt');
    });

    Route::middleware(['auth', RequireCurrentAccount::class, RestrictToPermittedCenters::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/', HomeController::class)->name('home');
    });
});
