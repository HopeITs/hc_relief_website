<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The day of a receipt (R25, George's answer of 2027-01-01): the day it was recorded, or the date of its distribution when it has none.
 * 253,056 receipts of the old program have no day of their own. Money keeps following the distribution date alone.
 */
final class ReceiptDay
{
    /** @param string $list the alias of distribution_partners; used when the distribution itself is not joined */
    public static function sql(string $item = 'pli', ?string $distribution = 'd', string $list = 'dp'): string
    {
        return "COALESCE(DATE($item.received_at), ".($distribution === null
            ? "(SELECT COALESCE(rd.distributed_on, DATE(rd.created_at)) FROM distributions rd WHERE rd.id = $list.distribution_id)"
            : "$distribution.distributed_on, DATE($distribution.created_at)").')';
    }
}
