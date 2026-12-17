<?php

/**
 * Lateral Line unit tests: the Joomla-free data layer (Reader, Query, Linker, DataFolder, Spec).
 * Usage: php unit_test.php <path to com_lateralline/admin/src> <path to media/samples> <expected.json>
 */

declare(strict_types=1);

define('_JEXEC', 1);

$src      = $argv[1] ?? dirname(__DIR__) . '/com_lateralline/admin/src';
$samples  = $argv[2] ?? dirname(__DIR__) . '/com_lateralline/media/samples';
$expected = json_decode((string) file_get_contents($argv[3] ?? __DIR__ . '/expected.json'), true);

spl_autoload_register(static function (string $c) use ($src): void {
    $p = 'ChaoticFishDesign\\Component\\LateralLine\\Administrator\\';

    if (strncmp($c, $p, strlen($p)) === 0) {
        $f = $src . '/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php';

        if (is_file($f)) {
            require $f;
        }
    }
});

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\DataFolder;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Linker;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Query;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Reader;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Spec;

$pass = 0;
$fail = 0;

function t(string $name, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : "  <- $extra") . "\n";
}

function throws(callable $fn): bool
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return true;
    } catch (Throwable $e) {
        return false;
    }

    return false;
}

function near(float $a, float $b, float $tol = 0.01): bool
{
    return abs($a - $b) <= $tol;
}

function tmp(string $name, string $body): string
{
    $p = sys_get_temp_dir() . '/ll-test-' . getmypid() . '-' . $name;
    file_put_contents($p, $body);

    return $p;
}

$hr  = Reader::load("$samples/hr_people.csv", 'csv');
$bud = Reader::load("$samples/budget.csv", 'csv');
$act = Reader::load("$samples/actual.csv", 'csv');

/* ---------- Reader ---------- */

t('hr: row count', count($hr['rows']) === $expected['people'], (string) count($hr['rows']));
t('hr: types', $hr['columns']['hire_date'] === 'date' && $hr['columns']['term_date'] === 'date' && $hr['columns']['employee_id'] === 'string' && $hr['columns']['department'] === 'string', json_encode($hr['columns']));
t('actual: text amounts ($1,234.50) read as numbers', $act['columns']['amount'] === 'number' && $act['bad'] === [], json_encode([$act['columns'], $act['bad']]));
t('budget: number and string types', $bud['columns']['fiscal_year'] === 'number' && $bud['columns']['month'] === 'string', json_encode($bud['columns']));

$odd = tmp('odd.csv', "\xEF\xBB\xBFZip;Name;Amt\n01234;\"Smith; J\";\"1,234.50\"\n\n98765;Lee;(20)\n");
$o   = Reader::load($odd, 'csv');
t('csv: BOM, semicolons, quotes, blank lines', count($o['rows']) === 2 && $o['rows'][0][1] === 'Smith; J', json_encode($o));
t('csv: ZIP with leading zero stays text', $o['columns']['Zip'] === 'string' && $o['rows'][0][0] === '01234', json_encode($o['columns']));
t('csv: 1,234.50 and (20) are numbers', $o['columns']['Amt'] === 'number' && $o['rows'][0][2] === 1234.5 && $o['rows'][1][2] === -20, json_encode($o['rows']));

$dm = tmp('dmy.csv', "d\n31/12/2026\n01/02/2026\n");
t('dates: day first when asked', Reader::load($dm, 'csv', ['date_order' => 'dmy'])['rows'][0][0] === '2026-12-31');
t('dates: month first by default (31/12 is not a date)', Reader::load($dm, 'csv')['columns']['d'] === 'string');

$ov = Reader::load(tmp('ov.csv', "a,b\n1,x\n2,3\n"), 'csv', ['column_types' => ['a' => 'string', 'b' => 'number']]);
t('override: type forced, bad values counted', $ov['columns']['a'] === 'string' && $ov['columns']['b'] === 'number' && ($ov['bad']['b'] ?? 0) === 1, json_encode($ov));

$j1 = Reader::load(tmp('a.json', json_encode([['a' => 1, 'b' => true], ['a' => 2, 'c' => [1]]])), 'json');
t('json: list of objects, missing keys, booleans', array_keys($j1['columns']) === ['a', 'b', 'c'] && $j1['rows'][1][1] === null, json_encode($j1));
$j2 = Reader::load("$samples/locations.json", 'json');
t('json: {"rows": [...]} shape', count($j2['rows']) === 5 && $j2['columns']['capacity'] === 'number', json_encode($j2['columns']));
t('json: not a list is refused', throws(fn() => Reader::load(tmp('b.json', '"hello"'), 'json')));
t('too big is refused', throws(function () {
    $p = tmp('big.csv', 'a');
    $h = fopen($p, 'r+');
    ftruncate($h, Reader::MAX_BYTES + 1);
    fclose($h);
    Reader::load($p, 'csv');
}));

