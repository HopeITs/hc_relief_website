<?php

namespace App\Providers;

use App\Database\ScopedConnection;
use App\Http\Middleware\RequireCurrentAccount;
use App\Http\Middleware\RestrictToPermittedCenters;
use App\Http\Middleware\SetLocale;
use App\Services\AccountAccess;
use App\Support\CenterContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One center context per request (or per queued job).
        $this->app->scoped(CenterContext::class);
        // Every read follows the governorates and funders of the signed-in account (DataScope).
        foreach (['mysql', 'mariadb'] as $driver) {
            Connection::resolverFor($driver, fn (...$connection) => new ScopedConnection(...$connection));
        }
    }

    public function boot(): void
    {
        // Livewire update requests re-run these, so components see the same locale and center limits as the page.
        Livewire::addPersistentMiddleware([SetLocale::class, RequireCurrentAccount::class, RestrictToPermittedCenters::class]);

        // AccountAccess remembers grants within a request: forget them as soon as they could differ.
        Event::listen([TransactionBeginning::class, TransactionRolledBack::class], fn () => AccountAccess::forget());
        Event::listen(QueryExecuted::class, function (QueryExecuted $query): void {
            if (preg_match('/^\s*(insert|update|delete|replace|truncate)\b/i', $query->sql) && preg_match('/accounts|account_center_|account_data_scopes|centers/i', $query->sql)) {
                AccountAccess::forget();
            }
        });

        RateLimiter::for('forgot', fn (Request $request) => [
            Limit::perMinute(5)->by('forgot-ip:'.hash('sha256', (string) $request->ip())),
            Limit::perHour(5)->by('forgot-account:'.hash('sha256', mb_strtolower(trim((string) $request->input('login'))))),
        ]);

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(30)->by('login-ip:'.hash('sha256', (string) $request->ip())),
            Limit::perMinute(6)->by('login-identity:'.hash('sha256', json_encode([mb_strtolower(trim((string) $request->input('login'))), $request->ip()]))),
            // The same account guessed from many addresses; wide enough that a person mistyping does not reach it.
            Limit::perHour(60)->by('login-account:'.hash('sha256', mb_strtolower(trim((string) $request->input('login'))))),
        ]);
    }
}
