<?php

namespace Tests\Feature\Breaker;

use App\Livewire\Distributions\MonthReview as Screen;
use App\Livewire\Payouts\Lists;
use App\Services\Distributions\Setup\DistributionSetup;
use App\Services\Payouts\MonthReview;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** R18: what changed since the last closed list, with the money adding up exactly. */
class MonthReviewTest extends BreakerCase
{
    /** December is closed with A and B; January starts for the same partner. */
    private function january(): int
    {
        $this->approved();
        $this->receive($this->a);
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->dist = $this->newDistribution('كانون الثاني', ['distributed_on' => '2027-01-20']);

        return $this->partner = app(DistributionSetup::class)->addPartner($this->admin, $this->center, $this->dist, $this->link);
    }

    private function review(): array
    {
        return app(MonthReview::class)->of($this->admin, $this->center, $this->dist);
    }

    private function exact(array $r): void
    {
        $m = $r['money'];
        $this->assertSame($m['is'], $m['was'] + $m['entered'] + $m['left'] + $m['skipped'] + $m['amount'] + $m['no_family']);
        $this->assertSame((int) round(100 * (float) DB::table('payout_list_items')->whereIn('distribution_partner_id', DB::table('distribution_partners')->where('distribution_id', $this->dist)->whereNull('deleted_at')->select('id'))->whereNull('deleted_at')->sum('amount')), $m['is']);
    }

    private function kinds(array $r): array
    {
        return $r['families']->mapWithKeys(fn ($f) => [$f->code => array_values(array_diff($f->groups, ['attention']))])->all();
    }

