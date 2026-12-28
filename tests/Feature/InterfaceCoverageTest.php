<?php

namespace Tests\Feature;

use Tests\Support\InterfaceCoverage;
use Tests\Support\InterfaceInventory;
use Tests\TestCase;

/**
 * No detail of the old interface may disappear (redesign plan, R03). tests/Coverage/before-redesign.json is the interface at the tag
 * `before-redesign`: every entry with its row in docs/planning/redesign-2026-12/inventory.md. It never changes. Later work goes into
 * tests/Coverage/since.json: "added" (new entry => row) and "moved" (old entry => the entry that took its place).
 */
class InterfaceCoverageTest extends TestCase
{
    private const BASELINE = '75e36c91f7c67caecdc80f01071c01b2ba6dfc4d4fda33cc6f476cffd381eacd';

    private static function read(string $file): array
    {
        return json_decode((string) file_get_contents(base_path('tests/Coverage/'.$file)), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private static function rows(): array
    {
        preg_match_all('/^\| ([A-Z]\d+) \|/m', (string) file_get_contents(base_path('docs/planning/redesign-2026-12/inventory.md')), $m);

        return $m[1];
    }

    public function test_the_record_of_the_old_interface_was_not_edited(): void
    {
        $this->assertSame(self::BASELINE, hash_file('sha256', base_path('tests/Coverage/before-redesign.json')),
            'before-redesign.json never changes: write a deliberate move in since.json instead.');
    }

    public function test_nothing_disappeared_and_nothing_is_new_without_a_row(): void
    {
        $since = self::read('since.json');
        $problems = InterfaceCoverage::problems(InterfaceInventory::read(), self::read('before-redesign.json') + $since['added'], $since['moved'], self::rows());

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_the_comparison_reports_each_kind_of_loss(): void
    {
        $known = ['action:A@save' => 'C1', 'action:A@print' => 'C2'];
        $check = fn (array $code, array $moved = [], array $more = []) => InterfaceCoverage::problems($code, $known + $more, $moved, ['C1', 'C2']);

        $this->assertSame([], $check(['action:A@save', 'action:A@print']));
        $this->assertStringContainsString('Disappeared: action:A@print (row C2)', $check(['action:A@save'])[0]);
        $this->assertStringContainsString('New without a row: action:A@email', $check(['action:A@save', 'action:A@print', 'action:A@email'])[0]);
        $this->assertStringContainsString('not in inventory.md', $check(['action:A@save', 'action:A@print', 'action:B@x'], [], ['action:B@x' => 'C9'])[0]);
        // A move counts only when the new place exists and has a row.
        $this->assertSame([], $check(['action:A@save', 'action:B@print'], ['action:A@print' => 'action:B@print'], ['action:B@print' => 'C2']));
        $this->assertStringContainsString('which does not exist', $check(['action:A@save'], ['action:A@print' => 'action:B@print'])[0]);
        $this->assertStringContainsString('has no inventory row', implode($check(['action:A@save', 'action:B@print'], ['action:A@print' => 'action:B@print'])));
    }
}
