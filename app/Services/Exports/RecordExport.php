<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Models\Account;
use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Services\Families\FamilyService;
use App\Services\FamilyScreens\Workspace;
use App\Services\Forms\FamilyForms;
use App\Services\Payouts\PayoutReceipts;
use App\Services\People\PersonProfile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The whole file of one family or person as an Excel workbook (a sheet per section) or a printable PDF page. Every section is read
 * through the same services as the screen, so contacts and sections the account may not see stay out. Needs reports.export in the
 * center; every attempt is audited as exports.record.
 */
final class RecordExport
{
    public const EVENT = 'exports.record';

    public const TYPES = ['family', 'person'];

    public function __construct(private AccountAccess $access, private AccountAuditTrail $audit, private SpreadsheetWriter $writer) {}

    public function download(Account $actor, string $type, int $center, int $id, string $format): StreamedResponse
    {
        abort_unless(in_array($type, self::TYPES, true) && in_array($format, ['xlsx', 'pdf'], true), 404);
        AccountAccess::forget();
        if (! $this->access->check($actor, $center, 'reports.export')) {
            $this->audit->record($actor->id, self::EVENT, 'denied', $center);
            abort(403);
        }
        [$title, $name, $sheets] = $type === 'family' ? $this->family($actor, $center, $id) : $this->person($actor, $center, $id);
        $this->audit->record($actor->id, self::EVENT, 'succeeded', $center, $type === 'family' ? 'families' : 'people', $id,
            [['field' => 'format', 'after' => $format]]);

        return $this->writer->streamWorkbook($name, $sheets, app()->getLocale() === 'ar', $format, $title);
    }

    /** @return array{0: string, 1: string, 2: list<array<string, mixed>>} title, file name, sheets */
    private function family(Account $actor, int $center, int $id): array
    {
        $profile = app(FamilyService::class)->profile($actor, $center, $id);
        $family = $profile['family'];
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';
        $labels = [
            'denomination_id' => DB::table('denominations')->where('id', $family['denomination_id'])->value($name),
            'area_id' => DB::table('areas')->where('center_id', $center)->where('id', $family['area_id'])->value($name),
        ];
        $basics = [];
        foreach (['code', 'booklet_number', 'denomination_id', 'area_id', 'address', 'building_no', 'floor', 'mobile', 'mobile_2', 'landline', 'lives_with_other_family', 'notes', 'partner_notes'] as $field) {
            if (! $profile['can_view_contacts'] && in_array($field, ['mobile', 'mobile_2', 'landline'], true)) {
                continue;
            }
            $value = array_key_exists($field, $labels) ? $labels[$field] : $family[$field];
            $basics[] = [__('families.fields.'.$field), $field === 'lives_with_other_family' ? (bool) $value : $value];
        }
        $sheets = [$this->pairs(__('family-ui.basics'), $basics)];

        $workspace = app(Workspace::class);
        $tabs = $workspace->tabs($actor, $center);
        if (in_array('people', $tabs, true)) {
            $sheets[] = $this->sheet(__('family-ui.people'), [__('family-ui.person'), __('family-ui.relation'), __('family-ui.receiver'), __('family-ui.left')],
                $workspace->all($actor, $center, $id, 'people')->map(fn ($r) => [trim($r->first_name.' '.$r->father_name.' '.$r->last_name), $r->relation, (bool) $r->is_receiver, $r->left_on]));
        }
        if (in_array('visits', $tabs, true)) {
            $sheets[] = $this->sheet(__('family-ui.visits'), [__('family-ui.type'), __('family-ui.state'), __('visits.fields.scheduled_on'), __('visits.fields.visited_on')],
                $workspace->all($actor, $center, $id, 'visits')->map(fn ($r) => [$r->type, __('family-ui.status_'.$r->state), $r->scheduled_on, $r->visited_on]));
        }
        if (in_array('forms', $tabs, true)) {
            $sheets[] = $this->sheet(__('family-ui.forms'), [__('forms.name'), __('forms.filled_on'), __('forms.person'), __('forms.question'), __('forms.answer')],
                app(FamilyForms::class)->of($actor, $center, $id)->flatMap(fn ($r) => $r->answers->map(fn ($a) => [$r->form_name, substr($r->filled_on, 0, 10), $r->person_name, $a->question,
                    implode('، ', array_map(fn ($v) => FamilyForms::text($a->type, $v), $a->values))])));
        }
        if (in_array('payouts', $tabs, true)) {
            $sheets[] = $this->sheet(__('family-ui.payouts'), [__('family-ui.payouts'), __('family-ui.date'), __('family-ui.members'), __('family-ui.amount'), __('family-ui.received'), __('finance.x_proxy')],
                $workspace->all($actor, $center, $id, 'payouts')->map(fn ($r) => [$r->name, $r->distributed_on ? substr($r->distributed_on, 0, 7) : null, $r->members_count, $r->amount,
                    __($r->is_received ? 'family-ui.received' : 'family-ui.not_received'), PayoutReceipts::proxyText($r)]));
        }
        if (in_array('complaints', $tabs, true)) {
            $sheets[] = $this->sheet(__('family-ui.complaints'), [__('family-ui.date'), __('family-ui.description'), __('family-ui.state')],
                $workspace->all($actor, $center, $id, 'complaints')->map(fn ($r) => [$r->received_on, $r->description, __('family-ui.status_'.$r->status)]));
        }

        return [__('family-ui.file').' '.$family['code'], 'family-'.$id, $sheets];
    }

