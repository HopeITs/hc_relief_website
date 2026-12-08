<?php

namespace App\Support;

use RuntimeException;

final class UnifiedSchema
{
    public static function sourceColumn(string $qualified): string
    {
        return str_contains($qualified, '.') ? explode('.', $qualified, 2)[1] : $qualified;
    }

    public static function load(): array
    {
        $approved = require base_path('database/schema/approved.php');
        $schema = json_decode(file_get_contents(base_path($approved['file'])), true, flags: JSON_THROW_ON_ERROR);
        $stamp = $schema['sha256'] ?? '';
        unset($schema['sha256']);
        $actual = hash('sha256', json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if (! hash_equals($approved['sha256'], $stamp) || ! hash_equals($stamp, $actual) || $schema['validation_errors'] !== []) {
            throw new RuntimeException('The transfer requires the unchanged, approved unified schema.');
        }

        return ['sha256' => $stamp] + $schema;
    }
}
