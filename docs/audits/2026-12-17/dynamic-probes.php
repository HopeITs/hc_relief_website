<?php

declare(strict_types=1);

// Deliberately isolated: never use the application's normal database.
$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$expected = 'f2f_web_audit_20261217';
if (getenv('DB_DATABASE') !== $expected) {
    throw new RuntimeException('Explicit DB_DATABASE audit guard failed.');
}
$connection = config('database.default');
config(['database.connections.'.$connection.'.database' => $expected]);
Illuminate\Support\Facades\DB::purge($connection);
use Illuminate\Support\Facades\DB;
use App\Services\AccountAccess;
use App\Services\People\PersonService;
use App\Services\Attachments\AttachmentStore;

if (DB::selectOne('SELECT DATABASE() AS db')->db !== $expected) {
    throw new RuntimeException('Connected database audit guard failed.');
}
$results = ['database' => $expected, 'scope' => 'Synthetic fixture writes only, rolled back per scenario', 'scenarios' => []];
$run = function (string $id, Closure $probe) use (&$results): void {
    DB::beginTransaction();
    try {
        $results['scenarios'][$id] = $probe();
    } catch (Throwable $e) {
        $results['scenarios'][$id] = ['status' => 'error', 'exception' => get_class($e), 'message' => $e->getMessage()];
    } finally {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        AccountAccess::forget();
    }
};
$fixture = function (): array {
    $actor = App\Models\Account::where('username', 'data')->firstOrFail();
    $center = (int) app(AccountAccess::class)->centers($actor, 'people.manage')->first()->id;
    $id = (int) DB::table('people')->insertGetId([
        'center_id' => $center, 'first_name' => 'AuditOriginal', 'last_name' => 'Synthetic',
        'national_number' => '9944112288776655', 'is_beneficiary' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    return [$actor, $center, $id];
};
$run('DATA-01-stale-person-payload', function () use ($fixture): array {
    [$actor, $center, $id] = $fixture();
    $stale = ['first_name' => 'AuditOriginal', 'last_name' => 'Synthetic', 'notes' => ''];
    app(PersonService::class)->update($actor, $center, $id, ['person' => ['first_name' => 'AuditNewName']]);
    $firstSaveVisible = DB::table('people')->where('id', $id)->value('first_name') === 'AuditNewName';
    $stale['notes'] = 'Audit second employee notes';
    app(PersonService::class)->update($actor, $center, $id, ['person' => $stale]);
    $after = DB::table('people')->where('id', $id)->first();
    return ['status' => 'completed', 'first_save_visible' => $firstSaveVisible,
        'second_save_reverted_first_name' => $after->first_name === 'AuditOriginal',
        'second_save_notes_present' => $after->notes === 'Audit second employee notes',
        'level' => 'PersonService payload matching editor full-person submission; no browser concurrency claimed'];
});
$run('SEC-01-attachment-national-number-oracle', function () use ($fixture): array {
    [$actor, $center, $id] = $fixture();
    DB::table('account_center_capabilities')->where('account_id', $actor->id)->where('center_id', $center)
        ->where('capability', 'contacts.view')->update(['revoked_at' => now()]);
    AccountAccess::forget();
    $contacts = app(AccountAccess::class)->check($actor, $center, 'contacts.view');
    $hits = app(AttachmentStore::class)->findRecords($actor, $center, 'person', '9944112288776655');
    return ['status' => 'completed', 'contacts_view_allowed' => $contacts,
        'synthetic_person_returned_by_national_number_query' => $hits->contains('id', $id),
        'returned_count' => $hits->count(), 'sensitive_search_value_omitted' => true];
});
$run('DATA-03-complaint-system-prefix-rendering', function (): array {
    $source = file_get_contents(resource_path('views/livewire/complaints/show.blade.php'));
    $prefix = substr($source, 0, strpos($source, '<div>'));
    $render = fn (string $note) => trim(Illuminate\Support\Facades\Blade::render(
        $prefix.'{{ $line($u) }}', ['u' => (object) ['note' => $note, 'status' => 'new']]));
    return ['status' => 'completed', 'normal_note_visible' => $render('Audit ordinary note') === 'Audit ordinary note',
        'unknown_system_prefix_note_hidden' => $render('sys:audit:human note') === '',
        'human_text_rendered_as_system_creation' => $render('sys:created') === __('complaints.sys_created'),
        'level' => 'Actual Blade timeline formatter, no complaint persisted'];
});
$run('DATA-04-stale-family-survey', function (): array {
    $actor = App\Models\Account::where('username', 'data')->firstOrFail();
    $center = (int) app(AccountAccess::class)->centers($actor, 'visits.manage')->first()->id;
    $family = (int) DB::table('families')->insertGetId(['center_id' => $center, 'code' => 'QA999', 'lives_with_other_family' => false, 'created_at' => now(), 'updated_at' => now()]);
    $visit = (int) DB::table('visits')->insertGetId(['center_id' => $center, 'family_id' => $family,
        'visit_type_id' => DB::table('visit_types')->where('code', 'me')->value('id'), 'me_round' => 1,
        'name' => 'Audit synthetic M&E', 'state' => 'done', 'scheduled_on' => '2026-10-01',
        'visited_on' => '2026-10-02', 'created_at' => now(), 'updated_at' => now()]);
    $survey = app(App\Services\Visits\FamilySurvey::class);
    $base = $survey->form($survey->load($actor, $center, $visit));
    $base['h']['rooms_count'] = '2';
    $survey->save($actor, $center, $visit, $base);
    $stale = $survey->form($survey->load($actor, $center, $visit));
    $fresh = $stale;
    $fresh['h']['rooms_count'] = '4';
    $survey->save($actor, $center, $visit, $fresh);
    $firstSaveVisible = (int) DB::table('visit_households')->where('visit_id', $visit)->value('rooms_count') === 4;
    $stale['h']['family_note'] = 'Audit second employee note';
    $survey->save($actor, $center, $visit, $stale);
    $after = DB::table('visit_households')->where('visit_id', $visit)->first();
    return ['status' => 'completed', 'first_save_visible' => $firstSaveVisible,
        'second_save_reverted_rooms_count' => (int) $after->rooms_count === 2,
        'second_save_note_present' => $after->family_note === 'Audit second employee note',
        'level' => 'Actual FamilySurvey service with form loaded before intervening save'];
});
$results['transaction_level_at_end'] = DB::transactionLevel();
$json = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
file_put_contents(__DIR__.'/dynamic-probes.json', $json.PHP_EOL);
echo $json.PHP_EOL;
