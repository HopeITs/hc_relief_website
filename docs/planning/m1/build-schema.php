<?php

/*
 * Builds the F2F unified schema outputs from unified-schema-<version>.php:
 *   unified-schema-<version>.json   machine spec, stamped with SHA-256 over its canonical JSON
 *   visit-question-catalog.md       every visit question: old column -> new place, active / retired / new
 *   m1-schema-review.html           review page for the owner (Arabic, RTL)
 * and validates: column syntax, transforms, foreign keys, unpivot targets, that every referenced legacy
 * column exists, and that EVERY legacy column is imported, folded, or listed as not imported.
 *
 * Usage: php build-schema.php [version]   (exit code 1 when there are validation errors)
 */

$version = $argv[1] ?? 'v11';
$dir = __DIR__;
$def = require "$dir/unified-schema-$version.php";

$sourceCols = [];
foreach (file("$dir/source-columns.tsv", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$tbl, $col, $type] = explode("\t", $line) + [2 => ''];
    $sourceCols[$tbl][$col] = $type;
}

$transforms = ['trim', 'int', 'date', 'money', 'rate', 'lookup', 'bool01', 'sex', 'food_level', 'savings', 'car_usage',
    'frequency', 'visit_state', 'me_round', 'role', 'hash', 'file', 'year', 'account_by_name', 'payout_amount',
    'program_from_partners', 'first_received', 'score_snapshot', 'complaint', 'pair', 'active_type', 'visit_type_code',
    'device_state', 'device_present', 'need_flag', 'receipt_method', 'yesno', 'clock'];
$types = ['id', 'str', 'text', 'longtext', 'int', 'bigint', 'smallint', 'tinyint', 'bool', 'date', 'datetime', 'dec', 'enum', 'json', 'char', 'fk'];

$errors = [];
$covered = [];   // [legacyTable][column] => where
$cover = function (string $tbl, string $col, string $where) use (&$covered, &$errors, $sourceCols) {
    if (! isset($sourceCols[$tbl][$col])) {
        $errors[] = "$where reads $tbl.$col, which is not in the legacy schema";

        return;
    }
    $covered[$tbl][$col] = $where;
};

function parseColumn(string $name, string $spec, array &$errors, array $transforms, array $types, string $where): array
{
    $parts = explode('|', $spec);
    $col = ['name' => $name, 'type' => array_shift($parts), 'nullable' => false];
    foreach ($parts as $p) {
        if ($p === 'null') {
            $col['nullable'] = true;
        } elseif (in_array($p, ['unique', 'index', 'retired', 'new'], true)) {
            $col[$p] = true;
        } elseif (str_starts_with($p, 'src:')) {
            $col['source'] = substr($p, 4);
        } elseif (str_starts_with($p, 'tx:')) {
            $col['transform'] = substr($p, 3);
            $base = explode(':', $col['transform'])[0];
            if (! in_array($base, $transforms, true) && $base !== 'flag') {
                $errors[] = "$where: unknown transform {$col['transform']}";
            }
        } elseif (str_starts_with($p, 'ar:')) {
            $col['label_ar'] = substr($p, 3);
        } elseif (str_starts_with($p, 'gen:')) {
            $col['generated'] = substr($p, 4);
        } else {
            $errors[] = "$where: unknown flag $p";
        }
    }
    if (str_starts_with($col['type'], 'fk:')) {
        $col['references'] = substr($col['type'], 3);
        $col['type'] = 'fk';
    }
    $base = explode(':', $col['type'])[0];
    if (! in_array($base, $types, true)) {
        $errors[] = "$where: unknown type {$col['type']}";
    }
    if (isset($col['retired'], $col['new'])) {
        $errors[] = "$where: a column cannot be both retired and new";
    }

    return $col;
}

