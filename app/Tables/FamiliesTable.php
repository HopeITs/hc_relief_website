<?php

namespace App\Tables;

use App\Services\AccountAccess;
use App\Services\Eligibility\EligibilityEvaluator;
use App\Services\Families\FamilyFlags;
use App\Support\TableTools\Column;
use App\Support\TableTools\Filter;
use App\Support\TableTools\TableDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FamiliesTable extends TableDefinition
{
    /** @var array<int, string>|null the eligible families of the account's centers with their criterion (T22), read once per list */
    private ?array $eligible = null;

    /** @return array<int, string> */
    private function eligible(): array
    {
        $user = auth()->user();

        return $this->eligible ??= app(EligibilityEvaluator::class)->eligibleMap($user, app(AccountAccess::class)->centers($user, 'families.view')->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    public function key(): string
    {
        return 'families';
    }

    public function title(): string
    {
        return 'family-ui.title';
    }

    public function capability(): string
    {
        return 'families.view';
    }

    public function centerColumn(): string
    {
        return 'f.center_id';
    }

    public function base(): Builder
    {
        return DB::table('families as f')->join('centers as c', 'c.id', '=', 'f.center_id')
            ->leftJoin('areas as a', fn ($j) => $j->on('a.id', '=', 'f.area_id')->on('a.center_id', '=', 'f.center_id'))
            ->leftJoin('denominations as d', 'd.id', '=', 'f.denomination_id')->whereNull('f.deleted_at')->select('f.id', 'f.center_id');
    }

    public function columns(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Column('code', 'families.fields.code', 'f.code', sortable: true, searchable: true),
            new Column('center', 'family-ui.center', 'c.'.$name, sortable: true),
            new Column('area', 'families.fields.area_id', 'a.'.$name, sortable: true, searchable: true),
            new Column('denomination', 'families.fields.denomination_id', 'd.'.$name, sortable: true, searchable: true),
            new Column('address', 'families.fields.address', 'f.address', searchable: true),
            new Column('mobile', 'families.fields.mobile', 'f.mobile', searchable: true, capability: 'contacts.view'),
            new Column('landline', 'families.fields.landline', 'f.landline', searchable: true, capability: 'contacts.view', visible: false),
            new Column('booklet', 'families.fields.booklet_number', 'f.booklet_number', searchable: true, visible: false),
            new Column('shared', 'families.fields.lives_with_other_family', 'f.lives_with_other_family', value: fn ($r) => (bool) $r->shared),
            new Column('eligibility', 'eligibility.column', null, visible: false, value: fn ($r) => $this->eligible()[(int) $r->id] ?? __('eligibility.outside')),
            new Column('created', 'family-ui.created', 'f.created_at', sortable: true, visible: false),
        ];
    }

    public function filters(): array
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return [
            new Filter('center', 'family-ui.center', fn ($ids) => DB::table('centers')->whereIn('id', $ids)->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.center_id', (int) $v)),
            new Filter('area', 'families.fields.area_id', fn ($ids) => DB::table('areas')->whereIn('center_id', $ids)->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.area_id', (int) $v)),
            new Filter('denomination', 'families.fields.denomination_id', fn ($ids) => DB::table('denominations')->orderBy('sort_order')->pluck($name, 'id')->all(), fn ($q, $v) => $q->where('f.denomination_id', (int) $v)),
            new Filter('flag', 'family-ui.flag_filter', fn ($ids) => collect(FamilyFlags::FLAGS)->mapWithKeys(fn ($f) => [$f => __('families.flags.'.$f)])->all(),
                fn ($q, $v) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('family_status_flags as sf')->whereColumn('sf.family_id', 'f.id')->whereColumn('sf.center_id', 'f.center_id')->whereNull('sf.deleted_at')->where('sf.flag', $v)->where('sf.is_on', true))),
            new Filter('eligibility', 'eligibility.filter', fn ($ids) => ['inside' => __('eligibility.inside'), 'outside' => __('eligibility.outside')],
                fn ($q, $v) => $v === 'inside' ? $q->whereIn('f.id', array_keys($this->eligible()) ?: [0]) : $q->whereNotIn('f.id', array_keys($this->eligible()))),
            new Filter('shared', 'families.fields.lives_with_other_family', fn ($ids) => ['yes' => __('tables.yes'), 'no' => __('tables.no')], fn ($q, $v) => $q->where('f.lives_with_other_family', $v === 'yes')),
        ];
    }

    public function defaultOrder(Builder $query): void
    {
        $query->orderBy('f.code')->orderBy('f.id');
    }
}
