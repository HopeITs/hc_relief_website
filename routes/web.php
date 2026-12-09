<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\TableExportController;
use App\Http\Middleware\RequireCurrentAccount;
use App\Http\Middleware\RestrictToPermittedCenters;
use App\Http\Middleware\SetLocale;
use App\Livewire\Accounts\Centers;
use App\Livewire\Accounts\Index as AccountsIndex;
use App\Livewire\Lookups\Index;
use App\Livewire\Partners\Index as PartnersIndex;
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
        Route::get('/families', \App\Livewire\Families\Index::class)->name('families.index');
        Route::get('/families/create', \App\Livewire\Families\Editor::class)->name('families.create');
        Route::get('/families/{center}/{family}/edit', \App\Livewire\Families\Editor::class)->whereNumber('center')->whereNumber('family')->name('families.edit');
        Route::get('/families/{center}/{family}', \App\Livewire\Families\Profile::class)->whereNumber('center')->whereNumber('family')->name('families.show');
        Route::get('/people', \App\Livewire\People\Index::class)->name('people.index');
        Route::get('/people/create/{family?}', \App\Livewire\People\Editor::class)->whereNumber('family')->name('people.create');
        Route::get('/people/{center}/{person}/edit', \App\Livewire\People\Editor::class)->whereNumber('center')->whereNumber('person')->name('people.edit');
        Route::get('/people/{center}/{person}', \App\Livewire\People\Profile::class)->whereNumber('center')->whereNumber('person')->name('people.show');
        Route::get('/complaints', \App\Livewire\Complaints\Index::class)->name('complaints.index');
        Route::get('/complaints/report', \App\Livewire\Complaints\Report::class)->name('complaints.report');
        Route::get('/complaints/create/{center}/{family}', \App\Livewire\Complaints\Editor::class)->whereNumber('center')->whereNumber('family')->name('complaints.create');
        Route::get('/complaints/{center}/{complaint}', \App\Livewire\Complaints\Show::class)->whereNumber('center')->whereNumber('complaint')->name('complaints.show');
        Route::get('/search', \App\Livewire\Search\Index::class)->name('search.index');
        Route::get('/criteria', \App\Livewire\Criteria\Index::class)->name('criteria.index');
        Route::get('/legacy-scores/rules', \App\Livewire\LegacyScoring\Rules::class)->name('legacy-scores.rules');
        Route::get('/legacy-scores/{center}/{visit}', \App\Livewire\LegacyScoring\VisitScore::class)->whereNumber('center')->whereNumber('visit')->name('legacy-scores.show');
        Route::get('/admin/accounts', AccountsIndex::class)->name('admin.accounts.index');
        Route::get('/admin/centers', Centers::class)->name('admin.centers.index');
        Route::get('/lookups', Index::class)->name('lookups.index');
        Route::get('/partners', PartnersIndex::class)->name('partners.index');
        Route::get('/distributions', \App\Livewire\Distributions\Setup\Index::class)->name('distributions.index');
        Route::get('/distributions/scales', \App\Livewire\Distributions\Setup\Scales::class)->name('distributions.scales');
        Route::get('/distributions/{center}/{partner}', \App\Livewire\Payouts\Lists::class)->whereNumber('center')->whereNumber('partner')->name('payouts.show');
        Route::get('/distributions/{center}/{partner}/print', \App\Http\Controllers\PayoutPrintController::class)->whereNumber('center')->whereNumber('partner')->name('payouts.print');
        Route::get('/distributions/{center}/{partner}/signature/{family}', \App\Http\Controllers\PayoutSignatureController::class)->whereNumber('center')->whereNumber('partner')->whereNumber('family')->name('payouts.signature');
        Route::get('/balances', \App\Livewire\Balances\Index::class)->name('balances.index');
        Route::get('/reports', \App\Livewire\Reports\Operations\Index::class)->name('reports.index');
        Route::get('/reports/export/{report}', \App\Http\Controllers\OperationsExportController::class)->where('report', '[a-z_]{3,40}')->middleware('throttle:20,1')->name('reports.export');
        Route::get('/reports/finance', \App\Livewire\Reports\Finance\Index::class)->name('reports.finance');
        Route::get('/reports/finance/export', \App\Http\Controllers\FinanceExportController::class)->middleware('throttle:20,1')->name('reports.finance.export');
        Route::get('/visits', \App\Livewire\Visits\Index::class)->name('visits.index');
        Route::get('/visits/create/{center}/{family}', \App\Livewire\Visits\Editor::class)->whereNumber('center')->whereNumber('family')->name('visits.create');
        Route::get('/visits/{center}/{visit}/edit', \App\Livewire\Visits\Editor::class)->whereNumber('center')->whereNumber('visit')->name('visits.edit');
        Route::get('/visits/{center}/{visit}', \App\Livewire\Visits\Show::class)->whereNumber('center')->whereNumber('visit')->name('visits.show');
        Route::get('/attachments', \App\Livewire\Attachments\Index::class)->name('attachments.index');
        Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment')->name('attachments.show');
        Route::get('/exports/{list}', TableExportController::class)->where('list', '[a-z][a-z0-9_]{0,40}')->middleware('throttle:30,1')->name('exports.table');
        Route::get('/logos/{owner}/{id}', [AttachmentController::class, 'logo'])->whereIn('owner', ['partner', 'program'])->whereNumber('id')->name('attachments.logo');
    });
});
