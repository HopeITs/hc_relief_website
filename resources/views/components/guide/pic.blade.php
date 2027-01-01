{{-- The small drawings of the guide, in the site's own colours (resources/css/modules/guide.css), so light and dark follow by themselves. They show no real screen and no data. --}}
@props(['name'])
@php
    $box = fn (float $x, float $y, float $w, float $h, string $class = 'l', float $r = 2) => "<rect x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"$r\" class=\"$class\"/>";
    $dot = fn (float $x, float $y, float $r, string $class = 'l') => "<circle cx=\"$x\" cy=\"$y\" r=\"$r\" class=\"$class\"/>";
    $path = fn (string $d, string $class = 's') => "<path d=\"$d\" class=\"$class\"/>";
    $tick = fn (float $x, float $y, string $class = 'sw') => $path("m$x $y 3 3 6-6", $class);
    $each = fn (array $of, callable $draw) => implode('', array_map($draw, $of, array_keys($of)));
    // A window of the old program, a page of the site, and a phone.
    $window = fn (string $inside) => $box(8, 8, 184, 104, 'f', 3).$path('M8 11a3 3 0 0 1 3-3h178a3 3 0 0 1 3 3v9H8z', 'm').$path('M170 14h6M180 14h6', 'sw').$each([14, 38, 62], fn ($x) => $box($x, 25, 20, 4)).$inside;
    $site = fn (string $inside) => $box(8, 8, 184, 104, 'f', 9).$path('M164 8h19a9 9 0 0 1 9 9v86a9 9 0 0 1-9 9h-19z', 'c').$box(169, 15, 18, 7, 'r', 3).$each([30, 39, 48, 57, 66], fn ($y) => $box(171, $y, 16, 3)).$inside;
    $phone = fn (float $x, float $y, float $w, float $h, string $inside) => $box($x, $y, $w, $h, 'k', 8).$box($x + 3, $y + 3, $w - 6, $h - 6, 'f', 5).$inside;
    $grid = fn (float $top, int $rows) => $each(range(0, $rows - 1), fn ($i) => $each(range(0, 5), fn ($c) => $box(14 + $c * 29, $top + $i * 9, 27, 7, $i === 0 ? 'm' : 'w', 0)));
    $row = fn (float $y, string $state = 'c') => $box(20, $y, 24, 8, $state, 4).$box(104, $y, 50, 4, 'k').$box(120, $y + 6, 34, 3);
    $person = fn (float $x, float $y, string $class) => $dot($x, $y, 5, $class).$path('M'.($x - 8).' '.($y + 16).'a8 9 0 0 1 16 0z', $class);
    $pin = fn (float $x, float $y, string $class) => $path("M$x {$y}s8-8 8-14a8 8 0 0 0-16 0c0 6 8 14 8 14z", $class).$dot($x, $y - 14, 3, 'w');
    $bubble = $path('M18 14h84a8 8 0 0 1 8 8v22a8 8 0 0 1-8 8H52L38 64V52H18a8 8 0 0 1-8-8V22a8 8 0 0 1 8-8z', 'f');

    $pics = [
        // Everyday work, before and now (200 x 120)
        'find-old' => $window($each([36, 52, 68, 84], fn ($y) => $each([14, 74, 134], fn ($x) => $box($x, $y, 52, 10, 'w', 1).$path('m'.($x + 4).' '.($y + 4).' 2 2 2-2'))).$box(14, 99, 30, 8, 'm')),
        'find-new' => $site($box(20, 18, 134, 18, 'rs', 9).$dot(143, 27, 4, 's').$path('m146 30 3 3').$box(92, 25, 42, 4, 'k').$box(20, 46, 134, 56, 'f', 6).$person(140, 58, 'r').$person(118, 58, 'm').$person(96, 58, 'm').$box(28, 54, 44, 5, 'k').$box(28, 64, 30, 4).$box(28, 84, 118, 4).$box(28, 92, 84, 4)),
        'visit-old' => $window($each([36, 47, 58, 69, 80], fn ($y) => $box(124, $y, 60, 4).$box(74, $y - 2, 44, 8, 'w', 0).$box(14, $y - 2, 54, 8, 'w', 0)).$box(14, 97, 34, 10, 'm').$box(52, 97, 34, 10, 'm')),
        'visit-new' => $site($each([0, 1, 2], fn ($i) => $dot(136 - $i * 50, 26, 9, $i < 2 ? 'r' : 'c').($i < 2 ? $tick(131.5 - $i * 50, 26) : '').($i < 2 ? $path('M'.(124 - $i * 50).' 26h-26', 'sr') : '')).$each([46, 58, 70], fn ($y) => $box(104, $y, 50, 4, 'k').$box(20, $y - 2, 76, 8, 'w', 3)).$box(20, 88, 48, 14, 'r', 5).$tick(39, 95)),
        'distribution-old' => $each([0, 1, 2], fn ($i) => $box(14 + $i * 24, 10 + $i * 20, 124, 58, 'f', 2).$box(14 + $i * 24, 10 + $i * 20, 124, 9, 'm', 2).$each([0, 1, 2], fn ($r) => $box(22 + $i * 24, 26 + $i * 20 + $r * 11, 108, 5, 'c', 0))),
        'distribution-new' => $site($path('M36 32h102', 'sr').$each([138, 104, 70], fn ($x) => $dot($x, 32, 9, 'r').$tick($x - 4.5, 32)).$dot(36, 32, 9, 'w').$each([52, 70, 88], fn ($y) => $box(20, $y, 134, 13, 'f', 4).$box(112, $y + 4, 36, 4, 'k').$box(60, $y + 4, 30, 4).$box(24, $y + 3, 20, 7, 'gs', 3).$tick(30, $y + 6.5, 'sg'))),
        'receipt-old' => $window($grid(36, 7).$each([0, 1, 2, 3, 4, 5], fn ($i) => $box(167, 46 + $i * 9, 5, 5, 'w', 0).($i < 3 ? $path('m167.500 48.500 1.500 1.500 3-3') : '')).$box(14, 101, 30, 7, 'm')),
        'receipt-new' => $phone(104, 4, 62, 112, $each([0, 1, 2, 3], fn ($i) => $box(112, 14 + $i * 17, 46, 13, $i < 3 ? 'gs' : 'w', 4).$box(132, 18 + $i * 17, 20, 4, 'k').($i < 3 ? $tick(117, 20.5 + $i * 17, 'sg') : '')).$box(112, 90, 46, 14, 'r', 5).$box(122, 95, 26, 4, 'w')).$box(20, 34, 62, 44, 'f', 5).$box(54, 42, 20, 20, 'k', 2).$box(58, 46, 5, 5, 'w', 0).$box(66, 46, 4, 4, 'w', 0).$box(58, 55, 4, 4, 'w', 0).$box(65, 54, 5, 5, 'w', 0).$box(28, 44, 20, 4).$box(28, 52, 14, 4).$box(28, 68, 46, 4, 'r').$path('M14 40V28h12M88 40V28H76M14 72v12h12M88 72v12H76', 'sr'),
        'complaint-old' => $window($each([38, 50], fn ($y) => $box(120, $y, 62, 4).$box(60, $y - 2, 54, 8, 'w', 0)).$dot(176, 68, 4, 'w').$dot(176, 68, 2, 'k').$box(142, 66, 28, 4, 'k').$box(14, 62, 118, 30, 'w', 0).$box(66, 68, 60, 3).$box(84, 75, 42, 3).$box(14, 98, 34, 9, 'm')),
        'complaint-new' => $site($path('M70 18h76a8 8 0 0 1 8 8v18a8 8 0 0 1-8 8h-14l-9 9v-9H70a8 8 0 0 1-8-8V26a8 8 0 0 1 8-8z', 'rs').$box(92, 28, 52, 5, 'k').$box(108, 38, 36, 4, 'm').$person(40, 28, 'm').$path('M142 84H34').$dot(142, 84, 8, 'r').$tick(137.5, 84).$dot(88, 84, 8, 'r').$tick(83.5, 84).$dot(34, 84, 8, 'w').$path('M34 79v5l3 2').$box(126, 98, 30, 4).$box(74, 98, 28, 4).$box(20, 98, 28, 4)),
        'report-old' => $window($box(110, 36, 74, 8, 'w', 1).$box(62, 36, 40, 8, 'w', 1).$grid(50, 6)),
        'report-new' => $site($each([0, 1, 2], fn ($i) => $box(112 - $i * 46, 18, 42, 11, $i ? 'c' : 'k', 5)).$each([24, 40, 30, 52], fn ($h, $i) => $box(92 + $i * 16, 96 - $h, 11, $h, $i === 3 ? 'r' : 'm')).$path('M88 97h68').$path('M32 42h28l12 12v42H32z', 'f').$path('M60 42v12h12').$path('M52 62v20m-8-8 8 8 8-8', 'sr')),

        // What is new and what grew (120 x 80)
        'device' => $box(10, 12, 70, 44, 'k', 4).$box(13, 15, 64, 38, 'f').$box(44, 21, 27, 5, 'r').$box(20, 31, 51, 4).$box(34, 39, 37, 4).$box(34, 56, 22, 6, 'm', 0).$box(26, 62, 38, 4, 'm').$phone(78, 24, 30, 50, $box(84, 32, 18, 5, 'r').$box(84, 42, 18, 4).$box(84, 50, 18, 4).$box(90, 58, 12, 4)),
        'ask' => $bubble.$dot(94, 31, 7, 's').$path('m99 36 6 6').$box(40, 24, 42, 5, 'k').$box(54, 34, 28, 5, 'r').$box(20, 34, 28, 5, 'm'),
        'sign' => $box(16, 12, 88, 56, 'k', 6).$box(20, 16, 80, 48, 'f', 3).$path('M30 50c8-22 14-20 12-4s8-14 12-10 0 12 8 6 8-4 14-2', 'sr').$path('M28 57h62').$path('m84 46 4-12 14-14 7 7-14 14z', 'm'),
        'in_kind' => $path('M24 34h72l-8 34H32z', 'rs').$path('M24 34h72l-8 34H32z', 'sr').$path('M40 34a20 20 0 0 1 40 0').$box(36, 20, 14, 14, 'm').$box(54, 14, 12, 20, 'k').$dot(77, 27, 7, 'r').$path('M46 42v18M60 42v18M74 42v18', 'sr'),
        'calendar' => $box(24, 12, 72, 58, 'f', 6).$path('M24 18a6 6 0 0 1 6-6h60a6 6 0 0 1 6 6v8H24z', 'r').$path('M42 8v8M78 8v8').$each(range(0, 11), fn ($i) => $box(32 + ($i % 4) * 15, 33 + intdiv($i, 4) * 12, 10, 8, [1 => 'r', 6 => 'm', 7 => 'k', 9 => 'r'][$i] ?? 'c')),
        'budgets' => $dot(34, 40, 20, 'c').$path('M34 40V20a20 20 0 1 1-17.300 30z', 'r').$dot(34, 40, 10, 'f').$each([['r', 42], ['m', 30], ['c', 20]], fn ($p, $i) => $dot(104, 23 + $i * 17, 4, $p[0]).$box(96 - $p[1], 21 + $i * 17, $p[1], 5, 'k')),
        'files' => $box(50, 10, 44, 56, 'c', 3).$path('M30 16h30l14 14v42H30z', 'f').$path('M60 16v14h14').$box(38, 38, 28, 4).$box(38, 46, 28, 4).$box(36, 56, 24, 10, 'r', 3).$path('M88 30v22a8 8 0 0 1-16 0V34a5 5 0 0 1 10 0v17', 'sr'),
        'draft' => $box(18, 10, 62, 60, 'f', 5).$each([20, 31, 42], fn ($y) => $box(52, $y, 20, 4, 'k').$box(26, $y - 1, 22, 6, 'c')).$box(36, 54, 36, 4).$dot(86, 54, 17, 'rs').$path('M78 54a8 8 0 1 1 3 6m-3-10v4h4', 'sr'),
        'forms' => $box(44, 8, 50, 60, 'c', 5).$box(28, 12, 50, 60, 'f', 5).$box(42, 8, 22, 8, 'k', 3).$each([26, 40, 54], fn ($y, $i) => $box(62, $y, 9, 9, $i < 2 ? 'r' : 'w').($i < 2 ? $tick(62.5, $y + 4.5) : '').$box(35, $y + 2, 22, 4)),
        'family' => $box(22, 8, 76, 64, 'f', 6).$person(82, 20, 'r').$person(64, 20, 'm').$box(30, 18, 20, 5, 'k').$each([44, 54, 64], fn ($y) => $box(78, $y, 12, 4, 'r').$box(30, $y, 42, 4)),
        'complaints' => $bubble.$box(40, 23, 60, 5, 'k').$box(60, 33, 40, 4).$path('M26 24v11M26 41v.1', 'sr').$person(70, 60, 'r').$person(94, 60, 'm'),
        'stats' => $each([26, 40, 34, 52], fn ($h, $i) => $box(16 + $i * 15, 68 - $h, 10, $h, $i === 3 ? 'r' : 'm')).$path('M10 69h66').$box(84, 16, 26, 12, 'rs', 4).$box(90, 20, 14, 4, 'r').$box(84, 34, 26, 12, 'c', 4).$box(84, 52, 26, 12, 'c', 4),
        'export' => $each([14, 30, 46, 62], fn ($y, $i) => $box(56, $y, 50, 11, $i === 1 || $i === 2 ? 'rs' : 'c', 3).$box(95, $y + 2, 7, 7, $i === 1 || $i === 2 ? 'r' : 'w').$box(64, $y + 4, 24, 3, 'k')).$path('M50 41H20m9-9-9 9 9 9', 'sr'),
        'roles' => $path('M60 8 36 17v19c0 16 11 26 24 32 13-6 24-16 24-32V17z', 'r').$path('M52 36v-5a8 8 0 0 1 16 0v5', 'sw').$box(48, 36, 24, 17, 'w', 3).$dot(60, 44, 2.5, 'k').$person(17, 38, 'm').$person(103, 38, 'm'),
        'language' => $box(58, 12, 50, 38, 'r', 8).'<text x="83" y="39" class="tw" text-anchor="middle">ع</text>'.$box(12, 30, 52, 38, 'f', 8).'<text x="38" y="58" class="tk" text-anchor="middle">A</text>',

        // Four places to remember
        'today' => $box(18, 12, 84, 58, 'f', 8).$box(26, 20, 68, 15, 'rs', 4).$dot(87, 27.5, 4, 'r').$box(48, 25, 32, 5, 'k').$box(26, 42, 31, 20, 'c', 4).$box(63, 42, 31, 20, 'c', 4).$box(70, 50, 17, 4, 'k').$box(33, 50, 17, 4, 'k'),
        'search' => $box(10, 22, 100, 26, 'f', 13).$dot(94, 34, 5, 's').$path('m98 38 4 4').$box(42, 33, 42, 5, 'k').$path('M36 28v14', 'sr').$box(28, 56, 64, 6, 'c').$box(42, 66, 50, 5, 'c'),
        'pages' => $each(range(0, 5), fn ($i) => $box(18 + ($i % 3) * 30, 14 + intdiv($i, 3) * 30, 24, 24, $i === 2 ? 'r' : 'c', 5)).$path('M90 32V19h9l-2.500 3.500L99 26h-9', 'sw').$each([0, 1], fn ($i) => $box(24 + $i * 30, 24, 12, 4, 'k')).$each([0, 1, 2], fn ($i) => $box(24 + $i * 30, 54, 12, 4, 'k')),
        'install' => $phone(42, 5, 36, 70, $box(50, 20, 20, 20, 'r', 5).$path('M60 25v10m-4-4 4 4 4-4', 'sw').$box(50, 50, 8, 8, 'c').$box(62, 50, 8, 8, 'c')),
    ];
    $wide = str_ends_with($name, '-old') || str_ends_with($name, '-new');
@endphp
<svg {{ $attributes->class(['gd-pic']) }} viewBox="0 0 {{ $wide ? '200 120' : '120 80' }}" aria-hidden="true" focusable="false">{!! $pics[$name] !!}</svg>
