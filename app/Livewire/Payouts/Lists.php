<?php

namespace App\Livewire\Payouts;

use App\Services\AccountAccess;
use App\Services\Budgets\Budgets;
use App\Services\Budgets\PartnerBalances;
use App\Services\FamilyCards\QrReceipts;
use App\Services\Payouts\DistributionBoard;
use App\Services\Payouts\PayoutLists;
use App\Services\Payouts\PayoutReceipts;
use App\Services\Signatures\PayoutSignatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    /** Family ids ticked for one manual confirmation of many rows. */
    public array $selected = [];

    public bool $bulk = false;

    /** 'registered': the family's receiver came; 'other': someone came instead, this time only. */
    public string $who = 'registered';

    public string $reopenReason = '';

    /** Why an approval or a receipt is taken back. */
    public string $undoReason = '';

    #[Locked]
    public ?int $undoFamily = null;

    /** A family_members id, or '' for someone outside the family. */
    public string $proxyMember = '';

    public string $proxyName = '';

    public string $proxyRelation = '';

    public string $reason = '';

    public string $lateFamily = '';

    /** The family code typed at an open event. */
    public string $code = '';

    public string $adminCost = '';

    /** What the last scanned card gave. */
    #[Locked]
    public ?array $scanned = null;

    public function mount(int $center, int $partner): void
    {
        $this->centerId = $center;
        $this->partnerId = $partner;
        $this->adminCost = (string) $this->receipts()->header(auth()->user(), $center, $partner)->admin_cost;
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
        $this->selected = [];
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
        session()->flash('payouts_status', DistributionBoard::prepared($r));
    }

    public function approveList(): void
    {
        $this->lists()->approve(auth()->user(), $this->centerId, $this->partnerId);
        session()->flash('payouts_status', __('payouts.approved_done'));
        if ($over = $this->overBudget()) {
            session()->flash('payouts_warning', __('budgets.approval_over', ['name' => $over['name'], 'over' => $over['over'], 'currency' => __('budgets.currencies.'.$over['currency'])]));
        }
    }

    /** How far the distribution's budget is overdrawn (counting `$draft` as approved); only for those who see budgets. */
    private function overBudget(?int $draft = null): ?array
    {
        AccountAccess::forget();
        if (! app(AccountAccess::class)->check(auth()->user(), $this->centerId, 'balances.view')) {
            return null;
        }

        return app(Budgets::class)->overrun($this->centerId, (int) $this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->distribution_id, $draft);
    }

    public function register(): void
    {
        $this->resetValidation();
        $family = $this->lists()->register(auth()->user(), $this->centerId, $this->partnerId, $this->code);
        $this->code = '';
        $this->openReceive($family);
    }

    /** A card in front of the camera: received on this list at once. At an open event the family is first added to the list. */
    public function scanCard(string $text = ''): void
    {
        $header = $this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId);
        abort_unless($header->can_receive && $header->state !== 'draft', 403);
        // A window is open on a family: the card still in front of the camera must not answer for it.
        if ($this->receivingFamily !== null || $this->undoFamily !== null || $this->bulk) {
            return;
        }
        $text = mb_substr(trim($text), 0, 300);
        $scan = app(QrReceipts::class);
        $this->scanned = $scan->scan(auth()->user(), $text, $this->partnerId);
        if ($this->scanned['status'] !== 'none') {
            return;
        }
        if ($header->audience === 'open_event' && ($this->scanned['center'] ?? 0) === $this->centerId) {
            try {
                $this->lists()->register(auth()->user(), $this->centerId, $this->partnerId, $this->scanned['code']);
                $this->scanned = $scan->scan(auth()->user(), $text, $this->partnerId);
            } catch (ValidationException $e) {
                $this->scanned = ['status' => 'error', 'message' => (string) collect($e->errors())->flatten()->first()];
            }

            return;
        }
        $this->scanned = ['status' => 'not_here'] + $this->scanned;
    }

    public function saveAdminCost(): void
    {
        $this->resetValidation();
        app(PartnerBalances::class)->setFigures(auth()->user(), $this->centerId, $this->partnerId, ['admin_cost' => $this->adminCost]);
        session()->flash('payouts_status', __('payouts.admin_saved'));
    }

    public function removeFamily(int $familyId): void
    {
        $this->lists()->removeFromDraft(auth()->user(), $this->centerId, $this->partnerId, $familyId);
        session()->flash('payouts_status', __('payouts.removed_done'));
    }

    /** Takes the ticked families off the draft together; they are found again under "skipped" in the month review. */
    public function removeSelected(): void
    {
        abort_if($this->selected === [], 422);
        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $this->lists()->removeFromDraft(auth()->user(), $this->centerId, $this->partnerId, $id);
            }
        });
        $this->selected = [];
        session()->flash('payouts_status', __('payouts.removed_many', ['count' => number_format(count($ids))]));
    }

    public function openReceive(int $familyId): void
    {
        abort_unless($this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->can_receive, 403);
        $this->resetValidation();
        $this->receivingFamily = $familyId;
        $this->date = now()->toDateString();
        $this->reason = '';
        $this->reset('who', 'proxyMember', 'proxyName', 'proxyRelation');
    }

    public function selectAllPending(): void
    {
        abort_unless($this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->can_receive, 403);
        $this->selected = $this->receipts()->pendingFamilyIds(auth()->user(), $this->centerId, $this->partnerId, $this->search);
    }

    /** One click: every family still waiting under the current search, and the confirmation drawer. */
    public function deliverAll(): void
    {
        $this->selectAllPending();
        abort_if($this->selected === [], 422);
        $this->openBulk();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function openBulk(): void
    {
        abort_unless($this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->can_receive, 403);
        abort_if($this->selected === [], 422);
        $this->resetValidation();
        $this->bulk = true;
        $this->date = now()->toDateString();
        $this->reason = '';
    }

    /** One transaction per family (the service's own): a row received meanwhile is skipped, the rest still go through. */
    public function receiveSelected(): void
    {
        abort_unless($this->bulk, 422);
        $done = 0;
        $skipped = 0;
        foreach (array_values(array_unique(array_map('intval', $this->selected))) as $familyId) {
            try {
                $this->receipts()->receive(auth()->user(), $this->centerId, $this->partnerId, $familyId, ['method' => 'manual', 'reason' => $this->reason, 'date' => $this->date]);
                $done++;
            } catch (ValidationException $e) {
                // A wrong reason, date or list state fails every row alike: show it instead of skipping them all.
                if ($done === 0 && array_intersect(['reason', 'date', 'state', 'method'], array_keys($e->errors()))) {
                    throw $e;
                }
                $skipped++;
            }
        }
        $this->selected = [];
        $this->close();
        session()->flash('payouts_status', __('payouts.bulk_done', ['done' => $done, 'skipped' => $skipped]));
    }

    public function close(): void
    {
        $this->bulk = false;
        $this->reset('receivingFamily', 'undoFamily', 'undoReason', 'date', 'reason', 'who', 'proxyMember', 'proxyName', 'proxyRelation');
        $this->resetValidation();
    }

    public function receive(): void
    {
        abort_unless($this->receivingFamily !== null, 422);
        $this->receipts()->receive(auth()->user(), $this->centerId, $this->partnerId, $this->receivingFamily, ['method' => 'manual', 'reason' => $this->reason, 'date' => $this->date, 'proxy' => $this->proxy()]);
        $this->close();
        session()->flash('payouts_status', __('payouts.received_done'));
    }

    private function proxy(): ?array
    {
        return $this->who === 'other' ? ['member' => (int) $this->proxyMember, 'name' => $this->proxyName, 'relation' => $this->proxyRelation] : null;
    }

    /** The pad's PNG goes straight to the service; it stores it and records the receipt in one step. */
    public function signWith(string $dataUrl, string $signer = ''): void
    {
        abort_unless($this->receivingFamily !== null, 422);
        app(PayoutSignatures::class)->sign(auth()->user(), $this->centerId, $this->partnerId, $this->receivingFamily, $dataUrl, $signer, $this->date ?: null, $this->proxy());
        $this->close();
        session()->flash('payouts_status', __('payouts.signed_done'));
    }

    public function reopenReceipt(): void
    {
        $this->resetValidation();
        $this->receipts()->reopenReceipt(auth()->user(), $this->centerId, $this->partnerId, $this->reopenReason);
        $this->reopenReason = '';
        session()->flash('payouts_status', __('payouts.reopen_done'));
    }

    public function unapprove(): void
    {
        $this->resetValidation();
        $this->lists()->unapprove(auth()->user(), $this->centerId, $this->partnerId, $this->undoReason);
        $this->undoReason = '';
        session()->flash('payouts_status', __('payouts.unapproved_done'));
    }

    public function openUndo(int $family): void
    {
        $this->close();
        $this->undoFamily = $family;
    }

    public function undoReceive(): void
    {
        abort_unless($this->undoFamily !== null, 422);
        $this->resetValidation();
        $this->receipts()->undoReceive(auth()->user(), $this->centerId, $this->partnerId, $this->undoFamily, $this->undoReason);
        $this->close();
        session()->flash('payouts_status', __('payouts.undo_done'));
    }

    /** The partner's staff hand the finished list in to the center, or take it back while it is not closed. */
    public function submitList(bool $in): void
    {
        $this->resetValidation();
        $in ? $this->receipts()->submit(auth()->user(), $this->centerId, $this->partnerId) : $this->receipts()->unsubmit(auth()->user(), $this->centerId, $this->partnerId);
        $this->close();
        session()->flash('payouts_status', __($in ? 'payouts.submit_done' : 'payouts.return_done'));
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
        // A list without a partner takes any family of the center, typed by its code; a partner list offers its own families.
        $family = $this->receipts()->header(auth()->user(), $this->centerId, $this->partnerId)->partner_program_id === null
            ? $this->lists()->familyByCode($this->centerId, $this->lateFamily) : (int) $this->lateFamily;
        $this->lists()->addLate(auth()->user(), $this->centerId, $this->partnerId, $family);
        $this->lateFamily = '';
        session()->flash('payouts_status', __('payouts.late_done'));
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $header = $this->receipts()->header($user, $this->centerId, $this->partnerId);
        $overview = $this->lists()->overview($user, $this->centerId, $this->partnerId);

        $rows = $this->receipts()->page($user, $this->centerId, $this->partnerId, ['search' => $this->search, 'status' => $this->status]);

        return view('livewire.payouts.lists', [
            'h' => $header,
            'overview' => $overview,
            'rows' => $rows,
            // Families whose receipt this account may take back now.
            'undoable' => $header->can_receive ? collect($rows->items())->filter(fn ($r) => $r->family_id !== null && $this->receipts()->mayUndo($user, $this->centerId, $r))->pluck('family_id')->all() : [],
            'late' => $overview['can_late'] && ! $overview['titled'] ? $this->lists()->lateCandidates($user, $this->centerId, $this->partnerId) : [],
            'over' => $overview['can_approve'] ? $this->overBudget($this->partnerId) : null,
            'canAdminCost' => $overview['titled'] && app(AccountAccess::class)->check($user, $this->centerId, 'distributions.manage') && app(AccountAccess::class)->check($user, $this->centerId, 'balances.view'),
            'proxies' => $this->receivingFamily !== null && $this->who === 'other' && $header->can_receive
                ? $this->receipts()->proxyCandidates($user, $this->centerId, $this->receivingFamily) : collect(),
            'receiving' => $this->receivingFamily !== null && $header->can_receive
                ? $this->receipts()->page($user, $this->centerId, $this->partnerId, ['family_id' => $this->receivingFamily])->getCollection()->first() : null,
        ])->layout('components.layouts.hc', ['title' => __('payouts.title')]);
    }
}
