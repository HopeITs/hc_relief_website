<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * A filter of a list: a choice filter (one or several values, any of them matches) or a date range. Only a value among `options` (computed for the centers of the list) is accepted; anything else is dropped,
 * so a request can never pass free SQL or a record of another center through a filter.
 */
final class Filter
{
    /**
     * @param  Closure(list<int>): array<string|int, string>  $options  value => label, for the given centers
     * @param  Closure(Builder, string, Builder): void  $apply  narrows the query to the chosen value; the third argument is the list as the filters before this one left it
     * @param  bool  $last  applied after every other filter, for one that has to read each family it is given
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly Closure $options,
        public readonly Closure $apply,
        public readonly ?string $capability = null,
        public readonly bool $range = false,
        public readonly bool $last = false,
    ) {}

    /** From/to dates on a column written in code; either end may be left open. */
    public static function dates(string $key, string $label, string $column): self
    {
        return new self($key, $label, fn () => [], function (Builder $query, array $value) use ($column) {
            if ($value['from'] !== '') {
                $query->whereRaw("DATE($column) >= ?", [$value['from']]);
            }
            if ($value['to'] !== '') {
                $query->whereRaw("DATE($column) <= ?", [$value['to']]);
            }
        }, range: true);
    }
}