    public function test_the_differences_add_up_to_the_difference_in_money(): void
    {
        $list = $this->january();
        DB::table('payout_scale_steps')->insert(['center_id' => $this->center, 'payout_scale_id' => $this->scale, 'members_count' => 3, 'amount' => '15.50', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(1, $this->review()['unready']);
        $c = $this->family('C', $this->link);
        $grown = $this->family('D', $this->link, 3);
        // An archive row without a family is part of last time's money.
        DB::table('payout_list_items')->insert(['center_id' => $this->center, 'distribution_partner_id' => DB::table('distribution_partners')->where('id', '<', $list)->max('id'), 'legacy_id' => 77, 'family_id' => null, 'members_count' => 1, 'amount' => 4.25, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_enrollments')->where('family_id', $this->b)->update(['is_active' => false]);
        $person = (int) DB::table('people')->insertGetId(['center_id' => $this->center, 'first_name' => 'مولود', 'last_name' => 'A', 'is_beneficiary' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('family_members')->insert(['center_id' => $this->center, 'family_id' => $this->a, 'person_id' => $person, 'created_at' => now(), 'updated_at' => now()]);
        $this->lists()->generate($this->admin, $this->center, $list);
        $r = $this->review();
        $this->exact($r);
        $this->assertSame(['A' => ['amount'], 'B' => ['left'], 'C' => ['entered'], 'D' => ['entered']], $this->kinds($r));
        $this->assertSame(['was' => 2425, 'entered' => 2550, 'left' => -1000, 'skipped' => 0, 'amount' => 550, 'no_family' => -425, 'is' => 4100], $r['money']);
        $why = $r['families']->keyBy('code');
        $this->assertSame([['members', ['from' => 2, 'to' => 3]]], $why['A']->why);
        $this->assertSame([['not_funded', []]], $why['B']->why);

        // Taken off on purpose: refreshing the names does not bring it back, and the money still adds up.
        app(MonthReview::class)->skip($this->admin, $this->center, $this->dist, [$this->a, $c]);
        $again = $this->lists()->generate($this->admin, $this->center, $list);
        $this->assertSame([0, 2], [$again['added'], $again['skipped']['excluded']]);
        $r = $this->review();
        $this->exact($r);
        $this->assertSame([-1000, 1550], [$r['money']['skipped'], $r['money']['is']]);
        $this->lists()->putBack($this->admin, $this->center, $this->dist, $this->a);
        $r = $this->review();
        $this->exact($r);
        $this->assertSame(['amount'], $this->kinds($r)['A']);
        $this->assertSame(['skipped'], $this->kinds($r)['C']);
        $this->assertTrue($grown > 0);
    }

    public function test_a_review_holds_until_the_amount_changes_and_never_stops_an_approval(): void
    {
        $list = $this->january();
        $c = $this->family('C', $this->link);
        $this->lists()->generate($this->admin, $this->center, $list);
        Livewire::actingAs($this->admin)->test(Screen::class, ['center' => $this->center, 'distribution' => $this->dist])->assertSet('group', 'entered')->assertSee('C')
            ->set('picked', [(string) $c])->call('review')->assertSee(__('review.reviewed'))->assertSee(__('review.progress', ['done' => 1, 'all' => 1]));
        DB::table('payout_scale_steps')->where('payout_scale_id', $this->scale)->update(['amount' => 11]);
        $this->lists()->generate($this->admin, $this->center, $list);
        $r = $this->review();
        $this->exact($r);
        $this->assertSame([0, 3], [$r['reviewed'], $r['to_review']]);
        $this->lists()->approve($this->admin, $this->center, $list);
        $this->assertSame(1, (int) DB::table('distribution_marks')->count());
    }

    public function test_a_list_is_searched_by_name_and_several_families_are_taken_off_together(): void
    {
        $c = $this->family('C', $this->link);
        $this->lists()->generate($this->admin, $this->center, $this->partner);
        DB::table('people')->where('id', DB::table('family_members')->where('family_id', $c)->where('is_receiver', true)->value('person_id'))->update(['first_name' => 'سميرة', 'last_name' => 'حداد']);
        $found = fn (string $q) => collect($this->receipts()->page($this->admin, $this->center, $this->partner, ['search' => $q])->items())->pluck('family_id')->map(fn ($i) => (int) $i)->all();
        $this->assertSame([$c], $found('حداد سمي'));
        $this->assertSame([$c], $found('C'));
        $this->assertSame([], $found('حداد 100%'));
        $page = Livewire::actingAs($this->admin)->test(Lists::class, ['center' => $this->center, 'partner' => $this->partner]);
        $page->set('selected', [(string) $this->a, (string) $this->b])->call('removeSelected')->assertHasNoErrors()->assertSet('selected', []);
        $this->assertSame([$c], $this->rows()->pluck('family_id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame(['A' => ['skipped'], 'B' => ['skipped']], $this->kinds($this->review()));
        Livewire::actingAs($this->account('looker', 'viewer', $this->center))->test(Lists::class, ['center' => $this->center, 'partner' => $this->partner])->set('selected', [$c])->call('removeSelected')->assertForbidden();
    }

    public function test_who_may_review_and_who_may_take_off(): void
    {
        $list = $this->january();
        $c = $this->family('C', $this->link);
        $this->lists()->generate($this->admin, $this->center, $list);
        $viewer = $this->account('looker', 'viewer', $this->center);
        $at = ['center' => $this->center, 'distribution' => $this->dist];
        Livewire::actingAs($viewer)->test(Screen::class, $at)->assertSee('C')->assertDontSee(__('review.mark'))->set('picked', [$c])->call('review')->assertForbidden();
        Livewire::actingAs($viewer)->test(Screen::class, $at)->set('picked', [$c])->call('skip')->assertForbidden();
        Livewire::actingAs($viewer)->test(Screen::class, $at)->call('putBack', $c)->assertForbidden();
        // An approved list is frozen: nothing leaves it from here.
        $this->lists()->approve($this->admin, $this->center, $list);
        $this->assertSame(0, app(MonthReview::class)->skip($this->admin, $this->center, $this->dist, [$c])['done']);
    }

    public function test_without_an_earlier_closed_list_only_what_needs_attention_is_shown(): void
    {
        $this->lists()->generate($this->admin, $this->center, $this->partner);
        $r = $this->review();
        $this->assertFalse($r['compared']);
        DB::table('people')->whereIn('id', DB::table('family_members')->where('family_id', $this->a)->select('person_id'))->update(['first_name' => 'توأم', 'birth_date' => '2015-03-01']);
        $r = $this->review();
        $this->assertSame([['twice', ['name' => 'توأم']]], $r['families']->firstWhere('code', 'A')->why);
        $this->actingAs($this->admin)->get('/ar/distributions?center='.$this->center.'&distribution='.$this->dist.'&stage=lists')->assertOk()->assertSee(__('review.not_compared'));
    }
}
