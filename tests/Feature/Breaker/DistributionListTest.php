<?php

namespace Tests\Feature\Breaker;

use App\Livewire\Distributions\Setup\Index;
use App\Services\Distributions\DistributionSteps;
use App\Services\Distributions\Setup\DistributionSetup;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** R17: running and finished distributions, what each still needs, and who did not receive. */
class DistributionListTest extends BreakerCase
{
    private function says(): string
    {
        return DistributionSteps::sentence(app(DistributionSteps::class)->for($this->center, $this->dist, 'ar')['next']);
    }

    /** @return array{0: list<int>, 1: list<int>} running and finished */
    private function split(): array
    {
        $ids = fn (bool $finished) => collect(app(DistributionSetup::class)->list($this->admin, $this->center, ['finished' => $finished])->items())->pluck('id')->map(fn ($i) => (int) $i)->all();

        return [$ids(false), $ids(true)];
    }

    public function test_each_stage_says_what_is_missing_and_a_closed_one_moves_to_finished(): void
    {
        $this->actingAs($this->admin);
        $this->assertContains($this->dist, $this->split()[0]);
        $this->approved();
        $this->assertSame(__('distributions.next_pending', ['count' => 2]), $this->says());
        $this->get('/ar/distributions')->assertOk()->assertSee($this->says())->assertSee(__('distributions.go_receive'));
        $this->receive($this->a);
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->assertSame(__('distributions.next_done_missed', ['count' => 1]), $this->says());
        [$running, $finished] = $this->split();
        $this->assertNotContains($this->dist, $running);
        $this->assertContains($this->dist, $finished);
        // Together they are the whole list, each once.
        $this->assertSame(DB::table('distributions')->where('center_id', $this->center)->whereNull('deleted_at')->count(), count($running) + count($finished));

        // Who did not receive: the other family only.
        $code = fn (int $id) => 'فرد0 '.DB::table('families')->where('id', $id)->value('code');
        Livewire::test(Index::class)->call('openMissed', $this->dist)->assertSee(__('distributions.missed_title', ['name' => DB::table('distributions')->where('id', $this->dist)->value('name')]))
            ->assertSee($code($this->b))->assertDontSee($code($this->a))->call('closeMissed')->assertSet('missedId', null)->assertDontSee($code($this->b));
    }

    public function test_a_distribution_without_lists_asks_for_partners_or_families(): void
    {
        $new = fn (string $audience) => (int) DB::table('distributions')->insertGetId(['center_id' => $this->center, 'name' => 'جديدة '.$audience, 'kind' => 'cash', 'audience' => $audience, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['selected_partners' => 'next_partners', 'manual' => 'next_families'] as $audience => $key) {
            $next = app(DistributionSteps::class)->for($this->center, $new($audience), 'ar')['next'];
            $this->assertSame(['setup', __('distributions.'.$key)], [$next['key'], DistributionSteps::sentence($next)]);
            $this->assertStringContainsString('stage=setup', $next['url']);
        }
    }

    public function test_a_reader_sees_the_stages_and_opens_nothing_of_another_center(): void
    {
        $this->approved();
        $viewer = $this->account('list-reader', 'viewer', $this->center);
        $this->actingAs($viewer)->get('/ar/distributions')->assertOk()->assertSee(__('distributions.go_done'))->assertDontSee(__('distributions.go_receive'));
        Livewire::actingAs($viewer)->test(Index::class)->call('openMissed', 999999)->assertNotFound();
    }
}
