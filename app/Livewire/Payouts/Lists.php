<?php

namespace App\Livewire\Payouts;

use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use App\Services\Signatures\PayoutSignatures;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * T17: one partner's payout list of a distribution. Rules live in PayoutLists (generate, approve, late) and PayoutReceipts
 * (receipt, approval of the receipt, reading); this component only forwards the user's actions and shows the result.
 */
class Lists extends Component
{
    use WithPagination;

    #[Locked]
    public int $centerId = 0;

    #[Locked]
    public int $partnerId = 0;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Locked]
    public ?int $receivingFamily = null;

    public string $date = '';

    public string $reason = '';

    public string $lateFamily = '';

    public function mount(int $center, int $partner): void
    {
        $this->centerId = $center;
        $this->partnerId = $partner;
        $this->receipts()->header(auth()->user(), $center, $partner);
    }

    private function receipts(): PayoutReceipts
    {
        return app(PayoutReceipts::class);
    }

    private function lists(): PayoutLists
    {
        return app(PayoutLists::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->status = in_array($this->status, ['received', 'pending'], true) ? $this->status : '';
        $this->resetPage();
    }

    public function generate(): void
    {
        $r = $this->lists()->generate(auth()->user(), $this->centerId, $this->partnerId);
        $message = __('payouts.generated', ['added' => $r['added'], 'updated' => $r['updated'], 'removed' => $r['removed']]);
        if ($r['skipped']) {
            $parts = collect($r['skipped'])->map(fn ($n, $key) => __('payouts.skip_'.$key, ['n' => $n]))->implode('، ');
            $message .= ' '.__('payouts.skipped', ['list' => $parts]);
        }
        session()->flash('payouts_status', $message);
    }

    public function approveList(): void
    {
        $this->lists()->approve(auth()->user(), $this->centerId, $this->partnerId);
        session()->flash('payouts_status', __('payouts.approved_done'));
    }

    public function removeFamily(int $familyId): void
    {
        $this->lists()->removeFromDraft(auth()->user(), $this->centerId, $this->partnerId, $familyId);
        session()->flash('payouts_status', __('payouts.removed_done'));
    }

    public function openReceive(int $familyId): void
    {
        abort_unless($this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->can_receive, 403);
        $this->resetValidation();
        $this->receivingFamily = $familyId;
        $this->date = now()->toDateString();
        $this->reason = '';
    }

    public function close(): void
    {
        $this->reset('receivingFamily', 'date', 'reason');
        $this->resetValidation();
    }

    public function receive(): void
    {
        abort_unless($this->receivingFamily !== null, 422);
        $this->receipts()->receive(auth()->user(), $this->centerId, $this->partnerId, $this->receivingFamily, ['method' => 'manual', 'reason' => $this->reason, 'date' => $this->date]);
        $this->close();
        session()->flash('payouts_status', __('payouts.received_done'));
    }

    /** The pad's PNG goes straight to the service; it stores it and records the receipt in one step. */
    public function signWith(string $dataUrl, string $signer = ''): void
    {
        abort_unless($this->receivingFamily !== null, 422);
        app(PayoutSignatures::class)->sign(auth()->user(), $this->centerId, $this->partnerId, $this->receivingFamily, $dataUrl, $signer, $this->date ?: null);
        $this->close();
        session()->flash('payouts_status', __('payouts.signed_done'));
    }

    public function approveReceipt(): void
    {
        $this->receipts()->approveReceipt(auth()->user(), $this->centerId, $this->partnerId);
        $this->close();
        session()->flash('payouts_status', __('payouts.receipt_done'));
    }

    public function addLate(): void
    {
        $this->resetValidation();
        $this->lists()->addLate(auth()->user(), $this->centerId, $this->partnerId, (int) $this->lateFamily);
        $this->lateFamily = '';
        session()->flash('payouts_status', __('payouts.late_done'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $header = $this->receipts()->header($user, $this->centerId, $this->partnerId);
        $overview = $this->lists()->overview($user, $this->centerId, $this->partnerId);

        return view('livewire.payouts.lists', [
            'h' => $header,
            'overview' => $overview,
            'rows' => $this->receipts()->page($user, $this->centerId, $this->partnerId, ['search' => $this->search, 'status' => $this->status]),
            'late' => $overview['can_late'] ? $this->lists()->lateCandidates($user, $this->centerId, $this->partnerId) : [],
            'receiving' => $this->receivingFamily !== null && $header->can_receive
                ? $this->receipts()->page($user, $this->centerId, $this->partnerId, ['family_id' => $this->receivingFamily])->getCollection()->first() : null,
        ])->layout('components.layouts.hc', ['title' => __('payouts.title')]);
    }
}
