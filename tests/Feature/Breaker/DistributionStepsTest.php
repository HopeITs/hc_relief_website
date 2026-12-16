<?php

namespace Tests\Feature\Breaker;

use App\Services\Distributions\DistributionSteps;

class DistributionStepsTest extends BreakerCase
{
    private function states(): array
    {
        return collect(app(DistributionSteps::class)->for($this->center, $this->dist, 'ar')['items'])->pluck('state', 'key')->all();
    }

    public function test_the_current_stage_follows_the_work(): void
    {
        $this->assertSame(['details' => 'done', 'partners' => 'done', 'lists' => 'current', 'approve' => 'todo', 'receive' => 'todo', 'close' => 'todo'], $this->states());
        $this->approved();
        $this->assertSame('current', $this->states()['receive']);
        $this->receive($this->a);
        $this->receive($this->b);
        $this->assertSame('current', $this->states()['close']);
        $this->receipts()->approveReceipt($this->admin, $this->center, $this->partner);
        $this->assertSame(6, app(DistributionSteps::class)->for($this->center, $this->dist, 'ar')['done']);
    }

    public function test_the_pages_show_the_bar(): void
    {
        $this->approved();
        $this->actingAs($this->admin)->get("/ar/distributions/{$this->center}/{$this->partner}")->assertOk()->assertSee('hc-steps', false);
        $this->actingAs($this->admin)->get("/ar/distributions?center={$this->center}&distribution={$this->dist}")->assertOk()->assertSee('hc-steps', false);
    }
}
