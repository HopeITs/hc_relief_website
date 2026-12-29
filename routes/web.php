<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuditExportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetExportController;
use App\Http\Controllers\FamilyCardController;
use App\Http\Controllers\FinanceExportController;
use App\Http\Controllers\FinanceReportExportController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NeedsExportController;
use App\Http\Controllers\OperationsExportController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PayoutPrintController;
use App\Http\Controllers\PayoutSignatureController;
use App\Http\Controllers\RecordExportController;
use App\Http\Controllers\TableExportController;
use App\Http\Middleware\RequireCurrentAccount;
use App\Http\Middleware\RestrictToPermittedCenters;
use App\Http\Middleware\SetLocale;
use App\Livewire\Accounts\Centers;
use App\Livewire\Accounts\Index as AccountsIndex;
use App\Livewire\Complaints\Report;
use App\Livewire\Complaints\Show;
use App\Livewire\Desk\AidHistory;
use App\Livewire\Distributions\Calendar;
use App\Livewire\Distributions\Catalogue;
use App\Livewire\Distributions\Directory;
use App\Livewire\Distributions\Needs;
use App\Livewire\Distributions\OrphanRows;
use App\Livewire\Entry\FamilyEntry;
use App\Livewire\Families\Editor;
use App\Livewire\Families\Map;
use App\Livewire\Families\Profile;
use App\Livewire\LegacyScoring\Rules;
use App\Livewire\LegacyScoring\VisitScore;
use App\Livewire\Lookups\Index;
use App\Livewire\Partners\Index as PartnersIndex;
use App\Livewire\Partners\Portal;
use App\Livewire\Payouts\Lists;
use App\Livewire\Search\MicroCheck;
use Illuminate\Http\Request;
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
        Route::get('/forgot-password', [PasswordController::class, 'forgot'])->name('password.forgot');
        Route::post('/forgot-password', [PasswordController::class, 'email'])->middleware('throttle:forgot')->name('password.email');
    });

    // The link in the password e-mail: signed, and works signed in or not.
    Route::middleware('signed')->group(function () {
        Route::get('/password/{account}/{key}', [PasswordController::class, 'edit'])->whereNumber('account')->name('password.edit');
        Route::post('/password/{account}/{key}', [PasswordController::class, 'update'])->whereNumber('account')->middleware('throttle:10,1')->name('password.update');
    });

    Route::middleware(['auth', RequireCurrentAccount::class, RestrictToPermittedCenters::class])->group(function () {
        Route::get('/account/password', [PasswordController::class, 'show'])->name('account.password');
        Route::post('/account/password', [PasswordController::class, 'send'])->middleware('throttle:5,10')->name('account.password.send');
        Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/', HomeController::class)->name('home');
        Route::get('/help', [HelpController::class, 'show'])->name('help');
        Route::post('/help/seen', [HelpController::class, 'dismiss'])->name('help.dismiss');
        Route::get('/pages', App\Livewire\Pages\Index::class)->name('pages.index');
        Route::get('/families', App\Livewire\Families\Index::class)->name('families.index');
        Route::get('/families/map', Map::class)->name('families.map');
        Route::get('/families/create', FamilyEntry::class)->name('families.create');
        Route::get('/entry/{center}/{family}', FamilyEntry::class)->whereNumber('center')->whereNumber('family')->name('entry.family');
        Route::get('/families/{center}/{family}/edit', Editor::class)->whereNumber('center')->whereNumber('family')->name('families.edit');
        Route::get('/families/{center}/{family}', Profile::class)->whereNumber('center')->whereNumber('family')->name('families.show');
        Route::get('/people', App\Livewire\People\Index::class)->name('people.index');
        Route::get('/people/create/{family?}', App\Livewire\People\Editor::class)->whereNumber('family')->name('people.create');
        Route::get('/people/{center}/{person}/edit', App\Livewire\People\Editor::class)->whereNumber('center')->whereNumber('person')->name('people.edit');
        Route::get('/people/{center}/{person}', App\Livewire\People\Profile::class)->whereNumber('center')->whereNumber('person')->name('people.show');
        Route::get('/complaints', App\Livewire\Complaints\Index::class)->name('complaints.index');
        Route::get('/complaints/report', Report::class)->name('complaints.report');
        Route::get('/complaints/create/{center}/{family}', App\Livewire\Complaints\Editor::class)->whereNumber('center')->whereNumber('family')->name('complaints.create');
        Route::get('/complaints/{center}/{complaint}', Show::class)->whereNumber('center')->whereNumber('complaint')->name('complaints.show');
        Route::get('/search', App\Livewire\Search\Index::class)->name('search.index');
        Route::get('/micro-check', MicroCheck::class)->name('micro.check');
        Route::get('/families/active', App\Livewire\Families\Index::class)->name('families.active');
        Route::get('/families/aid-history', AidHistory::class)->name('families.aid');
        Route::get('/criteria', App\Livewire\Criteria\Index::class)->name('criteria.index');
        Route::get('/legacy-scores/rules', Rules::class)->name('legacy-scores.rules');
        Route::get('/legacy-scores/{center}/{visit}', VisitScore::class)->whereNumber('center')->whereNumber('visit')->name('legacy-scores.show');
        Route::get('/admin/accounts', AccountsIndex::class)->name('admin.accounts.index');
        Route::get('/admin/centers', Centers::class)->name('admin.centers.index');
        Route::get('/admin/audit', App\Livewire\Audit\Index::class)->name('admin.audit');
        Route::get('/admin/audit/export', AuditExportController::class)->middleware('throttle:20,1')->name('admin.audit.export');
        Route::get('/lookups', Index::class)->name('lookups.index');
        Route::get('/partners', PartnersIndex::class)->name('partners.index');
        Route::get('/distributions', App\Livewire\Distributions\Setup\Index::class)->name('distributions.index');
        Route::get('/distribution-lists', Directory::class)->name('distribution-lists.index');
        Route::get('/my-distributions', Portal::class)->name('partner.home');
        Route::get('/distributions/calendar', Calendar::class)->name('distributions.calendar');
        Route::get('/distributions/scales', Catalogue::class)->name('distributions.scales');
        Route::get('/distributions/catalogue', Catalogue::class)->name('distributions.catalogue');
        Route::get('/distributions/orphans', OrphanRows::class)->name('distributions.orphans');
        Route::get('/scan/{token?}', App\Livewire\Scan\Index::class)->where('token', '[A-Za-z0-9]{24}')->name('scan.show');
        Route::get('/families/cards', [FamilyCardController::class, 'partner'])->middleware('throttle:60,1')->name('families.cards');
        Route::get('/families/{center}/{family}/card', FamilyCardController::class)->whereNumber('center')->whereNumber('family')->name('families.card');
        Route::get('/distributions/orphans/csv', function (Request $request) {
            $center = (int) $request->query('center');
            $body = app(App\Services\Payouts\OrphanRows::class)->csv($request->user(), $center);

            return response($body, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="payouts-without-family.csv"']);
        })->middleware('throttle:20,1')->name('distributions.orphans.csv');
        Route::get('/distributions/{center}/needs/{distribution}', Needs::class)->whereNumber('center')->whereNumber('distribution')->name('distributions.needs');
        Route::get('/distributions/{center}/needs/{distribution}/export', NeedsExportController::class)->whereNumber('center')->whereNumber('distribution')->middleware('throttle:20,1')->name('distributions.needs.export');
        Route::get('/distributions/{center}/{partner}', Lists::class)->whereNumber('center')->whereNumber('partner')->name('payouts.show');
        Route::get('/distributions/{center}/{partner}/print', PayoutPrintController::class)->whereNumber('center')->whereNumber('partner')->name('payouts.print');
        Route::get('/distributions/{center}/{partner}/signature/{family}', PayoutSignatureController::class)->whereNumber('center')->whereNumber('partner')->whereNumber('family')->name('payouts.signature');
        Route::get('/balances', App\Livewire\Balances\Index::class)->name('balances.index');
        Route::get('/funders', App\Livewire\Funders\Index::class)->name('funders.index');
        Route::get('/budgets', App\Livewire\Budgets\Index::class)->name('budgets.index');
        Route::get('/budgets/{center}/{budget}/export', BudgetExportController::class)->whereNumber('center')->whereNumber('budget')->middleware('throttle:20,1')->name('budgets.export');
        Route::get('/reports', App\Livewire\Reports\Operations\Index::class)->name('reports.index');
        Route::get('/reports/export/{report}', OperationsExportController::class)->where('report', '[a-z_]{3,40}')->middleware('throttle:20,1')->name('reports.export');
        Route::get('/reports/statistics', App\Livewire\Reports\Statistics\Index::class)->name('reports.statistics');
        Route::get('/reports/finance', App\Livewire\Reports\Finance\Index::class)->name('reports.finance');
        Route::get('/reports/finance/summary', FinanceReportExportController::class)->middleware('throttle:20,1')->name('reports.finance.summary');
        Route::get('/reports/finance/export', FinanceExportController::class)->middleware('throttle:20,1')->name('reports.finance.export');
        Route::get('/forms', App\Livewire\Forms\Index::class)->name('forms.index');
        Route::get('/visits', App\Livewire\Visits\Index::class)->name('visits.index');
        Route::get('/visits/create/{center}/{family}', App\Livewire\Visits\Editor::class)->whereNumber('center')->whereNumber('family')->name('visits.create');
        Route::get('/visits/{center}/{visit}/edit', App\Livewire\Visits\Editor::class)->whereNumber('center')->whereNumber('visit')->name('visits.edit');
        Route::get('/visits/{center}/{visit}', App\Livewire\Visits\Show::class)->whereNumber('center')->whereNumber('visit')->name('visits.show');
        Route::get('/attachments', App\Livewire\Attachments\Index::class)->name('attachments.index');
        Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment')->name('attachments.show');
        Route::get('/exports/{list}', TableExportController::class)->where('list', '[a-z][a-z0-9_]{0,40}')->middleware('throttle:30,1')->name('exports.table');
        Route::get('/records/{type}/{center}/{id}/export', RecordExportController::class)->whereIn('type', ['family', 'person'])->whereNumber('center')->whereNumber('id')->middleware('throttle:30,1')->name('records.export');
        Route::get('/logos/{owner}/{id}', [AttachmentController::class, 'logo'])->whereIn('owner', ['partner', 'program'])->whereNumber('id')->name('attachments.logo');
    });
});
