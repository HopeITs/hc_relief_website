<?php

namespace App\Support;

/** Free-text clean-up shared by the forms: invisible direction marks and zero-width characters count as nothing. */
class Text
{
    /** Trims, collapses runs of whitespace and drops characters that print nothing (direction marks, zero-width, soft hyphen). */
    public static function line(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}\x{00AD}\x{061C}]/u', '', $value) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }
}