$standard = [
    'global' => [['id' => 'id'], ['created_at' => 'datetime|null', 'updated_at' => 'datetime|null']],
    'center' => [['id' => 'id', 'center_id' => 'fk:centers', 'legacy_id' => 'int|null'],
        ['created_by' => 'fk:accounts|null', 'updated_by' => 'fk:accounts|null', 'created_at' => 'datetime|null', 'updated_at' => 'datetime|null', 'deleted_at' => 'datetime|null']],
    'center_detail' => [['id' => 'id', 'center_id' => 'fk:centers', 'legacy_table' => 'str:40|null', 'legacy_id' => 'int|null', 'legacy_group' => 'str:40|null'],
        ['created_by' => 'fk:accounts|null', 'updated_by' => 'fk:accounts|null', 'created_at' => 'datetime|null', 'updated_at' => 'datetime|null', 'deleted_at' => 'datetime|null']],
    'lookup' => [['id' => 'id', 'name_ar' => 'str:255', 'name_en' => 'str:255|null'], ['sort_order' => 'int', 'is_active' => 'bool', 'created_at' => 'datetime|null', 'updated_at' => 'datetime|null']],
    'center_lookup' => [['id' => 'id', 'center_id' => 'fk:centers', 'name_ar' => 'str:255', 'name_en' => 'str:255|null'], ['sort_order' => 'int', 'is_active' => 'bool', 'created_at' => 'datetime|null', 'updated_at' => 'datetime|null']],
];

$names = array_keys($def['tables']);
$out = ['meta' => $def['meta'], 'groups' => $def['groups'], 'tables' => [], 'folded' => $def['folded'],
    'not_imported' => $def['not_imported'], 'not_imported_columns' => $def['not_imported_columns']];
$questions = [];

foreach ($def['tables'] as $table => $t) {
    $scope = $t['scope'];
    if (! isset($standard[$scope])) {
        $errors[] = "$table: unknown scope $scope";
        continue;
    }
    if (! preg_match('/^[a-z][a-z0-9_]*$/', $table)) {
        $errors[] = "$table: table names must be snake_case";
    }
    $single = isset($t['source']) && preg_match('/^[a-z_0-9]+$/', $t['source']) ? $t['source'] : null;
    if (isset($t['source']) && $single && ! isset($sourceCols[$single])) {
        $errors[] = "$table: source table {$t['source']} is not in the legacy schema";
    }
    $all = $standard[$scope][0] + ($t['columns'] ?? []) + $standard[$scope][1];
    $columns = [];
    foreach ($all as $name => $spec) {
        $col = parseColumn($name, $spec, $errors, $transforms, $types, "$table.$name");
        if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            $errors[] = "$table.$name: column names must be snake_case";
        }
        if (isset($col['references']) && ! in_array($col['references'], $names, true)) {
            $errors[] = "$table.$name references unknown table {$col['references']}";
        }
        if (($col['source'] ?? null) === '*') {
            $col['source'] = "$single.* (every other column)";
            $starColumns[$table] = $single;
        } elseif (isset($col['source'])) {
            [$st, $sc] = str_contains($col['source'], '.') ? explode('.', $col['source'], 2) : [$single, $col['source']];
            if ($st === null) {
                $errors[] = "$table.$name: src needs table.column because the table has several sources";
            } else {
                $cover($st, $sc, "$table.$name");
                $col['source'] = "$st.$sc";
            }
        }
        if (in_array($t['group'], ['visits'], true) && isset($col['label_ar'])) {
            $questions[] = ['section' => $table, 'question' => $col['label_ar'], 'legacy' => $col['source'] ?? '—',
                'target' => "$table.$name", 'status' => isset($col['retired']) ? 'retired' : (isset($col['new']) ? 'new' : 'active')];
        }
        $columns[] = $col;
    }
    $colNames = array_column($columns, 'name');

    // lookups: id/name/name_en come from the legacy lookup
    if (in_array($scope, ['lookup', 'center_lookup'], true) && $single) {
        foreach (['id', 'name', 'name_en'] as $c) {
            if (isset($sourceCols[$single][$c])) {
                $cover($single, $c, "$table (lookup)");
            }
        }
    }
    if ($single && isset($sourceCols[$single]['id'])) {
        $cover($single, 'id', "$table.legacy_id");
    }

    foreach ($t['unpivot'] ?? [] as $u) {
        $from = $u['from'] ?? $single;
        if ($from === null) {
            $errors[] = "$table unpivot {$u['group']}: needs from";
            continue;
        }
        if (isset($sourceCols[$from]['id'])) {
            $cover($from, 'id', "$table.legacy_id");
        }
        foreach ($u['map'] as $target => $srcSpec) {
            [$srcCol] = explode('|', $srcSpec);
            if (! in_array($target, $colNames, true)) {
                $errors[] = "$table unpivot {$u['group']}: unknown target column $target";
            }
            if (preg_match('/\|tx:([a-z_0-9:]+)/', $srcSpec, $m) && ! in_array(explode(':', $m[1])[0], array_merge($transforms, ['flag']), true)) {
                $errors[] = "$table unpivot {$u['group']}: unknown transform {$m[1]}";
            }
            $cover($from, $srcCol, "$table [{$u['group']}]");
        }
        foreach ($u['set'] ?? [] as $k => $v) {
            if (! in_array($k, $colNames, true) && ! in_array($k.'_id', $colNames, true)) {
                $errors[] = "$table unpivot {$u['group']}: set key $k has no column";
            }
        }
        if ($t['group'] === 'visits') {
            $questions[] = ['section' => $table, 'question' => $u['ar'] ?? $u['group'],
                'legacy' => implode(', ', array_map(fn ($s) => "$from.".explode('|', $s)[0], $u['map'])),
                'target' => "$table (".implode(', ', array_map(fn ($k, $v) => "$k=$v", array_keys($u['set'] ?? []), $u['set'] ?? [])).')',
                'status' => $u['status'] ?? 'active'];
        }
    }

    $uniques = $t['unique'] ?? [];
    if ($scope === 'center') {
        $uniques[] = ['center_id', 'legacy_id'];
    } elseif ($scope === 'center_detail') {
        $uniques[] = ['center_id', 'legacy_table', 'legacy_id', 'legacy_group'];
    }
    foreach ($uniques as $u) {
        foreach ($u as $c) {
            if (! in_array($c, $colNames, true)) {
                $errors[] = "$table: unique key uses unknown column $c";
            }
        }
    }
    foreach ($t['indexes'] ?? [] as $ix) {
        foreach ($ix as $c) {
            if (! in_array($c, $colNames, true)) {
                $errors[] = "$table: index uses unknown column $c";
            }
        }
    }
    $out['tables'][$table] = array_filter([
        'group' => $t['group'], 'scope' => $scope, 'source' => $t['source'] ?? null, 'note' => $t['note'] ?? null,
        'unique' => $uniques ?: null, 'indexes' => $t['indexes'] ?? null,
        'unpivot' => $t['unpivot'] ?? null, 'columns' => $columns,
    ], fn ($v) => $v !== null);
}

