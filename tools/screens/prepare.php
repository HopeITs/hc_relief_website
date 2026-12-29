<?php

/**
 * For tools/screens/check.mjs only. "prepare" makes one signed-in session per role and picks the records to open; it prints them as
 * JSON on its output (numbers and cookies, no names). "clean" ends those sessions and removes what the visit wrote in the audit log.
 * It works only on a local copy whose database name contains "redesign".
 */

use App\Models\Account;
use App\Services\AccessRoles;
use App\Services\Accounts\PasswordLink;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) DB::connection()->getDatabaseName();
if (! app()->environment('local') || ! str_contains($database, 'redesign') || config('session.driver') !== 'database') {
    fwrite(STDERR, "Runs only on a local copy whose database name contains \"redesign\", with sessions in the database.\n");
    exit(1);
}

$roles = array_keys(AccessRoles::ROLES);
$names = array_map(fn ($role) => 'screens_'.$role, $roles);
if (($argv[1] ?? '') === 'clean') {
    $ids = DB::table('accounts')->whereIn('username', $names)->pluck('id');
    DB::table('sessions')->whereIn('user_id', $ids)->delete();
    DB::table('account_audit_events')->whereIn('account_id', $ids)->delete();
    DB::table('account_desk_layouts')->whereIn('account_id', $ids)->delete();
    // Without a role they are in no list of names, so the figures of the reports stay as they were.
    DB::table('account_partner_links')->whereIn('account_id', $ids)->delete();
    DB::table('account_center_roles')->whereIn('account_id', $ids)->delete();
    DB::table('account_center_capabilities')->whereIn('account_id', $ids)->delete();
    DB::table('accounts')->whereIn('id', $ids)->update(['is_active' => false]);
    exit(0);
}

$center = (int) DB::table('centers')->where('is_active', true)->orderBy('id')->value('id');
$live = fn (string $table) => DB::table($table)->where('center_id', $center)->whereNull('deleted_at');
$lists = fn (string $kind, bool $approved, bool $closed) => DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')
    ->join('payout_list_items as pl', fn ($j) => $j->on('pl.distribution_partner_id', '=', 'dp.id')->whereNull('pl.deleted_at'))->where('dp.center_id', $center)
    ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('d.kind', $kind)->where('dp.list_approved', $approved)->where('dp.receipt_approved', $closed);
// The busiest records: the longest lists, the biggest family, the longest names.
$busiest = fn (string $kind, bool $approved, bool $closed) => $lists($kind, $approved, $closed)->groupBy('dp.id', 'dp.distribution_id')->orderByRaw('COUNT(*) DESC')->first(['dp.id', 'dp.distribution_id']);
$pending = $lists('in_kind', true, false)->groupBy('dp.id', 'dp.distribution_id')->havingRaw('SUM(pl.is_received = 0) > 0')->orderByRaw('COUNT(*) DESC')->first(['dp.id', 'dp.distribution_id'])
    ?? $lists('cash', true, false)->groupBy('dp.id', 'dp.distribution_id')->havingRaw('SUM(pl.is_received = 0) > 0')->first(['dp.id', 'dp.distribution_id']);
$closed = $busiest('cash', true, true);
$draft = $busiest('cash', false, false) ?? DB::table('distribution_partners as dp')->join('distributions as d', 'd.id', '=', 'dp.distribution_id')->where('dp.center_id', $center)
    ->whereNull('dp.deleted_at')->whereNull('d.deleted_at')->where('dp.list_approved', false)->orderByDesc('dp.id')->first(['dp.id', 'dp.distribution_id']);
// The needs sheet is of an in-kind distribution, whatever the busiest open list is.
$needs = $busiest('in_kind', true, true) ?? $busiest('in_kind', true, false) ?? $busiest('in_kind', false, false);
$visit = DB::table('visits as v')->join('visit_types as t', 't.id', '=', 'v.visit_type_id')->join('person_visit_records as r', 'r.visit_id', '=', 'v.id')->join('families as f', 'f.id', '=', 'v.family_id')
    ->where('v.center_id', $center)->whereNull('v.deleted_at')->whereNull('f.deleted_at')->where('v.state', 'done')->where('t.code', 'me')->groupBy('v.id', 'v.family_id')->orderByRaw('COUNT(*) DESC')->orderByDesc('v.id')->first(['v.id', 'v.family_id']);
