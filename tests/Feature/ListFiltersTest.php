<?php

namespace Tests\Feature;

use App\Services\Families\FamilyService;
use App\Support\TableTools\TableQuery;
use App\Support\TableTools\TableRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_several_values_match_any_and_date_ranges_ignore_what_is_not_a_date(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $areas = DB::table('areas')->where('center_id', $center)->limit(2)->pluck('id')->all();
        foreach (['FL001' => $areas[0], 'FL002' => $areas[1], 'FL003' => null] as $code => $area) {
            app(FamilyService::class)->save($admin, $center, null, ['code' => $code, 'area_id' => $area]);
        }
        $codes = fn (array $filters) => app(TableQuery::class)->prepare($admin, TableRegistry::get('families'), ['filters' => $filters])->query()->get()->pluck('code')->all();

        $this->assertSame(['AFL001'], $codes(['area' => (string) $areas[0]]));
        $this->assertSame(['AFL001', 'AFL002'], $codes(['area' => [(string) $areas[0], (string) $areas[1], '999999']]));
        $this->assertCount(3, $codes(['area' => ['999999']]));
        $this->assertCount(3, $codes(['created_between' => ['from' => now()->toDateString(), 'to' => '']]));
        $this->assertSame([], $codes(['created_between' => ['from' => '', 'to' => '2000-01-01']]));
        $this->assertCount(3, $codes(['created_between' => ['from' => "2000-13-45' OR 1=1", 'to' => '']]));
    }

    public function test_every_filter_of_every_list_runs(): void
    {
        $center = $this->seedBase();
        $admin = $this->account('boss', 'administrator', $center);
        $this->actingAs($admin);
        app(FamilyService::class)->save($admin, $center, null, ['code' => 'FL001']);
        foreach (TableRegistry::LISTS as $class) {
            $definition = app($class);
            foreach ($definition->filters() as $filter) {
                $options = array_map('strval', array_keys(($filter->options)([$center])));
                $value = $filter->range ? ['from' => '2000-01-01', 'to' => '2030-01-01'] : array_slice($options, 0, 2);
                if ($value === []) {
                    continue;
                }
                $table = app(TableQuery::class)->prepare($admin, $definition, ['filters' => [$filter->key => $value]]);
                $this->assertIsInt($table->count(), $definition->key().'.'.$filter->key);
                $table->paginate(5);
            }
        }
    }
}