// src:* takes every legacy column of its source that no other column reads
foreach ($starColumns ?? [] as $tn => $st) {
    foreach (array_keys($sourceCols[$st] ?? []) as $c) {
        $covered[$st][$c] ??= "$tn (json)";
    }
}

// folded, scoring and not-imported coverage
foreach (array_keys($def['folded']) as $ft) {
    foreach (array_keys($sourceCols[$ft] ?? []) as $c) {
        $covered[$ft][$c] = 'folded';
    }
    if (! isset($sourceCols[$ft])) {
        $errors[] = "folded table $ft is not in the legacy schema";
    }
}
foreach ($def['scoring_columns'] as $sc) {
    [$st, $c] = explode('.', $sc);
    $cover($st, $c, 'legacy_scoring_rules');
}
foreach (array_keys($def['not_imported']) as $nt) {
    if (! isset($sourceCols[$nt])) {
        $errors[] = "not_imported table $nt is not in the legacy schema";
    }
    foreach (array_keys($sourceCols[$nt] ?? []) as $c) {
        $covered[$nt][$c] = 'not imported';
    }
}
foreach (array_keys($def['not_imported_columns']) as $nc) {
    [$st, $c] = explode('.', $nc);
    $cover($st, $c, 'not imported');
}
$missing = [];
foreach ($sourceCols as $st => $cols) {
    foreach (array_keys($cols) as $c) {
        if (! isset($covered[$st][$c])) {
            $missing[] = "$st.$c";
        }
    }
}
if ($missing) {
    $errors[] = count($missing).' legacy columns have no destination: '.implode(', ', $missing);
}

