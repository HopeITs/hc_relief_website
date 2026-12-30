<?php

namespace App\Services\SiteSave;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Writes what the team entered on the site into a private folder before the desktop data is loaded again: one JSON file per table, the
 * files they point to, and enough about each family, person and account to find it in the new data, where the inner numbers differ.
 * It reads one moment of the database and changes nothing. The folder holds beneficiary data: it never leaves private storage.
 */
final class SiteSaver
{
    /** @var list<string> */
    public array $warnings = [];

    /** @var array<string, array<int, true>> table => ids that saved rows point to */
    private array $needed = [];

    /** @var array<string, string> path => sha256 */
    private array $files = [];

    /** @return array<string, array<string, int>> table => rows entered here, rows changed here */
    public function save(string $folder): array
    {
        File::ensureDirectoryExists($folder);
        if (File::files($folder) !== [] || File::directories($folder) !== []) {
            throw new \RuntimeException('That folder is not empty.');
        }
        $counts = $hashes = [];
        DB::transaction(function () use ($folder, &$counts, &$hashes) {
            foreach (SiteTables::TABLES as $table => $spec) {
                $rows = $this->rows($table, $spec);
                $kinds = array_count_values(array_column($rows, 'kind'));
                $counts[$table] = ['new' => $kinds['new'] ?? 0, 'edited' => $kinds['edited'] ?? 0];
                $hashes[$table] = $this->write($folder, $table, $rows);
                foreach ($spec['files'] ?? [] as $column) {
                    foreach ($rows as $row) {
                        $this->copy($folder, $table, $row['row'][$column] ?? null);
                    }
                }
            }
            $extras = DB::table('families')->whereNull('deleted_at')->where(function ($q) {
                foreach (SiteTables::FAMILY_ONLY_HERE as $column) {
                    $q->orWhereNotNull($column);
                }
            })->orderBy('id')->get(['id', ...SiteTables::FAMILY_ONLY_HERE])->map(fn ($r) => (array) $r)->all();
            $this->need('families', array_column($extras, 'id'));
            $hashes['family_extras'] = $this->write($folder, 'family_extras', $extras);
            $counts['family_extras'] = ['new' => count($extras), 'edited' => 0];
            // The follow-up date of a desktop complaint; a complaint entered on the site is among what is not covered.
            $dates = DB::table('complaints')->whereNull('deleted_at')->whereNotNull('legacy_id')->whereNotNull('follow_up_on')->orderBy('id')->get(['id', 'follow_up_on'])->map(fn ($r) => (array) $r)->all();
            $this->need('complaints', array_column($dates, 'id'));
            $hashes['complaint_extras'] = $this->write($folder, 'complaint_extras', $dates);
            $counts['complaint_extras'] = ['new' => count($dates), 'edited' => 0];
            foreach ($this->people() as $name => $list) {
                $hashes[$name] = $this->write($folder, $name, $list);
            }
            $this->notCovered();
        });
        File::put($folder.'/save.json', json_encode(['saved_at' => now()->toDateTimeString(), 'counts' => $counts, 'hashes' => $hashes, 'files' => $this->files], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $counts;
    }

    /** @return list<array{kind: string, row: array<string, mixed>, answers?: list<array{0: int, 1: string}>}> */
    private function rows(string $table, array $spec): array
    {
        $shared = $spec['shared'] ?? false;
        $query = DB::table($table)->orderBy('id');
        $legacy = ! $shared && ! ($spec['site'] ?? false) && ! in_array($table, ['forms', 'form_questions', 'form_submissions'], true);
        if ($legacy && ! ($spec['all'] ?? false)) {
            $query->where(fn ($q) => $q->whereNull('legacy_id')->orWhereNotNull('updated_by'));
        }
        $out = [];
        foreach ($query->get() as $row) {
            $row = (array) $row;
            $byStaff = ($row['created_by'] ?? null) !== null || ($row['updated_by'] ?? null) !== null;
            $kind = match (true) {
                $shared => 'shared',
                ($spec['global'] ?? false) || ($spec['site'] ?? false) => 'new',
                ($row['legacy_id'] ?? null) !== null => $row['updated_by'] === null ? 'known' : 'edited',
                default => $byStaff ? 'new' : 'known',
            };
            foreach (array_keys($row) as $column) {
                if (str_ends_with($column, '_guard')) {
                    unset($row[$column]);
                }
            }
            if (! $shared) {
                ($spec['global'] ?? false) || $this->need('centers', [$row['center_id']]);
                foreach (($spec['refs'] ?? []) + array_fill_keys(SiteTables::ACCOUNTS, 'accounts') as $column => $to) {
                    if (($row[$column] ?? null) !== null) {
                        $this->need($to, [$row[$column]]);
                    }
                }
            }
            $out[] = ['kind' => $kind, 'row' => $row];
        }
        if ($table === 'form_submissions') {
            $answers = DB::table('form_answers')->orderBy('id')->get(['form_submission_id', 'form_question_id', 'value'])->groupBy('form_submission_id');
            foreach ($out as $i => $item) {
                $out[$i]['answers'] = ($answers[$item['row']['id']] ?? collect())->map(fn ($a) => [(int) $a->form_question_id, $a->value])->values()->all();
            }
        }

        return $out;
    }

    private function need(string $table, array $ids): void
    {
        foreach ($ids as $id) {
            $this->needed[$table][(int) $id] = true;
        }
    }

    /** What finds the centers, accounts, families, people, visits, complaints, areas and criteria again. @return array<string, array<int, array<string, mixed>>> */
    private function people(): array
    {
        $get = function (string $table, array $columns): array {
            $out = [];
            foreach (array_chunk(array_keys($this->needed[$table] ?? []), 1000) as $ids) {
                foreach (DB::table($table)->whereIn('id', $ids)->get(['id', ...$columns]) as $row) {
                    $out[(int) $row->id] = array_diff_key((array) $row, ['id' => 1]);
                }
            }

            return $out;
        };
        $visits = $get('visits', ['legacy_id']);
        $complaints = $get('complaints', ['legacy_id']);
        $people = $get('people', ['center_id', 'legacy_id', 'national_number', 'first_name', 'father_name', 'last_name', 'birth_date']);
        foreach (array_chunk(array_keys($people), 1000) as $ids) {
            foreach (DB::table('family_members')->whereIn('person_id', $ids)->whereNull('deleted_at')->orderBy('id')->get(['person_id', 'family_id']) as $m) {
                $people[(int) $m->person_id]['family_id'] = (int) $m->family_id;
                $this->need('families', [$m->family_id]);
            }
        }
        $families = $get('families', ['center_id', 'legacy_id', 'code']);
        foreach (array_chunk(array_keys($families), 1000) as $ids) {
            foreach (DB::table('form_submissions')->whereIn('family_id', $ids)->whereNotNull('source_ref')->get(['family_id', 'source_ref']) as $s) {
                $families[(int) $s->family_id]['source_refs'][] = $s->source_ref;
            }
            foreach (DB::table('family_members as m')->join('people as p', 'p.id', '=', 'm.person_id')->whereIn('m.family_id', $ids)->whereNull('m.deleted_at')->whereNull('m.left_on')->whereNull('p.deleted_at')
                ->orderByDesc('m.is_receiver')->orderBy('m.id')->get(['m.family_id', 'p.national_number', 'p.first_name', 'p.last_name']) as $m) {
                $families[(int) $m->family_id]['members'][] = [$m->national_number, $m->first_name, $m->last_name];
            }
        }

        return ['centers' => $get('centers', ['code']), 'accounts' => $get('accounts', ['username']), 'families' => $families, 'people' => $people, 'visits' => $visits, 'complaints' => $complaints,
            'areas' => DB::table('areas')->get(['id', 'center_id', 'name_ar'])->keyBy('id')->map(fn ($r) => (array) $r)->all(),
            'eligibility_criteria' => DB::table('eligibility_criteria')->get(['id', 'program_id', 'year', 'name_ar'])->keyBy('id')->map(fn ($r) => (array) $r)->all()];
    }

    private function write(string $folder, string $name, array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        File::put("$folder/$name.json", $json) === strlen($json) || throw new \RuntimeException("Could not write $name.json.");

        return hash('sha256', $json);
    }

    private function copy(string $folder, string $table, ?string $path): void
    {
        if ($path === null || isset($this->files[$path])) {
            return;
        }
        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            $this->warnings[] = "$table: the file $path is recorded but not on the disk.";

            return;
        }
        File::ensureDirectoryExists(dirname("$folder/files/$path"));
        $hash = hash_file('sha256', $disk->path($path));
        if (! File::copy($disk->path($path), "$folder/files/$path") || hash_file('sha256', "$folder/files/$path") !== $hash) {
            throw new \RuntimeException("Could not copy $path.");
        }
        $this->files[$path] = $hash;
    }

    /** Entered on the site too, but not part of this save: said out loud, so nobody finds out after the reload. */
    private function notCovered(): void
    {
        $surveyed = DB::table('form_submissions')->whereNotNull('source_ref')->select('family_id');
        foreach (['families', 'visits', 'complaints'] as $table) {
            $new = DB::table($table)->whereNull('legacy_id')->whereNull('deleted_at')->whereNotIn($table === 'families' ? 'id' : 'family_id', $surveyed)->count();
            $edited = DB::table($table)->whereNotNull('legacy_id')->whereNotNull('updated_by')->count();
            if ($new + $edited > 0) {
                $this->warnings[] = "NOT in this save: $table, $new entered and $edited changed on the site.";
            }
        }
    }
}
