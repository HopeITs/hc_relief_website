<?php

namespace App\Livewire\Partners;

use App\Services\AccountAccess;
use App\Services\Payouts\PartnerPortal;
use App\Services\Payouts\PayoutReceipts;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The page of a partner's own staff: their share of the money and their own lists, to deliver and hand in. */
class Portal extends Component
{
    #[Url(as: 'center', except: 0)]
    public int $centerId = 0;

    #[Url(except: 0)]
    public int $year = 0;

    public function mount(): void
    {
        $this->centerId = $this->centerId ?: (int) app(AccountAccess::class)->centers(auth()->user(), 'payouts.partner')->first()?->id;
        $this->pickYear();
    }

    private function pickYear(): void
    {
        $years = app(PartnerPortal::class)->years(auth()->user(), $this->centerId);
        $this->year = $years->contains($this->year) ? $this->year : (int) ($years->contains(now()->year) ? now()->year : ($years->first() ?? now()->year));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['centerId', 'year'], true)) {
            $this->pickYear();
        }
    }

    /** Hands a finished list in to the center, or takes it back while the center has not closed it. */
    public function hand(int $list, bool $in): void
    {
        $this->resetValidation();
        try {
            $in ? app(PayoutReceipts::class)->submit(auth()->user(), $this->centerId, $list) : app(PayoutReceipts::class)->unsubmit(auth()->user(), $this->centerId, $list);
        } catch (ValidationException $e) {
            $this->addError('state', (string) collect($e->errors())->flatten()->first());

            return;
        }
        session()->flash('portal_status', __($in ? 'payouts.submit_done' : 'payouts.return_done'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $portal = app(PartnerPortal::class);

        return view('livewire.partners.portal', $portal->view($user, $this->centerId, $this->year) + [
            'years' => $portal->years($user, $this->centerId),
            'centers' => app(AccountAccess::class)->centers($user, 'payouts.partner'),
        ])->layout('components.layouts.hc', ['title' => __('partner_portal.title')]);
    }
}
