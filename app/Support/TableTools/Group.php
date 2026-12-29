<?php

declare(strict_types=1);

namespace App\Support\TableTools;

/**
 * One way to divide a list in its summary view. The key is the key of a choice filter, and `select` gives each row the value that filter
 * would accept for it, so pressing a number of the summary opens the same rows as a filtered list.
 */
final class Group
{
    public function __construct(public readonly string $key, public readonly string $select) {}
}
