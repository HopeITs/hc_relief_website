<?php

namespace App\Livewire\Audit;

use App\Services\AccountAccess;
use App\Services\Audit\AuditLog;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** T25: the event log (new audit trail) and the read-only archive of the desktop log. Rules are in AuditLog. */
class Index extends Component
{
    use WithPagination;

    public int $centerId = 0;

    #[Url]
    public string $source = 'events';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $module = '';

    #[Url]
    public string $outcome = '';

    #[Url]
    public string $account = '';

    #[Url]
    public string $q = '';

    public ?int $open = null;

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'audit.view')->first()?->id;
        abort_if($this->centerId === 0, 403);
        $this->source = in_array($this->source, AuditLog::SOURCES, true) ? $this->source : 'events';
    }

    public function updated(string $property): void
    {
        abort_unless(app(AuditLog::class)->canView(auth()->user(), $this->centerId), 403);
        if ($property === 'centerId' || $property === 'source') {
            $this->reset('module', 'outcome', 'account');
        }
        $this->source = in_array($this->source, AuditLog::SOURCES, true) ? $this->source : 'events';
        $this->open = null;
        $this->resetPage();
    }

    public function toggle(int $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    public function clear(): void
    {
        $this->reset('from', 'to', 'module', 'outcome', 'account', 'q', 'open');
        $this->resetPage();
    }

    public function render(): mixed
    {
        $user = auth()->user();
        $log = app(AuditLog::class);
        abort_unless($log->canView($user, $this->centerId), 403);
        $f = ['source' => $this->source, 'from' => $this->from, 'to' => $this->to, 'module' => $this->module, 'outcome' => $this->outcome, 'account' => $this->account, 'q' => $this->q];

        return view('livewire.audit.index', [
            'centers' => app(AccountAccess::class)->centers($user, 'audit.view'),
            'rows' => $log->page($user, $this->centerId, $f),
            'modules' => $this->source === 'events' ? $log->modules($user, $this->centerId) : [],
            'actors' => $log->actors($user, $this->centerId),
            'canExport' => $log->canExport($user, $this->centerId),
            'log' => $log,
            'params' => $f + ['center' => $this->centerId, 'locale' => app()->getLocale()],
        ])->layout('components.layouts.hc', ['title' => __('audit.title')]);
    }
}
