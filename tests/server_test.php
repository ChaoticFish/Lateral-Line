<?php
declare(strict_types=1);

$root = $argv[1] ?? dirname(__DIR__);
require $root . '/src/Stream.php';
require $root . '/src/Query.php';
require $root . '/src/Aquarium.php';

use LateralLine\Aquarium;
use LateralLine\Query;
use LateralLine\Stream;

$pass = 0;
$fail = 0;

function t(string $name, bool $ok, string $extra = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : "  <- $extra") . "\n";
}

function throws(callable $fn, string $class = InvalidArgumentException::class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}

$aq = Aquarium::load($root, 'demo');

// Numbers cross-checked in Python from the same files
$d = $aq->data('revenue');
t('total revenue 337643.68', abs($d['rows'][0][0] - 337643.68) < 0.005, json_encode($d['rows']));
t('orders = 720', $aq->data('orders')['rows'][0][0] === 720);
t('average order 468.95', abs($aq->data('average')['rows'][0][0] - 468.95) < 0.01);
t('headcount = 186 (JSON stream)', $aq->data('headcount')['rows'][0][0] == 186);

$r = $aq->data('by-region');
t('region rows = 5, biggest first', count($r['rows']) === 5 && $r['rows'][0][0] === 'Northeast');
t('Northeast = 102612.43', abs($r['rows'][0][1] - 102612.43) < 0.005);
t('region columns carry labels and formats', $r['columns'][0]['label'] === 'Region' && $r['columns'][1]['format'] === 'currency');
t('region revenue adds back to total', abs(array_sum(array_column($r['rows'], 1)) - 337643.68) < 0.01);

$m = $aq->data('by-month');
t('months: 23 buckets, oldest first', count($m['rows']) === 23 && $m['rows'][0][0] === '2025-01' && $m['rows'][22][0] === '2026-11', json_encode(array_column($m['rows'], 0)));
t('month revenue adds back to total', abs(array_sum(array_column($m['rows'], 1)) - 337643.68) < 0.01);
t('month column format is month', $m['columns'][0]['format'] === 'month');

$o = $aq->data('offices');
t('offices select: 7 rows, sorted by headcount desc', count($o['rows']) === 7 && $o['rows'][0][0] === 'Boston' && $o['rows'][6][0] === 'Denver');
t('offices select: 5 columns in spec order', array_column($o['columns'], 'label') === ['Office', 'Region', 'Manager', 'Headcount', 'Opened']);

$p = $aq->data('by-product');
t('products: 3 rows, sorted by revenue desc', count($p['rows']) === 3 && $p['rows'][0][3] >= $p['rows'][1][3] && $p['rows'][1][3] >= $p['rows'][2][3]);
t('products: orders add to 720', array_sum(array_column($p['rows'], 1)) === 720);

// Visitor filters
$f = $aq->data('revenue', [['field' => 'region', 'op' => '=', 'value' => 'Northeast']]);
t('visitor filter region=Northeast', abs($f['rows'][0][0] - 102612.43) < 0.005 && $f['meta']['rowsMatched'] < 720);
$f = $aq->data('orders', [['field' => 'region', 'op' => 'in', 'value' => ['Northeast', 'West']]]);
t('filter in [Northeast, West] counts fewer orders', $f['rows'][0][0] > 0 && $f['rows'][0][0] < 720);
$f = $aq->data('orders', [['field' => 'date', 'op' => '>=', 'value' => '2026-01-01'], ['field' => 'date', 'op' => '<', 'value' => '2027-01-01']]);
t('filter by date range works', $f['rows'][0][0] > 0 && $f['rows'][0][0] < 720);
$f = $aq->data('orders', [['field' => 'revenue', 'op' => '>', 'value' => 1000000]]);
t('filter that matches nothing returns count 0', $f['rows'][0][0] === 0);
t('filter on a number column compares as numbers', $aq->data('orders', [['field' => 'units', 'op' => '>=', 'value' => 10]])['rows'][0][0] < 720);
t('contains is case-insensitive', $aq->data('orders', [['field' => 'region', 'op' => 'contains', 'value' => 'NORTH']])['rows'][0][0] > 0);

