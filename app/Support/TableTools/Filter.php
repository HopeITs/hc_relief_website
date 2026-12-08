<?php

declare(strict_types=1);

namespace App\Support\TableTools;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * A choice filter of a list. Only a value among `options` (computed for the centers of the list) is accepted; anything else is dropped,
 * so a request can never pass free SQL or a record of another center through a filter.
 */
final class Filter
{
    /**
     * @param  Closure(list<int>): array<string|int, string>  $options  value => label, for the given centers
     * @param  Closure(Builder, string): void  $apply  narrows the query to the chosen value
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly Closure $options,
        public readonly Closure $apply,
        public readonly ?string $capability = null,
    ) {}
}
