<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->trimStrings(except: ['password']);
        $locale = fn (Request $request) => in_array($request->route('locale'), ['en', 'ar'], true) ? $request->route('locale') : 'ar';
        $middleware->redirectGuestsTo(fn (Request $request) => route('auth.login', ['locale' => $locale($request)]));
        $middleware->redirectUsersTo(fn (Request $request) => route('home', ['locale' => $locale($request)]));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