// Things that must be refused
t('unknown fish -> OutOfBounds', throws(fn() => $aq->data('nope'), OutOfBoundsException::class));
t('filter on unknown field refused', throws(fn() => $aq->data('revenue', [['field' => 'password', 'op' => '=', 'value' => 'x']])));
t('filter with bad operator refused', throws(fn() => $aq->data('revenue', [['field' => 'region', 'op' => 'LIKE', 'value' => 'x']])));
t('filter with array value on = refused', throws(fn() => $aq->data('revenue', [['field' => 'region', 'op' => '=', 'value' => ['a']]])));
t('filter list not an object refused', throws(fn() => $aq->data('revenue', ['region'])));
t('sum on a text column refused', throws(fn() => Query::run(Stream::load($root . '/data', 'sales.csv'), ['measures' => [['agg' => 'sum', 'field' => 'region']]])));
t('unknown aggregate refused', throws(fn() => Query::run(Stream::load($root . '/data', 'sales.csv'), ['measures' => [['agg' => 'exec', 'field' => 'revenue']]])));
t('groupBy unknown bucket refused', throws(fn() => Query::run(Stream::load($root . '/data', 'sales.csv'), ['groupBy' => 'date:hour', 'measures' => [['agg' => 'count']]])));
t('sort key not in query refused', throws(fn() => Query::run(Stream::load($root . '/data', 'sales.csv'), ['groupBy' => 'region', 'sort' => ['by' => 'zzz'], 'measures' => [['agg' => 'count']]])));

foreach (['../aquariums/demo.json', '..%2Fx.csv', 'sales.php', 'sales.csv/../../api.php', '/etc/passwd', 'a/b.csv', "sales.csv\0.php", '.hidden.csv', ''] as $bad) {
    t('stream file name refused: ' . json_encode($bad), throws(fn() => Stream::load($root . '/data', $bad)));
}
foreach (['../demo', 'demo/../demo', 'DEMO', '', 'demo.json', '..'] as $bad) {
    t('aquarium id refused: ' . json_encode($bad), throws(fn() => Aquarium::load($root, $bad)));
}

// Caps
$big = Query::run(Stream::load($root . '/data', 'sales.csv'), ['select' => ['order_id'], 'limit' => 999999]);
t('limit capped at 5000 (720 rows here)', count($big['rows']) === 720);
$lim = Query::run(Stream::load($root . '/data', 'sales.csv'), ['select' => ['order_id'], 'limit' => 5]);
t('limit 5 honoured', count($lim['rows']) === 5);

// Messy input
$tmp = sys_get_temp_dir() . '/llt' . getmypid();
mkdir($tmp);
file_put_contents($tmp . '/m.csv', "\xEF\xBB\xBFName;Amount;Note\n\"A, Inc\";10.5;\"say \"\"hi\"\"\"\nB;;\n\nC;7;x\n");
$t = Stream::load($tmp, 'm.csv');
t('BOM + semicolon + quotes + blank line + empty number', count($t['rows']) === 3 && $t['columns']['Name'] === 'string' && $t['columns']['Amount'] === 'number' && $t['rows'][0]['Name'] === 'A, Inc' && $t['rows'][1]['Amount'] === null && $t['rows'][0]['Note'] === 'say "hi"');
$s = Query::run($t, ['measures' => [['agg' => 'sum', 'field' => 'Amount'], ['agg' => 'avg', 'field' => 'Amount'], ['agg' => 'count', 'field' => '*']]]);
t('sum/avg skip empty cells, count * counts rows', $s['rows'][0] === [17.5, 8.75, 3], json_encode($s['rows']));
file_put_contents($tmp . '/w.json', json_encode(['rows' => [['k' => 'a', 'v' => 1], ['k' => 'b', 'v' => '2', 'extra' => true]]]));
$j = Stream::load($tmp, 'w.json');
t('JSON {rows:[...]} shape, bool and numeric strings', count($j['rows']) === 2 && $j['columns']['v'] === 'number' && $j['rows'][1]['extra'] === 'true');
file_put_contents($tmp . '/e.csv', '');
t('empty CSV gives no rows', Stream::load($tmp, 'e.csv')['rows'] === []);
$none = Query::run(Stream::load($tmp, 'e.csv'), ['measures' => [['agg' => 'count', 'field' => '*']]]);
t('count over empty table = 0 (one row)', $none['rows'] === [[0]]);
file_put_contents($tmp . '/bad.json', '{"not":"a list"');
t('broken JSON refused', throws(fn() => Stream::load($tmp, 'bad.json')));
array_map('unlink', glob($tmp . '/*'));
rmdir($tmp);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
