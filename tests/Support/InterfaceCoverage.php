<?php

namespace Tests\Support;

/** Compares what the code offers now with what it offered before the redesign. Pure, so its own test can feed it made-up lists. */
final class InterfaceCoverage
{
    /**
     * @param  list<string>  $code  what the interface offers now
     * @param  array<string, string>  $known  entry => inventory rows ("C11" or "C8 C9")
     * @param  array<string, string>  $moved  old entry => the entry that took its place
     * @param  list<string>  $rows  the rows of the inventory
     * @return list<string> what is wrong, one sentence each; empty when nothing was lost
     */
    public static function problems(array $code, array $known, array $moved, array $rows): array
    {
        $now = array_fill_keys($code, true);
        $rows = array_fill_keys($rows, true);
        $out = [];
        foreach ($known as $entry => $where) {
            foreach (explode(' ', $where) as $row) {
                isset($rows[$row]) || $out[] = "{$entry} points to row \"{$row}\", which is not in inventory.md.";
            }
            $place = $entry;
            for ($step = 0; ! isset($now[$place]) && isset($moved[$place]) && $step < 20; $step++) {
                $place = $moved[$place];
            }
            if (! isset($now[$place])) {
                $out[] = $place === $entry
                    ? "Disappeared: {$entry} (row {$where}). Bring it back, or name its new place under \"moved\"."
                    : "Disappeared: {$entry} (row {$where}) was moved to {$place}, which does not exist.";
            }
        }
        foreach ($moved as $old => $new) {
            isset($known[$old]) || $out[] = "\"moved\" names {$old}, which was never known.";
            isset($known[$new]) || $out[] = "\"moved\" sends {$old} to {$new}, which has no inventory row.";
        }
        foreach ($code as $entry) {
            isset($known[$entry]) || $out[] = "New without a row: {$entry}. Give it a row in inventory.md and write it under \"added\".";
        }

        return $out;
    }
}
