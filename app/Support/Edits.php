<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\People\PersonLabels;
use Illuminate\Support\Facades\DB;

/**
 * R13: two people edit the same record. merge() joins what the form showed when it was opened, what the record holds now and what was
 * typed: a field only one of them changed keeps that change, and a field both changed differently is a clash, which keeps what was
 * typed and is reported. Rows of a table are matched by their id, so nobody's added or changed row is lost.
 */
final class Edits
{
    private const TABLES = [
        'area_id' => 'areas', 'denomination_id' => 'denominations', 'city_id' => 'cities', 'nationality_id' => 'nationalities', 'relation_id' => 'relations',
        'person_status_id' => 'person_statuses', 'residence_id' => 'residences', 'support_source_id' => 'aid_sources', 'support_period_id' => 'aid_periods',
        'marital_status_id' => 'marital_statuses', 'education_level_id' => 'education_levels', 'education_type_id' => 'education_types', 'education_field_id' => 'education_fields',
        'visit_type_id' => 'visit_types', 'visitor_1' => 'visitors', 'visitor_2' => 'visitors', 'home_type_id' => 'home_types', 'home_denomination_id' => 'denominations',
        'living_room_status_id' => 'living_room_statuses', 'bed_status_id' => 'bed_statuses', 'relatives_support_relation_id' => 'relations', 'relatives_support_period_id' => 'aid_periods',
        'aid_source_id' => 'aid_sources', 'aid_period_id' => 'aid_periods', 'asset_type_id' => 'asset_types', 'income_type_id' => 'income_types', 'disease_id' => 'diseases',
        'work_kind_id' => 'work_kinds', 'work_position_id' => 'work_positions', 'work_sector_id' => 'work_sectors', 'employment_type_id' => 'employment_types',
        'experience_level_id' => 'experience_levels', 'work_place_id' => 'work_places', 'program_id' => 'programs', 'funder_partner_id' => 'partners',
    ];

    /** Lists with one name only. */
    private const NAMED = ['payout_scale_id' => 'payout_scales', 'kit_id' => 'kits'];

    private const WORDS = [
        'kind' => 'distributions.kinds.', 'currency' => 'budgets.currencies.',
        'sex' => 'people.sex.', 'state' => 'visits.states.', 'within_criteria' => 'complaints.within.', 'ownership_status' => 'survey.options.ownership.',
        'usage' => 'survey.options.usage.', 'frequency' => 'survey.options.frequency.', 'fuel_frequency' => 'survey.options.frequency.', 'severity' => 'survey.person.severity.',
    ];

    /**
     * @param  array<int|string, mixed>  $seen  the form as it was opened
     * @param  array<int|string, mixed>  $now  the record as it is now
     * @param  array<int|string, mixed>  $mine  the form as it was typed
     * @return array{form: array<int|string, mixed>, clashes: array<string, array{theirs: mixed, mine: mixed, row: bool}>} clashes by path in the form
     */
    public static function merge(array $seen, array $now, array $mine, string $at = ''): array
    {
        $form = $clashes = [];
        foreach ($mine as $key => $typed) {
            [$old, $new, $path] = [$seen[$key] ?? null, $now[$key] ?? null, $at.$key];
            $sides = array_filter([$old, $new, $typed], 'is_array');
            if (array_filter($sides, self::isRows(...)) !== []) {
                $part = self::rows($old ?? [], $new ?? [], $typed ?? [], $path.'.');
            } elseif (array_filter($sides, fn ($s) => ! array_is_list($s)) !== []) {
                $part = self::merge($old ?? [], $new ?? [], $typed ?? [], $path.'.');
            } else {
                $form[$key] = $typed;
                if (self::same($old, $new) || self::same($new, $typed)) {
                    continue;
                }
                if (self::same($old, $typed)) {
                    $form[$key] = $new ?? (is_array($typed) ? [] : '');
                } else {
                    $clashes[$path] = ['theirs' => $new, 'mine' => $typed, 'row' => false];
                }

                continue;
            }
            $form[$key] = $part['form'];
            $clashes += $part['clashes'];
        }

        return ['form' => $form, 'clashes' => $clashes];
    }