/* ---------- Query: totals, groups, suppression ---------- */

$r = Query::run($hr, ['measures' => [['agg' => 'count', 'as' => 'n']]]);
t('count all people', $r['rows'][0][0] === $expected['people']);

$r = Query::run($hr, ['filters' => [['field' => 'status', 'op' => '=', 'value' => 'Active']], 'measures' => [['agg' => 'count', 'as' => 'n']]]);
t('filter: active people', $r['rows'][0][0] === $expected['active']);

$r  = Query::run($hr, ['groupBy' => 'department', 'measures' => [['agg' => 'count', 'as' => 'n']], 'totals' => true]);
$by = array_column($r['rows'], 1, 0);
$ok = true;

foreach ($expected['by_dept_people'] as $d => $n) {
    $ok = $ok && ($by[$d] ?? -1) === $n;
}

t('group by department matches Python', $ok, json_encode($by));

$r = Query::run($hr, ['groupBy' => 'department', 'measures' => [['agg' => 'count', 'as' => 'n']], 'totals' => true], ['minGroup' => 5]);
$by = array_column($r['rows'], 1, 0);
t('small group: Communications hidden, the rest intact', array_key_exists('Communications', $by) && $by['Communications'] === null && $by['Operations'] === $expected['by_dept_people']['Operations'] && ($r['meta']['hiddenGroups'] ?? 0) === 1, json_encode($r['meta']));
t('small group: hidden cell is listed so the browser can say so', ($r['meta']['suppressed'][0] ?? null) !== null && $r['meta']['minGroup'] === 5);
$visible = array_sum(array_filter($by, fn($v) => $v !== null));
t('small group: the totals row leaves the hidden group out', near((float) $r['totals'][1], (float) $visible) && $visible === $expected['people'] - $expected['by_dept_people']['Communications'], json_encode($r['totals']));

$r = Query::run($hr, ['measures' => [['agg' => 'count', 'as' => 'n']]], ['minGroup' => 5, 'filters' => [['field' => 'department', 'op' => '=', 'value' => 'Communications']]]);
t('small group: a KPI over fewer rows than the minimum is hidden', $r['rows'][0][0] === null && isset($r['meta']['suppressed']));

$r = Query::run($hr, ['groupBy' => 'department', 'seriesBy' => 'status', 'measures' => [['agg' => 'count', 'as' => 'n']]]);
$ix = array_flip(array_column($r['columns'], 'label'));
$ok = true;

foreach ($r['rows'] as $row) {
    foreach (['Active', 'Left'] as $s) {
        $ok = $ok && (int) ($row[$ix[$s]] ?? 0) === ($expected['dept_status'][$row[0] . '|' . $s] ?? 0);
    }
}

t('stacked (seriesBy): every department and status matches Python', $ok, json_encode($r['columns']));

$r = Query::run($hr, ['groupBy' => 'hire_date:year', 'measures' => [['agg' => 'count', 'as' => 'n']]]);
$by = array_column($r['rows'], 1, 0);
t('date bucket: hires in 2025', ($by['2025'] ?? -1) === $expected['hires_2025'] && $r['rows'][0][0] < $r['rows'][1][0], json_encode(array_slice($r['rows'], 0, 3)));

$r = Query::run($hr, ['groupBy' => 'department', 'top' => 3, 'measures' => [['agg' => 'count', 'as' => 'n']]]);
t('top 3 plus Other keeps the total', count($r['rows']) === 4 && array_sum(array_column($r['rows'], 1)) === $expected['people'] && in_array('Other', array_column($r['rows'], 0), true), json_encode($r['rows']));

/* ---------- Query: money, calc, totals ---------- */

$r = Query::run($act, ['measures' => [['agg' => 'sum', 'field' => 'amount', 'as' => 't']]]);
t('actual total matches Python', near($r['rows'][0][0], $expected['actual_total']), json_encode($r['rows']));
$r = Query::run($bud, ['measures' => [['agg' => 'sum', 'field' => 'budget_amount', 'as' => 't']]]);
t('budget total matches Python', near($r['rows'][0][0], $expected['budget_total']));

