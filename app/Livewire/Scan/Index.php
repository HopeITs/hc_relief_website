<?php

namespace App\Livewire\Scan;

use App\Services\FamilyCards\QrReceipts;
use Livewire\Component;

/**
 * Scan a family card: the camera (or a typed code) records the receipt at once; opening the card's link from a phone camera shows the
 * family first and asks for one tap to confirm, so a link that is merely previewed never records anything. Rules are in QrReceipts.
 */
class Index extends Component
{
    public string $code = '';

    public int $list = 0;

    public ?array $result = null;

    public function mount(?string $token = null): void
    {
        abort_unless(auth()->check() && app(QrReceipts::class)->canScan(auth()->user()), 403);
        if ($token !== null && $token !== '') {
            $this->code = $token;
            $this->result = app(QrReceipts::class)->scan(auth()->user(), $token, 0, dry: true);
            // A link of a card that does not exist, or of a family of another center, is a plain refusal.
            abort_if($this->result['status'] === 'unknown', 404);
            abort_if($this->result['status'] === 'forbidden', 403);
        }
    }

    private function run(string $text, bool $dry = false): void
    {
        $text = mb_substr(trim($text), 0, 300);
        $this->result = $text === '' ? null : app(QrReceipts::class)->scan(auth()->user(), $text, $this->list, $dry);
    }

    /** From the camera and the form: record at once. */
    public function submit(string $text = ''): void
    {
        $this->code = $text !== '' ? $text : $this->code;
        $this->run($this->code);
        if (($this->result['status'] ?? '') === 'received') {
            $this->code = '';
        }
    }

    public function pick(int $list): void
    {
        $this->list = $list;
        $this->run($this->code);
    }

    public function render()
    {
        return view('livewire.scan.index', ['lists' => app(QrReceipts::class)->openLists(auth()->user())])
            ->layout('components.layouts.hc', ['title' => __('card.title')]);
    }
}