$samples = [
    'center' => $center,
    'family' => (int) $visit?->family_id,
    'cardFamily' => (int) $live('families')->whereIn('id', DB::table('family_enrollments')->where('center_id', $center)->where('is_active', true)->whereNull('deleted_at')->select('family_id'))->orderByDesc('id')->value('id'),
    'visit' => (int) $visit?->id,
    'person' => (int) $live('people')->orderByRaw("CHAR_LENGTH(CONCAT_WS(' ', first_name, father_name, last_name)) DESC")->value('id'),
    'complaint' => (int) $live('complaints')->where('status', '<>', 'closed')->orderByRaw('CHAR_LENGTH(description) DESC')->value('id'),
    'closedComplaint' => (int) $live('complaints')->where('status', 'closed')->value('id'),
    'budget' => (int) $live('budgets')->value('id'),
    'score' => (int) $live('legacy_family_scores')->orderByDesc('id')->value('visit_id'),
    'pendingList' => (int) $pending?->id, 'pendingDistribution' => (int) $pending?->distribution_id,
    'needsDistribution' => (int) $needs?->distribution_id,
    'partner' => (int) $live('partners')->orderBy('id')->value('id'),
    'closedList' => (int) $closed?->id, 'draftList' => (int) $draft?->id, 'draftDistribution' => (int) $draft?->distribution_id,
    'form' => (int) $live('forms')->value('id'),
];

$cookieName = (string) config('session.cookie');
$partner = (int) DB::table('distribution_partners as dp')->join('partner_programs as pp', 'pp.id', '=', 'dp.partner_program_id')->where('dp.id', $samples['pendingList'])->value('pp.partner_id');
$sessions = [];
foreach ($roles as $i => $role) {
    $account = Account::where('username', $names[$i])->first() ?? new Account;
    $account->forceFill(['username' => $names[$i], 'name' => 'Screens '.str_replace('_', ' ', $role), 'is_active' => true] + ($account->exists ? [] : ['password' => Str::password(40)]))->save();
    app(AccessRoles::class)->assign($account, $center, $role);
    if ($role === 'partner_staff' && $partner > 0) {
        DB::table('account_partner_links')->updateOrInsert(['account_id' => $account->id, 'center_id' => $center, 'partner_id' => $partner], ['updated_at' => now(), 'created_at' => now()]);
    }
    // The same store the site itself uses, with a new number for each role.
    $store = app('session')->driver();
    $store->setId(Str::random(40));
    $store->setExists(false);
    $store->flush();
    $store->regenerateToken();
    $store->put(app('auth')->guard('web')->getName(), $account->id);
    $store->save();
    DB::table('sessions')->where('id', $store->getId())->update(['user_id' => $account->id]);
    $sessions[$role] = app('encrypter')->encrypt(CookieValuePrefix::create($cookieName, app('encrypter')->getKey()).$store->getId(), false);
}

// The page of a password link that still stands; it is signed for the server that will be opened.
$first = Account::where('username', $names[0])->first();
URL::forceRootUrl($argv[2] ?? (string) config('app.url'));
$key = (new ReflectionMethod(PasswordLink::class, 'key'))->invoke(app(PasswordLink::class), $first);
$link = [];
foreach (['ar', 'en'] as $locale) {
    $link[$locale] = URL::temporarySignedRoute('password.edit', now()->addHours(3), ['locale' => $locale, 'account' => $first->id, 'key' => $key]);
}

echo json_encode(['cookie' => $cookieName, 'sessions' => $sessions, 'samples' => $samples, 'passwordLink' => $link, 'database' => $database], JSON_THROW_ON_ERROR), "\n";