$r = Query::run($act, ['groupBy' => 'department', 'measures' => [['agg' => 'sum', 'field' => 'amount', 'as' => 'a']], 'totals' => true]);
$by = array_column($r['rows'], 1, 0);
$ok = true;

foreach ($expected['actual_by_dept'] as $d => $v) {
    $ok = $ok && near($by[$d], $v);
}

t('actual by department matches Python', $ok);
t('totals row = actual total', near($r['totals'][1], $expected['actual_total']));

$r = Query::run($act, ['measures' => [['agg' => 'avg', 'field' => 'amount', 'as' => 'a'], ['agg' => 'max', 'field' => 'amount', 'as' => 'm'], ['agg' => 'min', 'field' => 'amount', 'as' => 'n']]]);
t('avg, max, min', near($r['rows'][0][0], $expected['actual_total'] / $expected['actual_rows'], 0.01) && near($r['rows'][0][1], $expected['actual_max']));

/* ---------- Linker: budget and actual ---------- */

$keys = [['department', 'department'], ['month', 'month'], ['category', 'category']];
$j    = Linker::join($bud, $act, $keys, 'actual_', true, 'left');
t('link (left): budget rows are not duplicated', count($j['table']['rows']) === $expected['budget_lines'] && $j['report']['leftRows'] === $expected['budget_lines'], json_encode($j['report']));

$q  = ['measures' => [['agg' => 'sum', 'field' => 'budget_amount', 'as' => 'budget'], ['agg' => 'sum', 'field' => 'actual_amount', 'as' => 'actual'],
    ['calc' => ['sub', 'budget', 'actual'], 'as' => 'variance'], ['calc' => ['div', 'actual', 'budget'], 'as' => 'used', 'format' => 'percent']]];
$r  = Query::run($j['table'], $q);
t('link (left): budget total unchanged', near($r['rows'][0][0], $expected['budget_total']), json_encode($r['rows']));
t('link (left): actual that matches a budget line', near($r['rows'][0][1], $expected['actual_matched_total']), json_encode($r['rows']));
t('calc: variance = budget - actual, used = actual / budget', near($r['rows'][0][2], $expected['budget_total'] - $expected['actual_matched_total'], 0.02) && near($r['rows'][0][3], $expected['actual_matched_total'] / $expected['budget_total'], 0.0001));
t('link report: unmatched counts match Python', $j['report']['leftUnmatched'] === $expected['budget_lines_without_actual'] && $j['report']['rightUnmatched'] === $expected['actual_keys_without_budget'], json_encode($j['report']));

$jf = Linker::join($bud, $act, $keys, 'actual_', true, 'full');
$r  = Query::run($jf['table'], ['measures' => [['agg' => 'sum', 'field' => 'actual_amount', 'as' => 'actual']]]);
t('link (full): unbudgeted actuals are kept, so the actual total is the whole file', near($r['rows'][0][0], $expected['actual_total']), json_encode($r['rows']));

t('link: unknown key column is refused', throws(fn() => Linker::join($bud, $act, [['nope', 'department']], 'a_')));
t('link: more than three keys is refused', throws(fn() => Linker::join($bud, $act, array_fill(0, 4, ['department', 'department']), 'a_')));
t('link: prefix clash is refused', throws(fn() => Linker::join($bud, ['columns' => ['department' => 'string', 'budget_amount' => 'number'], 'rows' => []], [['department', 'department']], '')));

/* ---------- Query: tables (paging, sort, search, totals) ---------- */

$sel = ['select' => [['field' => 'txn_id', 'label' => 'ID'], ['field' => 'department'], ['field' => 'vendor'], ['field' => 'amount', 'total' => 'sum']], 'pageSize' => 25, 'sort' => ['by' => 'amount', 'dir' => 'desc']];
$r   = Query::run($act, $sel);
t('table: first page has 25 rows and the biggest amount first', count($r['rows']) === 25 && near($r['rows'][0][3], $expected['actual_max']) && $r['meta']['matched'] === $expected['actual_rows'], json_encode($r['meta']));
t('table: pages counted', $r['meta']['pages'] === (int) ceil($expected['actual_rows'] / 25));
$r2 = Query::run($act, $sel, ['page' => 3]);
t('table: page 3 starts 50 rows in', $r2['meta']['page'] === 3 && $r2['rows'][0] !== $r['rows'][0]);
$r3 = Query::run($act, $sel, ['page' => 99999]);
t('table: page past the end is pulled back', $r3['meta']['page'] === $r3['meta']['pages']);
$r4 = Query::run($act, $sel, ['sortBy' => 'amount', 'sortDir' => 'asc']);
t('table: visitor can re-sort a visible column', $r4['rows'][0][3] <= $r4['rows'][1][3]);
$r5 = Query::run($act, $sel, ['sortBy' => 'month']);
t('table: sorting by a column that is not on screen is ignored', $r5['rows'][0] === $r['rows'][0]);
$r6 = Query::run($act, $sel, ['search' => 'tidewater']);
t('table: search matches visible text columns', $r6['meta']['matched'] > 0 && $r6['meta']['matched'] < $expected['actual_rows'] && stripos(implode(' ', $r6['rows'][0]), 'tidewater') !== false);
t('table: column total is the sum over every matching row, not just the page', near($r['totals'][3], $expected['actual_total']), json_encode($r['totals'] ?? null));

