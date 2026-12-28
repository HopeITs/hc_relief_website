<?php

namespace Tests\Feature;

use App\Livewire\Desk\Board;
use App\Services\Desk\DeskWidgets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** "My desk": every account picks its own widgets from the whole program, within what its role may open. */
class DeskBoardTest extends TestCase
{
    use RefreshDatabase;

    private int $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->center = $this->seedBase();
    }

    private function saved(int $accountId): ?array
    {
        $json = DB::table('account_desk_layouts')->where('account_id', $accountId)->value('widgets');

        return $json === null ? null : json_decode($json, true);
    }

    public function test_home_renders_the_default_desk_for_each_role_and_partner_staff_stay_on_it(): void
    {
        foreach (['administrator', 'data_entry', 'finance', 'monitoring', 'viewer'] as $role) {
            $this->actingAs($this->account('u_'.$role, $role, $this->center))->get('/ar')->assertOk()->assertSee(__('desk.customize'));
        }
        $partner = $this->account('p_staff', 'partner_staff', $this->center);
        $this->actingAs($partner)->get('/ar')->assertOk()->assertSee(__('desk.w.partner_lists'))->assertDontSee(__('desk.w.tasks'));
    }

    public function test_adding_removing_moving_and_resetting_persist_per_account(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $other = $this->account('other', 'administrator', $this->center);
        $default = app(DeskWidgets::class)->layout($admin, $this->center);

        $c = Livewire::actingAs($admin)->test(Board::class, ['center' => $this->center])->call('add', 'families_total');
        $this->assertSame([...$default, 'families_total'], $this->saved($admin->id));
        $this->assertNull($this->saved($other->id));

        $c->call('move', 'families_total', -1);
        $this->assertSame($default[count($default) - 1], $this->saved($admin->id)[count($default)]);

        $c->call('remove', 'families_total')->assertDontSee(__('desk.w.families_total'));
        $this->assertSame($default, $this->saved($admin->id));

        $c->call('add', 'go:visits')->call('resetLayout');
        $this->assertSame($default, app(DeskWidgets::class)->layout($admin, $this->center));
    }

    public function test_a_widget_the_role_may_not_open_is_refused(): void
    {
        $viewer = $this->account('reader', 'viewer', $this->center);
        $this->assertArrayNotHasKey('denied_today', app(DeskWidgets::class)->available($viewer, $this->center));

        Livewire::actingAs($viewer)->test(Board::class, ['center' => $this->center])->call('add', 'denied_today')->assertStatus(422);
        Livewire::actingAs($viewer)->test(Board::class, ['center' => $this->center])->call('add', 'no_such_widget')->assertStatus(422);
        $this->assertNull($this->saved($viewer->id));
    }

    public function test_a_saved_widget_that_is_no_longer_available_is_dropped(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        DB::table('account_desk_layouts')->insert(['account_id' => $admin->id, 'widgets' => json_encode(['families_total', 'gone_widget', 'tasks']), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(['families_total', 'tasks'], app(DeskWidgets::class)->layout($admin, $this->center));
    }

    public function test_saving_keeps_the_cards_of_a_newer_version_without_showing_them(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        DB::table('account_desk_layouts')->insert(['account_id' => $admin->id, 'widgets' => json_encode(['f:12', 'families_total', 'p:3', 'tasks', 'r:late']), 'created_at' => now(), 'updated_at' => now()]);
        $c = Livewire::actingAs($admin)->test(Board::class, ['center' => $this->center])->assertDontSee('f:12')->assertDontSee('r:late');
        $this->assertSame(['families_total', 'tasks'], app(DeskWidgets::class)->layout($admin, $this->center));

        $c->call('add', 'people_total');
        $this->assertSame(['f:12', 'families_total', 'p:3', 'tasks', 'r:late', 'people_total'], $this->saved($admin->id));
        $c->call('move', 'tasks', -1);
        $this->assertSame(['f:12', 'tasks', 'p:3', 'families_total', 'r:late', 'people_total'], $this->saved($admin->id));
        $c->call('remove', 'tasks')->call('remove', 'families_total')->call('remove', 'people_total');
        $this->assertSame(['f:12', 'p:3', 'r:late'], $this->saved($admin->id));
        $this->assertSame([], app(DeskWidgets::class)->layout($admin, $this->center));

        $c->call('resetLayout');
        $this->assertNull($this->saved($admin->id));
    }

    public function test_every_stat_widget_computes_for_an_administrator(): void
    {
        $admin = $this->account('boss', 'administrator', $this->center);
        $w = app(DeskWidgets::class);
        foreach ($w->available($admin, $this->center) as $key => $meta) {
            if (($meta['kind'] ?? null) === 'stat') {
                $this->assertIsInt($w->stat($key, $admin, $this->center)['value'], $key);
            }
        }
    }
}
