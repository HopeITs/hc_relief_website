<?php

namespace App\Livewire\Audit;

use App\Livewire\Concerns\AsksFilters;
use App\Services\AccountAccess;
use App\Services\Audit\AuditLog;
use App\Support\Filters\Multi;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** T25: the event log (new audit trail) and the read-only archive of the desktop log. Rules are in AuditLog. */
class Index extends Component
{
    use AsksFilters;
    use WithPagination;

    public int $centerId = 0;

    #[Url]
    public string $source = 'events';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    /** @var list<string>|string one value or several; always read through Multi */
    #[Url]
    public $module = [];

    /** @var list<string>|string */
    #[Url]
    public $outcome = [];

    /** @var list<string>|string */
    #[Url]
    public $account = [];

    #[Url]
    public string $q = '';

    public ?int $open = null;

    public function mount(): void
    {
        $this->centerId = (int) app(AccountAccess::class)->centers(auth()->user(), 'audit.view')->first()?->id;
        abort_if($this->centerId === 0, 403);
        $this->source = in_array($this->source, AuditLog::SOURCES, true) ? $this->source : 'events';
    }

    /** @return array<string, array<string, mixed>> */
    protected function askFields(): array
    {
        $user = auth()->user();
        $log = app(AuditLog::class);
        abort_unless($log->canView($user, $this->centerId), 403);
        $module = fn (string $m) => __('audit.modules.'.$m) === 'audit.modules.'.$m ? $m : __('audit.modules.'.$m);
        $field = fn (string $key, string $label, array $options) => ['model' => $key, 'label' => __('audit.'.$label), 'options' => $options, 'chosen' => $this->{$key}];
        $fields = ['account' => $field('account', 'account', $log->actors($user, $this->centerId)->pluck('name', 'id')->all())];
        if ($this->source === 'events') {
            $fields['module'] = $field('module', 'module', collect($log->modules($user, $this->centerId))->mapWithKeys(fn ($m) => [$m => $module($m)])->all());
            $fields['outcome'] = $field('outcome', 'outcome', collect(AuditLog::OUTCOMES)->mapWithKeys(fn ($o) => [$o => __('audit.outcomes.'.$o)])->all());
        }

        return $fields + ['period' => ['model' => 'period', 'label' => __('audit.when'), 'options' => [], 'range' => true, 'into' => ['from', 'to']]];
    }

    protected function searchProperty(): ?string
    {
        return 'q';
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
        $this->reset('from', 'to', 'module', 'outcome', 'account', 'q', 'open', 'ask', 'askUnknown', 'askDone');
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
            'fields' => $this->askFields(),
            'canExport' => $log->canExport($user, $this->centerId),
            'log' => $log,
            'params' => $f + ['center' => $this->centerId, 'locale' => app()->getLocale()],
        ])->layout('components.layouts.hc', ['title' => __('audit.title')]);
    }
}