    /** @return array{0: string, 1: string, 2: list<array<string, mixed>>} */
    private function person(Account $actor, int $center, int $id): array
    {
        $profile = app(PersonProfile::class)->show($actor, $center, $id);
        $p = $profile['person'];
        $field = fn (string $key) => __('people.fields.'.$key);
        $basics = [
            [$field('name'), $profile['name']], [$field('name_en'), $profile['name_en']], [$field('birth_date'), $p['birth_date']], [$field('age'), $profile['age']],
            [$field('sex'), $p['sex'] ? __('people.sex.'.$p['sex']) : null], [$field('nationality_id'), $profile['nationality']],
        ];
        if ($profile['can']['view_contacts']) {
            $basics[] = [$field('national_number'), $p['national_number']];
        }
        $basics[] = [$field('notes'), $p['notes']];

        $sheets = [
            $this->pairs(__('family-ui.basics'), $basics),
            $this->sheet(__('people.sections.memberships'), [$field('family_code'), $field('relation_id'), $field('is_receiver'), $field('joined_on'), $field('left_on')],
                array_map(fn ($m) => [$m['code'], $m['relation'], $m['is_receiver'], $m['joined_on'], $m['left_on']], $profile['memberships'])),
            $this->sheet(__('people.sections.status_history'), [$field('recorded_on'), $field('family_code'), $field('person_status_id'), $field('status_year'), $field('residence_id'), $field('support_amount'), $field('support_period_id'), $field('support_note')],
                array_map(fn ($s) => [$s['recorded_on'], $s['code'], $s['status'], $s['year'], $s['residence'], $s['support_amount'], $s['support_period'], $s['support_note']], $profile['statuses'])),
            $this->sheet(__('people.sections.marital_history'), [$field('recorded_on'), $field('marital_status_id')],
                array_map(fn ($m) => [$m['recorded_on'], $m['status']], $profile['marital'])),
            $this->sheet(__('people.sections.education'), [$field('education_level_id'), $field('education_type_id'), $field('education_field_id'), $field('note')],
                array_map(fn ($e) => [$e['level'], $e['type'], $e['field'], $e['note']], array_values($profile['educations']))),
            $this->sheet(__('people.sections.work'), [$field('visited_on'), $field('kind'), $field('position'), $field('place'), $field('wage'), $field('note')],
                array_map(fn ($w) => [$w['visited_on'], $w['kind'], $w['position'], $w['place'], $w['wage'], $w['note']], $profile['work'])),
            $this->sheet(__('people.sections.health'), [$field('visited_on'), $field('disease'), $field('degree'), $field('note')],
                array_map(fn ($d) => [$d['visited_on'], $d['disease'], $d['degree'], $d['note']], $profile['health'])),
        ];

        return [$profile['name'] ?: '#'.$id, 'person-'.$id, $sheets];
    }

    /** @param  list<array{0: string, 1: mixed}>  $rows */
    private function pairs(string $title, array $rows): array
    {
        return $this->sheet($title, [__('tables.field'), __('tables.value')], $rows);
    }

    private function sheet(string $title, array $headings, iterable $rows): array
    {
        return ['sheet' => $title, 'headings' => $headings, 'rows' => $rows];
    }
}
