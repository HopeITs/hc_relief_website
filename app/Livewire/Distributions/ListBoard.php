<?php

namespace App\Livewire\Distributions;

use App\Services\Payouts\DistributionBoard;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The lists of one distribution in one table: prepare, approve, close, and take each of them back. Rules live in the payout services. */
class ListBoard extends Component
{
    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $distributionId = 0;

    public function mount(int $center, int $distribution): void
    {
        $this->centerId = $center;
        $this->distributionId = $distribution;
    }

    /** One list per call: the browser goes through the chosen ones and shows how far it is. The table is drawn again at the end. @return array{ok: bool, message: string} */
    public function run(string $action, int $list, string $reason = ''): array
    {
        $this->skipRender();

        return app(DistributionBoard::class)->run(auth()->user(), $this->centerId, $this->distributionId, $action, $list, $reason);
    }

    /** The month review took a family off or put it back. */
    #[On('names-changed')]
    public function namesChanged(): void {}

    public function render(): mixed
    {
        return view('livewire.distributions.list-board', app(DistributionBoard::class)->view(auth()->user(), $this->centerId, $this->distributionId));
    }
}
