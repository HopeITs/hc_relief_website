<?php
// Draws the app icons (red square, white "H") as PNG without GD/imagick. Run: php tools/make-app-icons.php
function png(int $size, float $pad, string $path): void {
    $raw = '';
    // H glyph box inside the safe area
    $g0 = (int) round($size * $pad); $g1 = $size - $g0; $w = $g1 - $g0; $bar = (int) round($w * 0.24);
    for ($y = 0; $y < $size; $y++) {
        $raw .= "\0";
        for ($x = 0; $x < $size; $x++) {
            $in = $x >= $g0 && $x < $g1 && $y >= $g0 && $y < $g1;
            $h = $in && ($x < $g0 + $bar || $x >= $g1 - $bar || ($y >= $g0 + (int) ($w * 0.40) && $y < $g0 + (int) ($w * 0.60)));
            $raw .= $h ? "\xff\xff\xff" : "\xbe\x1f\x24";
        }
    }
    $chunk = fn ($t, $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    file_put_contents($path, "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $size, $size, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress($raw, 9)) . $chunk('IEND', ''));
}
$d = __DIR__ . '/../public/assets/icons/';
png(192, 0.28, $d . 'icon-192.png');
png(512, 0.28, $d . 'icon-512.png');
png(512, 0.34, $d . 'icon-maskable-512.png');
png(180, 0.28, $d . 'apple-touch-icon.png');