/* ---------- Query: refusals ---------- */

t('refuse: unknown filter column', throws(fn() => Query::run($hr, ['measures' => [['agg' => 'count']], 'filters' => [['field' => 'nope', 'op' => '=', 'value' => 1]]])));
t('refuse: unknown operator', throws(fn() => Query::run($hr, ['measures' => [['agg' => 'count']], 'filters' => [['field' => 'status', 'op' => 'LIKE', 'value' => 'x']]])));
t('refuse: sum of text', throws(fn() => Query::run($hr, ['measures' => [['agg' => 'sum', 'field' => 'name']]])));
t('refuse: unknown group column', throws(fn() => Query::run($hr, ['groupBy' => 'nope', 'measures' => [['agg' => 'count']]])));
t('refuse: bad bucket', throws(fn() => Query::run($hr, ['groupBy' => 'hire_date:decade', 'measures' => [['agg' => 'count']]])));
t('refuse: calc naming a measure that is not there', throws(fn() => Query::run($hr, ['measures' => [['agg' => 'count', 'as' => 'n'], ['calc' => ['div', 'n', 'zzz'], 'as' => 'x']]])));
t('refuse: row listing on a protected Stream with no access level of its own', throws(fn() => Query::run($hr, ['select' => ['employee_id']], ['minGroup' => 5])));
t('allow: the same listing when the fish has its own level', count(Query::run($hr, ['select' => ['employee_id']], ['minGroup' => 5, 'rowsOk' => true])['rows']) === 25);

/* ---------- distinct, hidden columns ---------- */

$d = Query::distinct($hr, 'department', 5);
$names = array_column($d['values'], 'v');
t('drop-down values: small groups are left out', !in_array('Communications', $names, true) && in_array('Operations', $names, true) && $names === array_values(array_unique($names)));
t('drop-down values: unknown column refused', throws(fn() => Query::distinct($hr, 'nope')));

/* ---------- DataFolder, Spec ---------- */

t('names: generated name passes', (bool) preg_match(DataFolder::NAME, DataFolder::newName('csv')) && (bool) preg_match(DataFolder::NAME, DataFolder::newName('json')));
t('names: refuses ../ and odd names', !preg_match(DataFolder::NAME, '../x.csv') && !preg_match(DataFolder::NAME, 'a.php') && !preg_match(DataFolder::NAME, 'A.csv') && !preg_match(DataFolder::NAME, ".htaccess"));

$dir = sys_get_temp_dir() . '/ll-folder-' . getmypid();
t('folder: made with a deny rule and index.html', DataFolder::ensure($dir) === [] && is_file("$dir/.htaccess") && is_file("$dir/index.html") && str_contains((string) file_get_contents("$dir/.htaccess"), 'Require all denied'));
copy("$samples/budget.csv", "$dir/sabc.csv");
t('folder: resolve finds a plain file', str_ends_with(DataFolder::resolve($dir, 'sabc.csv'), 'sabc.csv'));
t('folder: resolve refuses traversal, php, missing', throws(fn() => DataFolder::resolve($dir, '../budget.csv')) && throws(fn() => DataFolder::resolve($dir, 'x.php')) && throws(fn() => DataFolder::resolve($dir, 'nope.csv')));
t('folder: absolute paths recognised', DataFolder::isAbsolute('/srv/data') && DataFolder::isAbsolute('C:\\data') && !DataFolder::isAbsolute('lateralline-data'));

