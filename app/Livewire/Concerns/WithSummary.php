<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Support\TableTools\ListSummary;
use App\Support\TableTools\PreparedTable;
use Livewire\Attributes\Url;

/** "Summary and chart" beside the table of a WithTable list (R09): the same search and filters, counted by one or two of its groups. */
trait WithSummary
{
    /** table or summary */
    #[Url(as: 'view', except: 'table')]
    public string $shape = 'table';

    #[Url(except: '')]
    public string $by = '';

    #[Url(except: '')]
    public string $by2 = '';

    #[Url(except: 'rows')]
    public string $measure = 'rows';

    public function showAs(string $shape): void
    {
        $this->shape = $shape === 'summary' ? 'summary' : 'table';
    }

    /** Opens the rows behind a number: its values become filters of the table. */
    public function openGroup(string $value, string $value2 = ''): void
    {
        $summary = $this->summary($this->preparedTable());
        $this->filters[$summary['by']] = $value;
        if ($value2 !== '' && $summary['by2'] !== '') {
            $this->filters[$summary['by2']] = $value2;
        }
        $this->shape = 'table';
        $this->resetPage();
    }

    /** @return array<string, mixed> what ListSummary::of() gives, with the choices written back as they were accepted */
    protected function summary(PreparedTable $table): array
    {
        $summary = ListSummary::of($table, $this->by, $this->by2, $this->measure);
        [$this->by, $this->by2, $this->measure] = [$summary['by'], $summary['by2'], $summary['measure']];

        return $summary;
    }
}
