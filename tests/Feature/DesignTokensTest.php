<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** R05: every colour comes from the token blocks of resources/css/app.css, and the layout changes at three widths only. */
class DesignTokensTest extends TestCase
{
    /** Papers and mail do not load app.css, so they carry their own colours. */
    private const OWN_SHEET = ['views/exports/print.blade.php', 'views/families/cards.blade.php', 'views/mail/password-link.blade.php', 'views/payouts/print.blade.php'];

    /** @return array<string, string> */
    private static function sources(): array
    {
        $out = [];
        foreach (['css', 'js', 'views'] as $folder) {
            foreach (File::allFiles(resource_path($folder)) as $file) {
                $name = $folder.'/'.str_replace('\\', '/', $file->getRelativePathname());
                if (! in_array($name, self::OWN_SHEET, true)) {
                    $out[$name] = (string) preg_replace(['~/\*.*?\*/~s', '~\{\{--.*?--\}\}~s', '~<meta name="theme-color"[^>]*>~'], '', $file->getContents());
                }
            }
        }

        return $out;
    }

    public function test_no_colour_is_written_outside_the_tokens(): void
    {
        $found = [];
        foreach (self::sources() as $name => $text) {
            // A token is "--name: value"; the brand colour of the framework theme is one too.
            $text = (string) preg_replace('/--[\w-]+:[^;{}]+;/', '', $text);
            preg_match_all('/(?<![&\w\/])#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b(?![\w-])|\b(?:rgba?|hsla?)\(|(?:color|background|border[\w-]*)\s*:[^;"{}]*\b(?:white|black|red|gr[ae]y)\b/i', $text, $m);
            foreach ($m[0] as $colour) {
                $found[] = "$name: $colour";
            }
        }
        $this->assertSame([], $found, implode("\n", $found));
    }

    public function test_the_layout_changes_at_three_widths_only(): void
    {
        $found = [];
        foreach (self::sources() as $name => $text) {
            preg_match_all('/@media[^{]*?\((?:max|min)-width:\s*\d+px\)/', $text, $m);
            foreach ($m[0] as $rule) {
                if (! preg_match('/max-width:\s*(767|1023|1279)px|min-width:\s*(768|1024|1280)px/', $rule)) {
                    $found[] = "$name: $rule";
                }
            }
        }
        $this->assertSame([], $found, implode("\n", $found));
    }
}