$legacyColumnCount = array_sum(array_map('count', $sourceCols));
$out['counts'] = [
    'tables' => count($out['tables']),
    'by_group' => array_count_values(array_column($out['tables'], 'group')),
    'columns' => array_sum(array_map(fn ($t) => count($t['columns']), $out['tables'])),
    'legacy_tables' => count($sourceCols),
    'legacy_columns' => $legacyColumnCount,
    'legacy_columns_covered' => $legacyColumnCount - count($missing),
    'legacy_tables_not_imported' => count($def['not_imported']),
    'visit_questions' => array_count_values(array_column($questions, 'status')),
];
$out['validation_errors'] = $errors;

$canonical = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$sha = hash('sha256', $canonical);
$out = ['sha256' => $sha] + $out;
file_put_contents("$dir/unified-schema-$version.json", json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

// ------------------------------------------------------------------ visit question catalog
$label = ['active' => 'يبقى', 'retired' => 'يُزال من الزيارات الجديدة (البيانات القديمة للقراءة)', 'new' => 'جديد'];
$md = "# كتالوج أسئلة الزيارة — F2F\n\nمولَّد من `unified-schema-$version.php` بواسطة `build-schema.php` (SHA-256 `$sha`). لا يُعدَّل يدوياً.\n\n";
$md .= "كل سؤال في استبيان الزيارة القديم، ومكانه في الهيكل الجديد، وحالته بحسب طلبات التعديل (2026-12-08).\n\n";
$bySection = [];
foreach ($questions as $q) {
    $bySection[$q['section']][] = $q;
}
foreach ($bySection as $section => $qs) {
    $md .= "## `$section`\n\n| السؤال | العمود القديم | المكان الجديد | الحالة |\n|---|---|---|---|\n";
    foreach ($qs as $q) {
        $md .= '| '.$q['question'].' | `'.str_replace('|', '/', $q['legacy']).'` | `'.$q['target'].'` | '.$label[$q['status']]." |\n";
    }
    $md .= "\n";
}
file_put_contents("$dir/visit-question-catalog.md", $md);

// ------------------------------------------------------------------ review page
$h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$html = '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
$html .= '<title>F2F — مراجعة الهيكل الموحّد '.$h($version).'</title><style>
body{font-family:"Somar Sans",Tahoma,sans-serif;margin:0;background:#f7f7f8;color:#1d1d1f;line-height:1.6}
header{background:#BE1F24;color:#fff;padding:24px 32px}header h1{margin:0 0 4px;font-size:22px}
main{max-width:1100px;margin:0 auto;padding:24px}
.card{background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:16px 20px;margin:0 0 16px}
table{border-collapse:collapse;width:100%;font-size:13px}td,th{border-bottom:1px solid #eee;padding:6px 8px;text-align:start;vertical-align:top}
th{background:#fafafa}.ltr{word-break:break-all}code,.ltr{direction:ltr;unicode-bidi:embed;font-family:Consolas,monospace;font-size:12px}
.b{display:inline-block;border-radius:999px;padding:0 8px;font-size:11px;margin-inline-start:4px}
.ret{background:#fdecea;color:#9b1c1c}.new{background:#e7f6ec;color:#1e6b3a}.err{color:#9b1c1c}
details summary{cursor:pointer;font-weight:600}h2{font-size:18px;margin:24px 0 8px}.muted{color:#666;font-size:12px}
</style></head><body><header><h1>F2F — مراجعة الهيكل الموحّد للقاعدة ('.$h($version).')</h1>';
$html .= '<div class="ltr">SHA-256: '.$h($sha).'</div></header><main>';
$c = $out['counts'];
$html .= '<div class="card"><b>الأرقام:</b> '.$c['tables'].' جدولاً جديداً و'.$c['columns'].' عموداً. المصدر: '.$c['legacy_tables'].' جدولاً قديماً و'.$c['legacy_columns'].' عموداً، منها '.$c['legacy_columns_covered'].' لها مكان واضح.';
$html .= ' أسئلة الزيارة: '.($c['visit_questions']['active'] ?? 0).' تبقى، '.($c['visit_questions']['retired'] ?? 0).' تُزال من الزيارات الجديدة، '.($c['visit_questions']['new'] ?? 0).' جديدة.';
$html .= $errors ? '<p class="err"><b>أخطاء التحقق:</b><br>'.implode('<br>', array_map($h, $errors)).'</p>' : '<p>لا توجد أخطاء تحقق: كل عمود قديم له مكان أو سبب مكتوب لعدم نقله.</p>';
$html .= '</div><div class="card"><b>قواعد عامة</b><ul>';
foreach (['ids', 'deletes', 'retired_fields', 'programs', 'rollover', 'payouts'] as $k) {
    $html .= '<li>'.$h($def['meta'][$k]).'</li>';
}
$html .= '</ul><b>قواعد العمل المنقولة من المشغّلات (triggers)</b><ul>';
foreach ($def['meta']['business_rules_from_triggers'] as $r) {
    $html .= '<li>'.$h($r).'</li>';
}
$html .= '</ul></div>';
foreach ($def['groups'] as $g => $gName) {
    $html .= '<h2>'.$h($gName).'</h2>';
    foreach ($out['tables'] as $tn => $t) {
        if ($t['group'] !== $g) {
            continue;
        }
        $html .= '<details class="card"><summary><code>'.$h($tn).'</code> <span class="muted">('.$h($t['scope']).(isset($t['source']) ? ' ← '.$h($t['source']) : '').')</span></summary>';
        if (isset($t['note'])) {
            $html .= '<p class="muted">'.$h($t['note']).'</p>';
        }
        $html .= '<table><tr><th>العمود</th><th>النوع</th><th>من القديم</th><th>التحويل</th><th>الوصف</th></tr>';
        foreach ($t['columns'] as $col) {
            $type = $col['type'].(isset($col['references']) ? ' → '.$col['references'] : '').($col['nullable'] ? ' null' : '').(isset($col['unique']) ? ' unique' : '').(isset($col['generated']) ? ' generated' : '');
            $badge = isset($col['retired']) ? '<span class="b ret">يُزال من الجديد</span>' : (isset($col['new']) ? '<span class="b new">جديد</span>' : '');
            $html .= '<tr><td><code>'.$h($col['name']).'</code>'.$badge.'</td><td><code>'.$h($type).'</code></td><td><code>'.$h($col['source'] ?? '').'</code></td><td><code>'.$h($col['transform'] ?? '').'</code></td><td>'.$h($col['label_ar'] ?? '').'</td></tr>';
        }
        $html .= '</table>';
        if (isset($t['unpivot'])) {
            $html .= '<p><b>صفوف من أعمدة مرقّمة:</b></p><table><tr><th>المجموعة</th><th>الأعمدة القديمة</th><th>القيم الثابتة</th><th>الحالة</th></tr>';
            foreach ($t['unpivot'] as $u) {
                $st = ($u['status'] ?? 'active') === 'retired' ? '<span class="b ret">يُزال من الجديد</span>' : 'يبقى';
                $html .= '<tr><td>'.$h($u['ar'] ?? $u['group']).'</td><td><code>'.$h(($u['from'] ?? $t['source']).': '.implode(', ', array_map(fn ($s) => explode('|', $s)[0], $u['map']))).'</code></td><td><code>'.$h(json_encode($u['set'] ?? [], JSON_UNESCAPED_UNICODE)).'</code></td><td>'.$st.'</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '</details>';
    }
}
$html .= '<h2>جداول قديمة لا تُنقل كجداول</h2><div class="card"><table><tr><th>الجدول</th><th>السبب</th></tr>';
foreach ($def['folded'] + $def['not_imported'] + $def['not_imported_columns'] as $k => $v) {
    $html .= '<tr><td><code>'.$h($k).'</code></td><td>'.$h($v).'</td></tr>';
}
$html .= '</table></div>';
$questionsFile = "$dir/review-questions.html";
if (is_file($questionsFile)) {
    $html .= '<h2>أسئلة المراجعة وإجابات المالك</h2><div class="card">'.file_get_contents($questionsFile).'</div>';
}
$html .= '</main></body></html>';
file_put_contents("$dir/m1-schema-review.html", $html);

echo 'tables='.$c['tables'].' columns='.$c['columns'].' legacy_columns='.$c['legacy_columns'].' covered='.$c['legacy_columns_covered']."\n";
echo 'visit questions: '.json_encode($c['visit_questions'])."\n";
echo "sha256=$sha\n";
echo $errors ? "ERRORS:\n - ".implode("\n - ", $errors)."\n" : "no validation errors\n";
exit($errors ? 1 : 0);