    private static function isRows(array $value): bool
    {
        return $value !== [] && array_is_list($value) && is_array($value[0]);
    }

    /** @return array{form: list<array<string, mixed>>, clashes: array<string, array{theirs: mixed, mine: mixed, row: bool}>} */
    private static function rows(array $seen, array $now, array $mine, string $at): array
    {
        $byId = fn (array $rows) => collect($rows)->filter(fn ($r) => (string) ($r['id'] ?? '') !== '')->keyBy(fn ($r) => (string) $r['id'])->all();
        [$old, $typed] = [$byId($seen), $byId($mine)];
        $form = $clashes = [];
        foreach ($byId($now) as $id => $row) {
            if (isset($typed[$id])) {
                $part = self::merge($old[$id] ?? $row, $row, $typed[$id], $at.count($form).'.');
                $form[] = $part['form'];
                $clashes += $part['clashes'];
            } elseif (! isset($old[$id])) {
                $form[] = $row; // added by the other person
            } elseif (! self::sameRow($old[$id], $row)) {
                $clashes[$at.count($form)] = ['theirs' => null, 'mine' => null, 'row' => true]; // removed here, changed there: it stays
                $form[] = $row;
            }
        }
        $kept = $byId($now);
        foreach ($mine as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                $form[] = $row;
            } elseif (! isset($kept[$id]) && ! self::sameRow($old[$id] ?? [], $row)) {
                $form[] = ['id' => ''] + $row; // removed there, changed here: it comes back as a new row
            }
        }

        return ['form' => $form, 'clashes' => $clashes];
    }

    private static function sameRow(array $a, array $b): bool
    {
        $flat = fn (array $row) => array_filter(array_map(self::plain(...), collect($row)->dot()->all()), fn ($v) => $v !== '');
        [$a, $b] = [$flat($a), $flat($b)];
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    private static function same(mixed $a, mixed $b): bool
    {
        return self::plain($a) === self::plain($b);
    }

    private static function plain(mixed $value): string
    {
        if (is_array($value)) {
            $value = array_map(self::plain(...), $value);
            sort($value);

            return $value === [] ? '' : (string) json_encode($value);
        }

        return is_bool($value) ? ($value ? '1' : '0') : trim((string) $value);
    }

    /** A value of a form as people read it. */
    public static function text(string $field, mixed $value): string
    {
        if (is_array($value)) {
            return implode(__('visits.comma'), $value) ?: '—';
        }
        if ($value === null || $value === '') {
            return '—';
        }
        if (isset(self::TABLES[$field])) {
            $row = DB::table(self::TABLES[$field])->where('id', (int) $value)->first(['name_ar', 'name_en']);

            return $row === null ? '—' : (string) ($field === 'person_status_id' ? PersonLabels::status($row->name_ar, $row->name_en) : PersonLabels::name($row->name_ar, $row->name_en));
        }
        if (isset(self::NAMED[$field])) {
            return (string) (DB::table(self::NAMED[$field])->where('id', (int) $value)->value('name') ?? '—');
        }
        if (isset(self::WORDS[$field])) {
            return __(self::WORDS[$field].$value);
        }
        if (is_bool($value) || preg_match('/\A(is|has|receives)_|\A(lives_with_other_family|visit_suitable)\z/', $field) === 1) {
            return __((bool) (int) $value ? 'tables.yes' : 'tables.no');
        }

        return (string) $value;
    }

    /** Who changed a record last, and when. @return array{name: string, at: string}|null */
    public static function lastBy(string $type, int $id): ?array
    {
        $row = DB::table('account_audit_events as e')->leftJoin('accounts as a', 'a.id', '=', 'e.account_id')->where('e.subject_type', $type)->where('e.subject_id', $id)
            ->where('e.outcome', 'succeeded')->whereNotNull('e.details')->orderByDesc('e.id')->first(['a.name', 'e.occurred_at']);

        return $row === null ? null : ['name' => (string) $row->name, 'at' => substr((string) $row->occurred_at, 0, 16)];
    }
}
