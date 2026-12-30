<?php

namespace App\Services\SiteSave;

use App\Models\Account;
use App\Services\AccountAuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Brings back into reloaded data what SiteSaver wrote. One transaction: either everything it can place, or nothing.
 *
 * A row is found again by its desktop number, or by its own name or key (SiteTables), or it is added. One that was changed on the site
 * replaces what is there; one that was not is left as the reload or an earlier step made it. A receipt is never taken away. What was
 * restored once is remembered, so repeating adds only what is missing and leaves later work alone.
 * A row whose family, partner or list cannot be found is a problem: nothing is saved then, unless the caller accepts to go on without it.
 */
final class SiteRestorer
{
    /** @var array<string, array{added: int, changed: int, there: int, before: int, differs: int, left: int}> */
    public array $counts = [];

    /** @var array<string, int> message => rows it stops */
    public array $problems = [];

    /** @var array<string, int> */
    public array $notes = [];

    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}> table, row, column, value replaced, value written */
    public array $replaced = [];

    /** @var array<string, array<int, ?int>> table => saved id => id here */
    private array $map = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $people = [];

    /** @var array<string, int> */
    private array $ledger = [];

    /** @var array<string, array<int, true>> rows of this database already taken by a saved row */
    private array $claimed = [];

    /** @var list<array{table: string, column: string, id: int, value: mixed, write: bool}> */
    private array $later = [];

    /** @var array<string, list<string>> */
    private array $columns = [];

    /** @var array<string, true> */
    private array $paths = [];

    private string $folder;

    private Account $actor;

    public function __construct(private AccountAuditTrail $audit) {}

    /** @return bool whether it was saved */
    public function restore(string $folder, Account $actor, bool $dry, bool $skipProblems): bool
    {
        $this->counts = $this->problems = $this->notes = $this->replaced = $this->map = $this->people = $this->claimed = $this->later = $this->paths = [];
        $this->folder = $folder;
        $this->actor = $actor;
        $save = $this->read();
        $copied = [];
        DB::beginTransaction();
        try {
            $this->ledger = DB::table('restored_site_rows')->pluck('target_id', 'source')->map(fn ($id) => (int) $id)->all();
            foreach (['centers', 'accounts', 'families', 'people', 'visits', 'complaints', 'areas', 'eligibility_criteria'] as $name) {
                $this->people[$name] = $this->load($name);
            }
            $this->ledger !== [] || $this->refuseTheSameDatabase();
            $this->ledger !== [] || $this->dropMonthsKeptSince(isset($save['hashes']['report_months']) ? $this->load('report_months') : []);
            foreach (SiteTables::TABLES as $table => $spec) {
                $this->table($table, $spec, isset($save['hashes'][$table]) ? $this->load($table) : []); // a save made before the table existed
            }
            $this->finishLater();
            $this->familyExtras($this->load('family_extras'));
            $this->complaintDates(isset($save['hashes']['complaint_extras']) ? $this->load('complaint_extras') : []); // a save made before the date existed
            $this->files(array_intersect_key($save['files'], $this->paths), $dry, $copied);
            $go = ! $dry && ($skipProblems || $this->problems === []);
            $go ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            Storage::disk('local')->delete($copied);
            throw $e;
        }
        if (! $go) {
            Storage::disk('local')->delete($copied);
        }

        return $go;
    }

    /** @return array<string, mixed> the list of the save, after checking that every part arrived whole */
    private function read(): array
    {
        $save = is_file($this->folder.'/save.json') ? json_decode((string) file_get_contents($this->folder.'/save.json'), true) : null;
        if (! is_array($save) || ! isset($save['hashes'], $save['files'])) {
            throw new \RuntimeException('No complete save in that folder.');
        }
        foreach ($save['hashes'] as $name => $hash) {
            is_file("$this->folder/$name.json") && hash_file('sha256', "$this->folder/$name.json") === $hash || throw new \RuntimeException("$name.json is missing or was altered.");
        }
        foreach ($save['files'] as $path => $hash) {
            is_file("$this->folder/files/$path") && hash_file('sha256', "$this->folder/files/$path") === $hash || throw new \RuntimeException("The saved file $path is missing or was altered.");
        }

        return $save;
    }

    private function load(string $name): array
    {
        return json_decode((string) file_get_contents("$this->folder/$name.json"), true, 512, JSON_THROW_ON_ERROR);
    }

    /** A database that still holds the saved rows themselves was not loaded again: restoring into it would only double them. */
    private function refuseTheSameDatabase(): void
    {
        foreach (array_keys(SiteTables::TABLES) as $table) {
            $new = array_filter(is_file("$this->folder/$table.json") ? $this->load($table) : [], fn ($item) => $item['kind'] === 'new' && ($item['row']['created_at'] ?? null) !== null);
            foreach (array_slice($new, 0, 5) as ['row' => $row]) {
                if (DB::table($table)->where('id', $row['id'])->where('created_at', $row['created_at'])->where('created_by', $row['created_by'])->exists()) {
                    throw new \RuntimeException('This database still holds the saved rows: it has not been loaded again, so there is nothing to bring back.');
                }
            }
        }
    }

    /** A month kept by itself between the reload and the restore was read from data the site had not been given back: the saved one is right. */
    private function dropMonthsKeptSince(array $saved): void
    {
        DB::table('report_months')->whereIn('month', array_unique(array_map(fn ($item) => $item['row']['month'], $saved)))->delete();
    }

    // One table -----------------------------------------------------------------------------------------------------

    private function table(string $table, array $spec, array $items): void
    {
        $this->counts[$table] = ['added' => 0, 'changed' => 0, 'there' => 0, 'before' => 0, 'differs' => 0, 'left' => 0];
        $this->columns[$table] = Schema::getColumnListing($table);
        foreach ($items as $item) {
            $row = $item['row'];
            if (($unknown = array_diff(array_keys($row), $this->columns[$table])) !== []) {
                throw new \RuntimeException("$table has no column ".implode(', ', $unknown).' here: run the migrations first.');
            }
            $this->map[$table][$row['id']] = $this->row($table, $spec, $item);
        }
    }

    private function row(string $table, array $spec, array $item): ?int
    {
        ['kind' => $kind, 'row' => $row] = $item;
        $source = "$table:{$row['id']}:".($row['created_at'] ?? '');
        $later = $spec['later'] ?? [];
        $here = $this->place($table, $spec, $row, $kind !== 'known');
        $legacy = $row['legacy_id'] ?? null;

        if ($here === null) {
            // Nobody changed it, so it matters only to the rows that point to it; those say it is missing.
            $kind === 'known' || $this->counts[$table]['left']++;

            return $legacy === null ? null : $this->byLegacy($table, $this->map['centers'][$row['center_id']] ?? 0, $legacy);
        }
        $before = isset($this->ledger[$source]);
        $target = match (true) {
            $before => DB::table($table)->where('id', $this->ledger[$source])->first(),
            $legacy !== null => DB::table($table)->where('center_id', $here['center_id'])->where('legacy_id', $legacy)->first(),
            default => $this->match($table, $spec, $here),
        };
        if ($target === null && $before) {
            // Removed for good since: not ours to bring back again.
            $this->counts[$table]['before']++;
            $this->counts[$table]['differs']++;

            return null;
        }
        if ($target === null && $legacy !== null) {
            if ($kind === 'edited') {
                $this->problem("$table: a desktop row changed on the site is not in the new data");
                $this->counts[$table]['left']++;
            }

            return null;
        }
        if ($target === null) {
            $id = (int) DB::table($table)->insertGetId(array_fill_keys(array_intersect($later, array_keys($here)), null) + $here);
            $this->claimed[$table][$id] = true;
            $this->remember($source, $id);
            $this->counts[$table]['added']++;
            $this->want($spec, $here);
            $this->answers($table, $item, $id, true);
            $this->queue($table, $later, $row, $id, true);
            $this->record($table, $id, $row);

            return $id;
        }

        $id = (int) $target->id;
        $this->claimed[$table][$id] = true;
        if ($table === 'distributions' && $legacy === null && $target->legacy_id !== null) {
            $this->problem("distributions: \"{$row['name']}\" was made on the site and also on the desktop");
            $this->counts[$table]['left']++;

            return null;
        }
        if ($kind === 'shared') {
            if (($row['logo_path'] ?? null) !== null && $target->logo_path === null) {
                DB::table($table)->where('id', $id)->update(['logo_path' => $row['logo_path']]);
                $this->want($spec, $row);
                $this->counts[$table]['changed']++;
            } else {
                $this->counts[$table]['there']++;
            }

            return $id;
        }
        $changes = $this->changes($table, $here, (array) $target, $later);
        if ($before) {
            $this->counts[$table]['before']++;
            $this->want($spec, array_intersect_assoc($here, (array) $target));
            $same = $changes === [] && $this->answers($table, $item, $id, false);
            $same || $this->counts[$table]['differs']++;
            $this->queue($table, $later, $row, $id, false);

            return $id;
        }
        // Not changed by anyone after it was made: what the reload or an earlier step made is as good or newer.
        $touched = $kind === 'edited' || ($kind === 'new' && ($row['updated_at'] ?? null) > ($row['created_at'] ?? null));
        if (! $touched) {
            $this->counts[$table]['there']++;
            if ($changes !== []) {
                $this->note("$table: already here with other details, left as they are");
            }

            return $id;
        }
        if ($changes !== []) {
            foreach ($changes as $column => $value) {
                $this->replaced[] = [$table, $legacy === null ? "id $id" : "desktop $legacy", $column, self::plain($target->$column), self::plain($value)];
            }
            DB::table($table)->where('id', $id)->update($changes + array_intersect_key($here, ['updated_at' => 1, 'updated_by' => 1]));
            $this->want($spec, $changes);
            $this->record($table, $id, $row);
        }
        $same = $this->answers($table, $item, $id, true);
        $this->counts[$table][$changes === [] && $same ? 'there' : 'changed']++;
        $this->remember($source, $id);
        $this->queue($table, $later, $row, $id, true);

        return $id;
    }

    /** The row with the numbers of this database, or null when something it needs is not here. */
    private function place(string $table, array $spec, array $row, bool $tell): ?array
    {
        unset($row['id']);
        if (! ($spec['shared'] ?? false) && ! ($spec['global'] ?? false)) {
            $row['center_id'] = $this->person('centers', (int) $row['center_id']) ?? throw new \RuntimeException('A center of the save is not in this database.');
        }
        foreach (SiteTables::ACCOUNTS as $column) {
            if (($row[$column] ?? null) !== null && ! isset($spec['refs'][$column])) {
                $account = $this->person('accounts', (int) $row[$column]);
                if ($account === null && $tell) {
                    $this->note('account "'.($this->people['accounts'][$row[$column]]['username'] ?? '?').'" is not here: its name is left out of what it entered');
                }
                $row[$column] = $account ?? (in_array($column, SiteTables::ACCOUNT_REQUIRED, true) ? $this->actor->id : null);
            }
        }
        foreach ($spec['refs'] ?? [] as $column => $to) {
            if ($row[$column] === null) {
                continue;
            }
            $id = isset(SiteTables::TABLES[$to]) ? ($this->map[$to][$row[$column]] ?? null) : $this->person($to, (int) $row[$column]);
            if ($id === null && in_array($column, $spec['loose'] ?? [], true)) {
                $this->note("$table: its $to cannot be found here, the row is counted without it");
                $row[$column] = null;

                continue;
            }
            if ($id === null) {
                if ($tell) {
                    $code = $to === 'families' ? ' '.($this->people['families'][$row[$column]]['code'] ?? '?') : '';
                    $this->problem("$table: its $to$code cannot be found here");
                }

                return null;
            }
            $row[$column] = $id;
        }

        return $row;
    }

    /** The row this one is, by the first of its keys that is filled and found. */
    private function match(string $table, array $spec, array $here): ?object
    {
        foreach ($spec['keys'] ?? [] as $n => $key) {
            $unique = in_array($n, $spec['unique'] ?? [], true);
            // A basket is part of what an item is; a loose item says so by having none.
            $filled = array_filter($key, fn ($c) => ($here[$c] ?? null) !== null || in_array($c, ['distribution_kit_id', 'location'], true));
            if (count($filled) !== count($key) || ($table === 'payout_list_items' && $n === 1 && $here['family_id'] !== null)) {
                continue;
            }
            $query = DB::table($table)->when(isset($here['center_id']), fn ($q) => $q->where('center_id', $here['center_id']));
            foreach ($key as $column) {
                $query->where($column, $here[$column]);
            }
            if (! $unique && in_array('deleted_at', $this->columns[$table], true)) {
                $query->whereNull('deleted_at')->when(($here['deleted_at'] ?? null) !== null, fn ($q) => $q->whereNull('legacy_id'));
            }
            foreach ($query->orderBy('id')->get() as $found) {
                if (! isset($this->claimed[$table][(int) $found->id])) {
                    return $found;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> column => value to write */
    private function changes(string $table, array $here, array $target, array $later): array
    {
        $out = [];
        $keepReceipt = $table === 'payout_list_items' && (int) $target['is_received'] === 1 && (int) $here['is_received'] === 0;
        $keepReceipt && $this->note('payout_list_items: received here but not on the site, the receipt was kept');
        foreach ($here as $column => $value) {
            if (in_array($column, SiteTables::STAMPS, true) || in_array($column, $later, true) || self::same($value, $target[$column])
                || ($keepReceipt && in_array($column, SiteTables::RECEIPT, true)) || ($value === null && in_array($column, SiteTables::KEEP_WHEN_EMPTY, true))) {
                continue;
            }
            $out[$column] = $value;
        }

        return $out;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if ((string) $a === (string) $b) {
            return true;
        }
        // The same JSON may come back with other spaces or another order of keys.
        $x = is_string($a) && preg_match('/\A[\[{]/', $a) === 1 ? json_decode($a, true) : null;
        $y = is_string($b) && preg_match('/\A[\[{]/', $b) === 1 ? json_decode($b, true) : null;

        return is_array($x) && is_array($y) && $x == $y;
    }

    private static function plain(mixed $value): string
    {
        return mb_substr((string) $value, 0, 300);
    }

    /** The answers of a filled form, all together. @return bool whether they were the same */
    private function answers(string $table, array $item, int $id, bool $write): bool
    {
        if ($table !== 'form_submissions') {
            return true;
        }
        $want = [];
        foreach ($item['answers'] as [$question, $value]) {
            $want[] = [$this->map['form_questions'][$question] ?? throw new \RuntimeException("Question $question of a filled form was not restored."), $value];
        }
        $have = DB::table('form_answers')->where('form_submission_id', $id)->orderBy('id')->get(['form_question_id', 'value'])->map(fn ($a) => [(int) $a->form_question_id, $a->value])->all();
        $sort = function (array $list): array {
            usort($list, fn ($a, $b) => $a <=> $b);

            return $list;
        };
        if ($sort($want) === $sort($have)) {
            return true;
        }
        if ($write) {
            DB::table('form_answers')->where('form_submission_id', $id)->delete();
            foreach (array_chunk($want, 500) as $chunk) {
                DB::table('form_answers')->insert(array_map(fn ($a) => ['center_id' => $this->person('centers', (int) $item['row']['center_id']), 'form_submission_id' => $id, 'form_question_id' => $a[0], 'value' => $a[1],
                    'created_at' => $item['row']['created_at'], 'updated_at' => $item['row']['updated_at']], $chunk));
            }
        }

        return false;
    }

    // What points further on -----------------------------------------------------------------------------------------

    private function queue(string $table, array $later, array $row, int $id, bool $write): void
    {
        foreach ($later as $column) {
            $this->later[] = ['table' => $table, 'column' => $column, 'id' => $id, 'value' => $row[$column], 'write' => $write];
        }
    }

    private function finishLater(): void
    {
        foreach ($this->later as $l) {
            $value = $l['value'];
            if ($value !== null) {
                $value = $l['column'] === 'audience_criteria' ? $this->criteria((string) $value) : ($this->map[$l['table']][$value] ?? null);
            }
            $now = DB::table($l['table'])->where('id', $l['id'])->value($l['column']);
            if (self::same($value, $now)) {
                continue;
            }
            $l['write'] ? DB::table($l['table'])->where('id', $l['id'])->update([$l['column'] => $value]) : $this->counts[$l['table']]['differs']++;
        }
    }

    /** The filters a distribution chose its families by: areas, criterion and earlier distributions have other numbers here. */
    private function criteria(string $json): string
    {
        $f = json_decode($json, true) ?: [];
        $lost = 0;
        $areas = $others = [];
        foreach ($f['areas'] ?? [] as $id) {
            $old = $this->people['areas'][$id] ?? null;
            $new = $old === null ? null : DB::table('areas')->where('name_ar', $old['name_ar'])->when($old['center_id'], fn ($q, $c) => $q->where('center_id', $this->person('centers', (int) $c)))->value('id');
            $new === null ? $lost++ : $areas[] = (int) $new;
        }
        foreach ($f['exclude'] ?? [] as $id) {
            $new = $this->map['distributions'][$id] ?? null;
            $new === null ? $lost++ : $others[] = $new;
        }
        if (isset($f['criterion_id'])) {
            $old = $this->people['eligibility_criteria'][$f['criterion_id']] ?? null;
            $program = $old === null || $old['program_id'] === null ? null : ($this->map['programs'][$old['program_id']] ?? null);
            $new = $old === null ? null : DB::table('eligibility_criteria')->where('year', $old['year'])->where('name_ar', $old['name_ar'])->where('program_id', $program)->value('id');
            $new === null && $lost++;
            $f['criterion_id'] = $new === null ? null : (int) $new;
        }
        $lost === 0 || $this->note('distributions: a filter (area, criterion or earlier distribution) is not here and was left out; the chosen families are not affected');

        return json_encode(array_intersect_key(['areas' => $areas, 'exclude' => $others], $f) + $f, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function familyExtras(array $rows): void
    {
        $this->counts['family_extras'] = ['added' => 0, 'changed' => 0, 'there' => 0, 'before' => 0, 'differs' => 0, 'left' => 0];
        foreach ($rows as $row) {
            $id = $this->person('families', (int) $row['id']);
            if ($id === null) {
                $this->problem('family_extras: its families '.($this->people['families'][$row['id']]['code'] ?? '?').' cannot be found here');
                $this->counts['family_extras']['left']++;

                continue;
            }
            $now = (array) DB::table('families')->where('id', $id)->first(SiteTables::FAMILY_ONLY_HERE);
            $write = array_filter(array_intersect_key($row, $now), fn ($value, $column) => $value !== null && $now[$column] === null, ARRAY_FILTER_USE_BOTH);
            if (isset($write['qr_token']) && DB::table('families')->where('qr_token', $write['qr_token'])->exists()) {
                unset($write['qr_token']);
                $this->note('family_extras: a card code already belongs to another family and was left out');
            }
            $write === [] || DB::table('families')->where('id', $id)->update($write);
            $this->counts['family_extras'][$write === [] ? 'there' : 'changed']++;
        }
    }

    /** The follow-up dates of desktop complaints; one given here meanwhile stays. */
    private function complaintDates(array $rows): void
    {
        $this->counts['complaint_extras'] = ['added' => 0, 'changed' => 0, 'there' => 0, 'before' => 0, 'differs' => 0, 'left' => 0];
        foreach ($rows as $row) {
            $id = $this->person('complaints', (int) $row['id']);
            if ($id === null) {
                $this->problem('complaint_extras: the complaint with desktop number '.($this->people['complaints'][$row['id']]['legacy_id'] ?? '?').' cannot be found here');
                $this->counts['complaint_extras']['left']++;

                continue;
            }
            $done = DB::table('complaints')->where('id', $id)->whereNull('follow_up_on')->update(['follow_up_on' => $row['follow_up_on']]);
            $this->counts['complaint_extras'][$done > 0 ? 'changed' : 'there']++;
        }
    }

    // Finding people again ------------------------------------------------------------------------------------------

    /** Centers, accounts, families, people, visits and complaints: the id here of the saved one, or null. */
    private function person(string $table, int $id): ?int
    {
        if (! array_key_exists($id, $this->map[$table] ?? [])) {
            $old = $this->people[$table][$id] ?? null;
            $this->map[$table][$id] = $old === null ? null : match ($table) {
                'centers' => $this->id(DB::table('centers')->where('code', $old['code'])->value('id')),
                'accounts' => $this->id(DB::table('accounts')->where('username', $old['username'])->value('id')),
                'families' => $this->family($old),
                'people' => $this->member($old),
                default => $old['legacy_id'] === null ? null : $this->id(DB::table($table)->where('legacy_id', $old['legacy_id'])->value('id')),
            };
        }

        return $this->map[$table][$id];
    }

    private function id(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    private function byLegacy(string $table, int $center, int $legacy): ?int
    {
        return $this->id(DB::table($table)->where('center_id', $center)->where('legacy_id', $legacy)->value('id'));
    }

    /** The code alone is not enough: the desktop may have given it to another family since. */
    private function family(array $old): ?int
    {
        $center = $this->person('centers', (int) $old['center_id']);
        if ($old['legacy_id'] !== null) {
            return $this->byLegacy('families', (int) $center, $old['legacy_id']);
        }
        foreach ($old['source_refs'] ?? [] as $ref) {
            $found = DB::table('form_submissions')->where('center_id', $center)->where('source_ref', $ref)->distinct()->pluck('family_id');
            if ($found->count() === 1) {
                return (int) $found[0];
            }
        }
        $numbers = array_values(array_filter(array_map(fn ($m) => ltrim((string) $m[0], '0'), $old['members'] ?? []), fn ($n) => strlen($n) > 5));
        if ($numbers !== []) {
            $found = DB::table('people as p')->join('family_members as m', 'm.person_id', '=', 'p.id')->join('families as f', 'f.id', '=', 'm.family_id')->where('p.center_id', $center)
                ->whereIn('p.national_number', array_merge($numbers, ...array_map(fn ($n) => ['0'.$n, '00'.$n], $numbers)))
                ->whereNull('p.deleted_at')->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('f.deleted_at')->distinct()->pluck('m.family_id');
            if ($found->count() === 1) {
                return (int) $found[0];
            }
        }
        $same = DB::table('families')->where('center_id', $center)->where('code', $old['code'])->whereNull('deleted_at')->value('id');
        if ($same === null) {
            return null;
        }
        $names = DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.family_id', $same)->whereNull('m.deleted_at')->whereNull('p.deleted_at')->get(['p.first_name', 'p.last_name']);
        [, $first, $last] = $old['members'][0] ?? [null, null, null];

        return $first !== null && $names->contains(fn ($p) => $p->first_name === $first && $p->last_name === $last) ? (int) $same : null;
    }

    private function member(array $old): ?int
    {
        if ($old['legacy_id'] !== null) {
            return $this->byLegacy('people', (int) $this->person('centers', (int) $old['center_id']), $old['legacy_id']);
        }
        $family = isset($old['family_id']) ? $this->person('families', (int) $old['family_id']) : null;
        $found = $family === null ? collect() : DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->where('m.family_id', $family)->whereNull('m.deleted_at')->whereNull('p.deleted_at')
            ->where('p.first_name', $old['first_name'])->where('p.last_name', $old['last_name'])->where('p.birth_date', $old['birth_date'])->distinct()->pluck('p.id');

        return $found->count() === 1 ? (int) $found[0] : null;
    }

    // Keeping track -------------------------------------------------------------------------------------------------

    /** Only the files of rows that were brought back are put back. */
    private function want(array $spec, array $values): void
    {
        foreach ($spec['files'] ?? [] as $column) {
            if (($values[$column] ?? null) !== null) {
                $this->paths[$values[$column]] = true;
            }
        }
    }

    private function remember(string $source, int $id): void
    {
        DB::table('restored_site_rows')->insert(['source' => $source, 'target_id' => $id, 'created_at' => now()]);
    }

    private function record(string $table, int $id, array $row): void
    {
        if (in_array($table, ['forms', 'budgets', 'distributions'], true)) {
            $this->audit->record($this->actor->id, 'site.restored', 'succeeded', $this->map['centers'][$row['center_id']], $table, $id, [['field' => 'name', 'after' => $row['name']]]);
        }
    }

    private function problem(string $message): void
    {
        $this->problems[$message] = ($this->problems[$message] ?? 0) + 1;
    }

    private function note(string $message): void
    {
        $this->notes[$message] = ($this->notes[$message] ?? 0) + 1;
    }

    /** @param array<string, string> $files path => sha256 @param list<string> $copied */
    private function files(array $files, bool $dry, array &$copied): void
    {
        $disk = Storage::disk('local');
        foreach ($files as $path => $hash) {
            if ($disk->exists($path)) {
                hash_file('sha256', $disk->path($path)) === $hash || $this->problem("another file is already at $path");

                continue;
            }
            if ($dry) {
                continue;
            }
            $copied[] = $path;
            $stream = fopen("$this->folder/files/$path", 'rb');
            $disk->put($path, $stream) && hash_file('sha256', $disk->path($path)) === $hash || throw new \RuntimeException("Could not put $path back.");
            is_resource($stream) && fclose($stream);
        }
        $this->counts['files'] = ['added' => $dry ? count(array_filter(array_keys($files), fn ($p) => ! $disk->exists($p))) : count($copied), 'changed' => 0, 'there' => 0, 'before' => 0, 'differs' => 0, 'left' => 0];
        $this->counts['files']['there'] = count($files) - $this->counts['files']['added'];
    }
}
