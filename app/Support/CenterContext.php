<?php

namespace App\Support;

/**
 * The centers the current request may read, and the center new rows are written to. Set once per request by the
 * RestrictToPermittedCenters middleware; when it is not set (console, transfer, tests that do not opt in),
 * center models are not filtered.
 */
final class CenterContext
{
    /** @var list<int>|null */
    private ?array $centerIds = null;

    private ?int $current = null;

    /** @param iterable<int> $centerIds */
    public function restrictTo(iterable $centerIds, ?int $current = null): void
    {
        $this->centerIds = array_values(array_map('intval', is_array($centerIds) ? $centerIds : iterator_to_array($centerIds)));
        $this->current = $current ?? ($this->centerIds[0] ?? null);
    }

    public function clear(): void
    {
        $this->centerIds = null;
        $this->current = null;
    }

    public function active(): bool
    {
        return $this->centerIds !== null;
    }

    /** @return list<int> */
    public function centerIds(): array
    {
        return $this->centerIds ?? [];
    }

    public function current(): ?int
    {
        return $this->current;
    }

    public function allows(int $centerId): bool
    {
        return $this->centerIds === null || in_array($centerId, $this->centerIds, true);
    }
}
