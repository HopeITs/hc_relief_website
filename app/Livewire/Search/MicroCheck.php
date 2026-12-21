<?php

namespace App\Livewire\Search;

use App\Services\AccountAccess;
use App\Services\AccountAuditTrail;
use App\Support\Lookup\MicroLookup;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Throwable;

/**
 * The national number check against Micro Projects, the reverse of the check Micro runs against relief. National numbers follow
 * the relief rule (contacts.view). The number is never logged and never put in an address.
 */
class MicroCheck extends Component
{
    public const ATTEMPTS_PER_MINUTE = 30;

    public string $number = '';

    /** @var array{status: string, matches: list<array<string, mixed>>}|null */
    public ?array $result = null;

    public function boot(AccountAccess $access): void
    {
        abort_if($access->centers(auth()->user(), 'contacts.view')->isEmpty(), 403);
    }

    public function check(AccountAuditTrail $audit): void
    {
        $this->resetErrorBag();
        $this->result = null;
        $limit = 'micro-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limit, self::ATTEMPTS_PER_MINUTE)) {
            $this->addError('number', __('national.errors.too_many', ['seconds' => RateLimiter::availableIn($limit)]));

            return;
        }
        RateLimiter::hit($limit, 60);
        // Digits only, leading zeros ignored, as Micro compares them.
        $key = ltrim((string) preg_replace('/\D/', '', $this->number), '0');
        if (strlen($key) < 5 || strlen($key) > 14) {
            $this->addError('number', __('national.errors.number'));

            return;
        }
        $this->result = $this->find($key);
        $audit->record(auth()->id(), 'micro.checked', 'succeeded');
    }

    public function clear(): void
    {
        $this->reset('number', 'result');
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.search.micro-check')->layout('components.layouts.hc', ['title' => __('national.title')]);
    }

    /** `status` = found | none | unavailable | off. */
    private function find(string $key): array
    {
        if (! config('micro.database')) {
            return ['status' => 'off', 'matches' => []];
        }
        try {
            $matches = (new MicroLookup('micro', config('micro.database')))->find($key);

            return ['status' => $matches === [] ? 'none' : 'found', 'matches' => $matches];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'unavailable', 'matches' => []];
        }
    }
}
