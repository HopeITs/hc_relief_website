<?php

namespace Tests\Unit;

use App\Services\Transfer\Transforms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TransferTransformsTest extends TestCase
{
    #[DataProvider('values')]
    public function test_approved_value_rules(string $rule, mixed $raw, mixed $value, ?string $problem): void
    {
        $this->assertSame([$value, $problem], Transforms::apply($rule, $raw));
    }

    public static function values(): array
    {
        return [
            ['yesno', 4, true, null], ['yesno', 9, true, null], ['yesno', 0, false, null],
            ['yesno', -1, null, null], ['yesno', ' ', null, null], ['yesno', -2, null, 'yesno_invalid'],
            ['bool01', 9, null, 'bool01_invalid'], ['bool01', 0, false, null], ['bool01', 1, true, null],
            ['date', '2024-02-29', '2024-02-29', null], ['date', '2025-02-29', null, 'date_invalid'],
            ['date', '0000-00-00', null, 'date_invalid'], ['date', '1899-12-31', null, 'date_invalid'],
            ['date', '2026-12-08 24:00:00', null, 'date_invalid'], ['date', '2026-12-08junk', null, 'date_invalid'],
            ['year', '0', null, null], ['year', '2001-2002', null, 'year_invalid'], ['year', '2026', 2026, null],
            ['money', '9999999999999.99', '9999999999999.99', null],
            ['money', '10000000000000', null, 'decimal_overflow'], ['money', '12.345', '12.35', 'decimal_rounded'],
            ['money', '-12.345', '-12.35', 'decimal_rounded'], ['money', '0.004', '0.00', 'decimal_rounded'],
            ['rate', '123.45675', '123.4568', 'decimal_rounded'], ['sex', 0, null, null],
            ['rate', '1e-4', '0.0001', null], ['money', '9.999995e3', '10000.00', 'decimal_rounded'],
            ['year', '02001', 2001, null],
            ['active_type', 'Active', true, null], ['active_type', 'Inactive', false, null],
            ['me_round', 'M&E - 2', 2, null], ['visit_state', 4, 'cancelled_final', null],
        ];
    }
}
