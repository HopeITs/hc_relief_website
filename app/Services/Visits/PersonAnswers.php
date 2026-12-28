<?php

namespace App\Services\Visits;

use App\Services\People\PersonLabels;
use Illuminate\Support\Facades\DB;

/** The answered questions of one person on one visit as text, in the order of the questionnaire: what FamilySurvey::summary() is for a family. */
final class PersonAnswers
{
    use SurveyValues;

    /** @var array<string, array<int, object>> */
    private array $lists = [];

    /**
     * @param  array  $data  what PersonSurvey::load() returns
     * @return array<string, array<string, string>> section => label => value
     */
    public function summary(array $data): array
    {
        $out = [];
        foreach (PersonSurvey::SECTIONS as $section) {
            $rows = [];
            foreach (PersonSurvey::FIELDS[$section] ?? [] as $column => $kind) {
                $rows[__('survey.person.fields.'.$column)] = $this->say($kind, $data['record'][$column] ?? null);
            }
            if ($section === 'needs') {
                $rows = [__('survey.person.sections.needs') => implode('، ', array_map(fn ($id) => $this->name('need_types', $id), $data['needs'])) ?: null] + $rows;
            }
            if ($section === 'notes') {
                foreach (PersonSurvey::KEPT as $column) {
                    $rows[__('survey.person.fields.'.$column)] = $this->say('text', $data['record'][$column] ?? null);
                }
            }
            foreach (PersonSurvey::SLOTS as $key => [$table, , $of, $fields]) {
                if ($of === $section) {
                    // The same word can be an expense and an aid ("milk"), so the health ones say which.
                    $kind = $section === 'health' ? ' · '.__($table === 'visit_aids' ? 'survey.person.aids' : 'survey.person.expenses') : '';
                    $rows[__('survey.person.slots.'.$key).$kind] = $this->slot($data['slots'][$key] ?? null, $fields);
                }
            }
            $grid = $section === 'health' ? 'diseases' : $section;
            foreach ($data['grids'][$grid] ?? [] as $i => $row) {
                $rows[__('survey.person.grids.'.$grid).' '.($i + 1)] = ($grid === 'diseases' ? $this->disease($row) : $this->row($grid, $row)) ?: '—';
            }
            $rows = array_filter($rows, fn ($v) => $v !== null);
            if ($rows !== []) {
                $out[$section] = $rows;
            }
        }

        return $out;
    }

    /** "Illnesses 2": a row of a list, not a question. */
    public static function isListRow(string $label): bool
    {
        foreach (array_keys(PersonSurvey::GRIDS) as $grid) {
            if (preg_match('/^'.preg_quote(__('survey.person.grids.'.$grid), '/').' \d+$/u', $label)) {
                return true;
            }
        }

        return false;
    }

    private function row(string $grid, array $row): string
    {
        $parts = [];
        foreach (PersonSurvey::GRIDS[$grid][1] as $column => $kind) {
            if (($value = $this->say($kind, $row[$column] ?? null)) !== null) {
                $parts[] = __('survey.person.fields.'.$column).': '.$value;
            }
        }
        foreach (PersonSurvey::ROW_SLOTS[$grid] ?? [] as $key => [, , $fields]) {
            if (($value = $this->slot($row['x'][$key] ?? null, $fields, '، ')) !== null) {
                $parts[] = __('survey.person.slots.'.$key).': '.$value;
            }
        }

        return implode(' · ', $parts);
    }

    /** The illness with the words of its own scale, as the health history of the person shows it. */
    private function disease(array $row): string
    {
        $scale = $this->list('diseases')[$row['disease_id']]->severity_scale ?? null;
        $recovered = $row['is_recovered'] === null ? null : (bool) $row['is_recovered'];

        return implode(' · ', array_filter([$this->name('diseases', $row['disease_id']), PersonLabels::severity($scale, $row['severity'], $recovered),
            $scale === 'cancer' || $recovered === null ? null : __('survey.person.fields.is_recovered').' '.$this->say('bool', $recovered), $row['note']], fn ($v) => $v !== null && $v !== ''));
    }

    private function slot(?array $row, array $fields, string $between = ' · '): ?string
    {
        $parts = array_filter(array_map(fn ($f) => $this->say($this->slotKind($f), $row[$f] ?? null), $row === null ? [] : $fields), fn ($v) => $v !== null);

        return $parts === [] ? null : implode($between, $parts);
    }

    private function say(string $kind, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (true) {
            $kind === 'bool' => __((bool) $value ? 'survey.yes' : 'survey.no'),
            str_starts_with($kind, 'list:') => $this->name(substr($kind, 5), $value),
            $kind === 'frequency' => __('survey.options.frequency.'.$value),
            $kind === 'money', $kind === 'amps' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            default => (string) $value,
        };
    }

    private function list(string $table): array
    {
        return $this->lists[$table] ??= DB::table($table)->get()->keyBy('id')->all();
    }

    private function name(string $table, mixed $id): string
    {
        $row = $this->list($table)[$id] ?? null;

        return ($row === null ? null : PersonLabels::name($row->name_ar, $row->name_en)) ?? '—';
    }
}