$good = ['fish' => [['id' => 'a', 'type' => 'kpi', 'title' => 'T', 'stream' => 's', 'query' => ['measures' => [['agg' => 'count', 'as' => 'n']]], 'grid' => ['x' => 0, 'y' => 0, 'w' => 3, 'h' => 2], 'kpi' => ['value' => 'n']]]];
t('spec: a good Aquarium has no problems', Spec::check($good, ['s']) === [], json_encode(Spec::check($good, ['s'])));
$bad = $good;
$bad['fish'][0]['stream'] = 'zzz';
$bad['fish'][0]['grid']['w'] = 20;
$bad['fish'][0]['kpi']['value'] = 'nope';
t('spec: unknown stream, grid overflow and bad kpi names are found', count(Spec::check($bad, ['s'])) >= 3, json_encode(Spec::check($bad, ['s'])));
t('spec: not JSON is reported, not thrown', Spec::parse('{nope', ['s'])[0] === null);
t('spec: duplicate ids found', count(Spec::check(['fish' => [$good['fish'][0], $good['fish'][0]]], ['s'])) >= 1);
t('spec: fish too small for its type', count(Spec::check(['fish' => [array_replace_recursive($good['fish'][0], ['type' => 'bar', 'grid' => ['w' => 2, 'h' => 2]])]], ['s'])) >= 1);
$h = ['id' => 'h1', 'type' => 'bar', 'title' => 'Bar Chart', 'stream' => 's', 'grid' => ['w' => 6, 'h' => 5], 'query' => ['groupBy' => 'a', 'measures' => [['agg' => 'count', 'as' => 'n']]]];
t('spec: a Hatchery fish needs no x or y', Spec::check($good + ['hatchery' => [$h]], ['s']) === [], json_encode(Spec::check($good + ['hatchery' => [$h]], ['s'])));
$h2 = $h; $h2['id'] = $good['fish'][0]['id'];
t('spec: a Hatchery id may not repeat an Aquarium fish id', count(Spec::check($good + ['hatchery' => [$h2]], ['s'])) >= 1);
t('spec: hatchery must be a list', count(Spec::check($good + ['hatchery' => 'x'], ['s'])) >= 1);
$h3 = $h; $h3['stream'] = 'zzz';
t('spec: a Hatchery fish must use a Stream that exists', count(Spec::check($good + ['hatchery' => [$h3]], ['s'])) >= 1);
$tx = ['id' => 'tx', 'type' => 'text', 'title' => 'Campaign Summary', 'stream' => 's', 'grid' => ['x' => 0, 'y' => 0, 'w' => 6, 'h' => 4], 'query' => ['select' => ['heading', 'body']]];
t('spec: a text fish with select is fine', Spec::check(['fish' => [$tx]], ['s']) === [], json_encode(Spec::check(['fish' => [$tx]], ['s'])));
$tx['query'] = ['measures' => [['agg' => 'count', 'as' => 'n']]];
t('spec: a text fish needs select', count(Spec::check(['fish' => [$tx]], ['s'])) >= 1);

/* ---------- size: 50,000 rows ---------- */

$big = sys_get_temp_dir() . '/ll-big-' . getmypid() . '.csv';
$fh  = fopen($big, 'w');
fputcsv($fh, ['id', 'region', 'day', 'amount'], ',', '"', '');

for ($i = 1; $i <= 50000; $i++) {
    fputcsv($fh, [$i, 'R' . ($i % 17), '2026-' . sprintf('%02d', 1 + $i % 12) . '-' . sprintf('%02d', 1 + $i % 28), ($i % 997) + 0.25], ',', '"', '');
}

fclose($fh);
$t0  = microtime(true);
$bt  = Reader::load($big, 'csv');
$t1  = microtime(true);
$rr  = Query::run($bt, ['groupBy' => 'day:month', 'measures' => [['agg' => 'sum', 'field' => 'amount', 'as' => 's']]]);
$t2  = microtime(true);
$pg  = Query::run($bt, ['select' => ['id', 'region', 'amount'], 'sort' => ['by' => 'amount', 'dir' => 'desc']], ['page' => 7, 'search' => 'R3']);
$t3  = microtime(true);
$mem = memory_get_peak_usage(true) / 1048576;
t(sprintf('50,000 rows: read %.2fs, group %.2fs, sort+search page %.2fs, peak memory %.0f MB', $t1 - $t0, $t2 - $t1, $t3 - $t2, $mem), $bt['rows'] && count($bt['rows']) === 50000 && count($rr['rows']) === 12 && ($t3 - $t0) < 8 && $mem < 128, 'too slow or too big');

echo "\n$pass passed, $fail failed\n";

foreach (glob(sys_get_temp_dir() . '/ll-test-' . getmypid() . '-*') ?: [] as $f) {
    @unlink($f);
}

@unlink($big);
exit($fail ? 1 : 0);
