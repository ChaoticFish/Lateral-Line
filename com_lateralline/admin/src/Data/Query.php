<?php

/**
 * Lateral Line: Query. Filters, groups, totals, pages and sorts a table on the server.
 * The browser never sends a query: it names a fish, and the query comes from the saved Aquarium.
 * Joomla-free so the same code runs in the unit tests.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Data;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Query
{
    public const AGGS       = ['sum', 'count', 'avg', 'min', 'max'];
    public const OPS        = ['=', '!=', '>', '>=', '<', '<=', 'in', 'contains'];
    public const BUCKETS    = ['day', 'month', 'quarter', 'year', 'fy'];
    public const CALCS      = ['add', 'sub', 'mul', 'div'];
    public const MAX_GROUPS = 5000;
    public const MAX_SERIES = 8;
    public const MAX_PAGE   = 100;

    /**
     * Run one saved query against a table.
     *
     * @param   array  $table  See Reader.
     * @param   array  $q      Query from the saved Aquarium (never from the visitor).
     * @param   array  $opts   filters (list of {field, op, value}), search (string), minGroup (int),
     *                         page (int), sortBy (string), sortDir ('asc'|'desc'), fiscalStart (1-12).
     *
     * @return  array  columns, rows, totals (optional), meta.
     *
     * @throws  \InvalidArgumentException
     */
    public static function run(array $table, array $q, array $opts = []): array
    {
        $cols = $table['columns'];
        $pos  = array_flip(array_keys($cols));
        $rows = $table['rows'];

        $filters = array_merge(is_array($q['filters'] ?? null) ? $q['filters'] : [], $opts['filters'] ?? []);
        $checked = [];

        foreach ($filters as $f) {
            $checked[] = self::checkFilter($f, $cols, $pos);
        }

        $read = count($rows);

        if ($checked) {
            $rows = array_values(array_filter($rows, static fn($r) => self::pass($r, $checked)));
        }

        $meta = ['rowsRead' => $read, 'rowsMatched' => count($rows), 'truncated' => !empty($table['truncated'])];
        $min  = max(0, (int) ($opts['minGroup'] ?? 0));

        if (isset($q['measures'])) {
            $out = self::aggregate($rows, $cols, $pos, $q, $opts, $min);
        } else {
            if ($min > 0 && empty($opts['rowsOk'])) {
                throw new \InvalidArgumentException('This Stream does not allow row listings here.');
            }

            $out = self::select($rows, $cols, $pos, $q, $opts);
        }

        $meta = array_merge($meta, $out['meta']);

        if ($min > 0) {
            $meta['minGroup'] = $min;
        }

        $out['meta'] = $meta;

        return $out;
    }

    /**
     * Distinct values of one column with their row counts (for filter drop-downs).
     * Values seen on fewer than $minGroup rows are left out.
     *
     * @return  array{values: list<array{v: mixed, n: int}>, more: bool}
     */
    public static function distinct(array $table, string $column, int $minGroup = 0, int $limit = 300): array
    {
        $pos = array_flip(array_keys($table['columns']));

        if (!isset($pos[$column])) {
            throw new \InvalidArgumentException('Bad filter column.');
        }

        $i      = $pos[$column];
        $counts = [];

        foreach ($table['rows'] as $r) {
            if ($r[$i] !== null) {
                $k = (string) $r[$i];
                $counts[$k] = ($counts[$k] ?? 0) + 1;
            }
        }

        $num = $table['columns'][$column] === 'number';
        $keys = array_keys($counts);

        usort($keys, static function ($a, $b) use ($num) {
            return $num ? ((float) $a <=> (float) $b) : strnatcasecmp((string) $a, (string) $b);
        });

        $out  = [];
        $more = false;

        foreach ($keys as $k) {
            if ($minGroup > 0 && $counts[$k] < $minGroup) {
                continue;
            }

            if (count($out) >= $limit) {
                $more = true;
                break;
            }

            $out[] = ['v' => $num ? $k + 0 : (string) $k, 'n' => $counts[$k]];
        }

        return ['values' => $out, 'more' => $more];
    }

    private static function checkFilter(mixed $f, array $cols, array $pos): array
    {
        if (!is_array($f) || !isset($f['field'], $f['op']) || !is_string($f['field']) || !isset($pos[$f['field']])) {
            throw new \InvalidArgumentException('Bad filter field.');
        }

        if (!in_array($f['op'], self::OPS, true)) {
            throw new \InvalidArgumentException('Bad filter operator.');
        }

        $v = $f['value'] ?? null;

        if ($f['op'] === 'in') {
            if (!is_array($v) || count($v) > 200) {
                throw new \InvalidArgumentException('Bad filter value.');
            }

            foreach ($v as $x) {
                if (!is_scalar($x)) {
                    throw new \InvalidArgumentException('Bad filter value.');
                }
            }
        } elseif (!is_scalar($v)) {
            throw new \InvalidArgumentException('Bad filter value.');
        }

        return ['i' => $pos[$f['field']], 'num' => $cols[$f['field']] === 'number', 'op' => $f['op'], 'v' => $v];
    }

    /** @param list<array<string,mixed>> $filters */
    private static function pass(array $r, array $filters): bool
    {
        foreach ($filters as $f) {
            $v = $r[$f['i']];

            if ($v === null) {
                return false;
            }

            $num = $f['num'];
            $op  = $f['op'];
            $t   = $f['v'];

            if ($op === 'in') {
                $hit = false;

                foreach ($t as $x) {
                    if ($num ? (float) $v === (float) $x : (string) $v === (string) $x) {
                        $hit = true;
                        break;
                    }
                }

                if (!$hit) {
                    return false;
                }

                continue;
            }

            if ($op === 'contains') {
                if (stripos((string) $v, (string) $t) === false) {
                    return false;
                }

                continue;
            }

            $c = $num ? (float) $v <=> (float) $t : strcmp((string) $v, (string) $t);

            $ok = match ($op) {
                '='     => $c === 0,
                '!='    => $c !== 0,
                '>'     => $c > 0,
                '>='    => $c >= 0,
                '<'     => $c < 0,
                default => $c <= 0,
            };

            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /* ---------- row listings (tables) ---------- */

    private static function select(array $rows, array $cols, array $pos, array $q, array $opts): array
    {
        $sel = $q['select'] ?? null;

        if (!is_array($sel) || !$sel || count($sel) > 40) {
            throw new \InvalidArgumentException('Query needs select or measures.');
        }

        $defs  = [];
        $take  = [];
        $total = [];

        foreach ($sel as $s) {
            $s = is_string($s) ? ['field' => $s] : $s;

            if (!is_array($s) || !isset($s['field']) || !is_string($s['field']) || !isset($pos[$s['field']])) {
                throw new \InvalidArgumentException('Bad select field.');
            }

            $type = $cols[$s['field']];
            $d    = [
                'key'    => $s['field'],
                'label'  => (string) ($s['label'] ?? self::nice($s['field'])),
                'type'   => $type === 'number' ? 'number' : 'string',
                'format' => (string) ($s['format'] ?? ($type === 'number' ? 'number' : ($type === 'date' ? 'date' : 'text'))),
            ];

            if (isset($s['decimals'])) {
                $d['decimals'] = (string) max(0, min(6, (int) $s['decimals']));
            }

            $defs[]  = $d;
            $take[]  = $pos[$s['field']];
            $total[] = ($s['total'] ?? null) === 'sum' && $type === 'number';
        }

        // search: a visitor's words, matched against the text columns that are on screen
        $search = trim((string) ($opts['search'] ?? ''));

        if ($search !== '') {
            $textPos = [];

            foreach ($defs as $k => $d) {
                if ($cols[$d['key']] !== 'number') {
                    $textPos[] = $take[$k];
                }
            }

            if ($textPos) {
                $rows = array_values(array_filter($rows, static function ($r) use ($textPos, $search) {
                    foreach ($textPos as $p) {
                        if ($r[$p] !== null && stripos((string) $r[$p], $search) !== false) {
                            return true;
                        }
                    }

                    return false;
                }));
            }
        }

        $matched = count($rows);

        // sort: the visitor may re-sort by any column that is on screen; otherwise the saved sort applies
        $sp  = null;
        $dir = 1;
        $want = $opts['sortBy'] ?? null;

        foreach ($defs as $k => $d) {
            if ($want !== null && $d['key'] === $want) {
                $sp  = $take[$k];
                $dir = ($opts['sortDir'] ?? 'asc') === 'desc' ? -1 : 1;
            }
        }

        if ($sp === null && isset($q['sort']['by'])) {
            if (!is_string($q['sort']['by']) || !isset($pos[$q['sort']['by']])) {
                throw new \InvalidArgumentException('Bad sort field.');
            }

            $sp  = $pos[$q['sort']['by']];
            $dir = ($q['sort']['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        }

        if ($sp !== null) {
            $isNum = array_values($cols)[$sp] === 'number';

            usort($rows, static function ($a, $b) use ($sp, $dir, $isNum) {
                $x = $a[$sp];
                $y = $b[$sp];

                if ($x === null || $y === null) {
                    return $x === $y ? 0 : ($x === null ? 1 : -1); // empty values always last
                }

                return $dir * ($isNum ? $x <=> $y : strnatcasecmp((string) $x, (string) $y));
            });
        }

        $size = max(1, min((int) ($q['pageSize'] ?? 25), self::MAX_PAGE));
        $page = max(1, (int) ($opts['page'] ?? 1));
        $pages = max(1, (int) ceil($matched / $size));
        $page = min($page, $pages);

        $out = [];

        foreach (array_slice($rows, ($page - 1) * $size, $size) as $r) {
            $line = [];

            foreach ($take as $p) {
                $line[] = $r[$p];
            }

            $out[] = $line;
        }

        $res = ['columns' => $defs, 'rows' => $out, 'meta' => ['page' => $page, 'pages' => $pages, 'pageSize' => $size, 'matched' => $matched]];

        if (in_array(true, $total, true)) {
            $t = [];

            foreach ($take as $k => $p) {
                $s = 0.0;

                if ($total[$k]) {
                    foreach ($rows as $r) {
                        $s += (float) ($r[$p] ?? 0);
                    }

                    $t[] = round($s, 4);
                } else {
                    $t[] = null;
                }
            }

            $res['totals'] = $t;
        }

        return $res;
    }

    /* ---------- totals, groups and series (charts, KPIs, summary tables) ---------- */

    private static function blank(): array
    {
        return ['r' => 0, 'n' => 0, 's' => 0.0, 'min' => null, 'max' => null];
    }

    private static function merge(array $a, array $b): array
    {
        $a['r'] += $b['r'];
        $a['n'] += $b['n'];
        $a['s'] += $b['s'];
        $a['min'] = $a['min'] === null ? $b['min'] : ($b['min'] === null ? $a['min'] : min($a['min'], $b['min']));
        $a['max'] = $a['max'] === null ? $b['max'] : ($b['max'] === null ? $a['max'] : max($a['max'], $b['max']));

        return $a;
    }

    private static function finish(string $agg, array $a): int|float|null
    {
        return match ($agg) {
            'count' => $a['n'],
            'sum'   => round($a['s'], 4),
            'avg'   => $a['n'] ? round($a['s'] / $a['n'], 4) : null,
            'min'   => $a['min'],
            default => $a['max'],
        };
    }

    /** @return array{0: string, 1: ?string} column and bucket */
    private static function splitBy(mixed $by, array $pos, string $what): array
    {
        if (!is_string($by)) {
            throw new \InvalidArgumentException('Bad ' . $what . '.');
        }

        [$col, $bucket] = array_pad(explode(':', $by, 2), 2, null);

        if (!isset($pos[$col]) || ($bucket !== null && !in_array($bucket, self::BUCKETS, true))) {
            throw new \InvalidArgumentException('Bad ' . $what . '.');
        }

        return [$col, $bucket];
    }

    private static function aggregate(array $rows, array $cols, array $pos, array $q, array $opts, int $min): array
    {
        $measures = $q['measures'];

        if (!is_array($measures) || !$measures || count($measures) > 8) {
            throw new \InvalidArgumentException('Bad measures.');
        }

        $fy    = max(1, min(12, (int) ($opts['fiscalStart'] ?? 1)));
        $group = $gb = $series = $sb = null;

        if (isset($q['groupBy'])) {
            [$group, $gb] = self::splitBy($q['groupBy'], $pos, 'groupBy');
        }

        if (isset($q['seriesBy'])) {
            if ($group === null) {
                throw new \InvalidArgumentException('seriesBy needs groupBy.');
            }

            [$series, $sb] = self::splitBy($q['seriesBy'], $pos, 'seriesBy');
        }

        // measure definitions: real aggregates first-class, calc measures read the others by key
        $defs  = [];
        $aggs  = [];
        $calcs = [];
        $keys  = [];

        foreach ($measures as $m) {
            if (!is_array($m)) {
                throw new \InvalidArgumentException('Bad aggregate.');
            }

            $isCalc = isset($m['calc']);
            $field  = $m['field'] ?? '*';
            $key    = (string) ($m['as'] ?? ($isCalc ? 'calc_' . count($defs) : ($m['agg'] ?? '') . '_' . ($field === '*' ? 'rows' : $field)));

            if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $key) || in_array($key, $keys, true)) {
                throw new \InvalidArgumentException('Bad measure name.');
            }

            if ($isCalc) {
                $c = $m['calc'];

                if (!is_array($c) || count($c) !== 3 || !in_array($c[0], self::CALCS, true) || !is_string($c[1]) || !is_string($c[2])) {
                    throw new \InvalidArgumentException('Bad calc.');
                }

                $calcs[] = ['key' => $key, 'op' => $c[0], 'a' => $c[1], 'b' => $c[2], 'at' => count($defs)];
            } else {
                if (!isset($m['agg']) || !in_array($m['agg'], self::AGGS, true)) {
                    throw new \InvalidArgumentException('Bad aggregate.');
                }

                if ($field === '*') {
                    if ($m['agg'] !== 'count') {
                        throw new \InvalidArgumentException('Only count can use *.');
                    }
                } elseif (!is_string($field) || !isset($pos[$field])) {
                    throw new \InvalidArgumentException('Bad measure field.');
                } elseif ($m['agg'] !== 'count' && $cols[$field] !== 'number') {
                    throw new \InvalidArgumentException('That aggregate needs a number column.');
                }

                $aggs[] = ['key' => $key, 'agg' => $m['agg'], 'p' => $field === '*' ? null : $pos[$field]];
            }

            $d = [
                'key'    => $key,
                'label'  => (string) ($m['label'] ?? self::nice($key)),
                'type'   => 'number',
                'format' => (string) ($m['format'] ?? 'number'),
            ];

            if (isset($m['decimals'])) {
                $d['decimals'] = (string) max(0, min(6, (int) $m['decimals']));
            }

            $defs[] = $d;
            $keys[] = $key;
        }

        foreach ($calcs as $c) {
            if (!in_array($c['a'], $keys, true) || !in_array($c['b'], $keys, true) || $c['a'] === $c['key'] || $c['b'] === $c['key']) {
                throw new \InvalidArgumentException('Bad calc.');
            }
        }

        if ($series !== null && (count($defs) !== 1 || $calcs)) {
            throw new \InvalidArgumentException('seriesBy needs exactly one plain measure.');
        }

        $na = count($aggs);

        if ($na === 0) {
            throw new \InvalidArgumentException('Query needs at least one plain measure.');
        }

        // accumulate
        $acc    = [];
        $gp     = $group === null ? null : $pos[$group];
        $sp     = $series === null ? null : $pos[$series];
        $gtype  = $group === null ? null : $cols[$group];

        foreach ($rows as $r) {
            $g = $gp === null ? '' : self::bucketOf($r[$gp], $gb, $fy);
            $s = $sp === null ? '' : self::bucketOf($r[$sp], $sb, $fy);

            if (!isset($acc[$g][$s])) {
                $acc[$g][$s] = array_fill(0, max(1, $na), self::blank());
            }

            $cell = &$acc[$g][$s];

            foreach ($aggs as $i => $m) {
                $cell[$i]['r']++;

                if ($m['p'] === null) {
                    $cell[$i]['n']++;

                    continue;
                }

                $v = $r[$m['p']];

                if ($v === null) {
                    continue;
                }

                if ($m['agg'] === 'count') {
                    $cell[$i]['n']++;

                    continue;
                }

                $v = (float) $v;
                $cell[$i]['n']++;
                $cell[$i]['s'] += $v;
                $cell[$i]['min'] = $cell[$i]['min'] === null ? $v : min($cell[$i]['min'], $v);
                $cell[$i]['max'] = $cell[$i]['max'] === null ? $v : max($cell[$i]['max'], $v);
            }

            unset($cell);
        }

        if ($group === null && !$acc) {
            $acc[''][''] = array_fill(0, max(1, $na), self::blank());
        }

        $result = $series !== null
            ? self::pivot($acc, $aggs[0], $defs[0], $q, $group, $gb, $min, $opts)
            : self::flat($acc, $aggs, $calcs, $defs, $q, $group, $gb, $min, $opts, $na);

        return $result;
    }

    private static function nameOf(string $col, ?string $bucket, array $q, string $labelKey): array
    {
        return [
            'key'    => $bucket ? $col . '_' . $bucket : $col,
            'label'  => (string) ($q[$labelKey] ?? self::nice($col)),
            'type'   => 'string',
            'format' => $bucket === 'month' ? 'month' : ($bucket === 'day' ? 'date' : 'text'),
        ];
    }

    private static function flat(array $acc, array $aggs, array $calcs, array $defs, array $q, ?string $group, ?string $gb, int $min, array $opts, int $na): array
    {
        // one line per group; a group is hidden when it covers fewer rows than the Stream's minimum
        $lines  = [];
        $hidden = [];
        $groups = array_keys($acc);

        // top N groups by the first plain measure; the rest fold into "Other"
        $top = isset($q['top']) ? max(1, min(50, (int) $q['top'])) : 0;

        if ($top && $group !== null && count($groups) > $top + 1) {
            $first = $aggs[0] ?? null;

            if ($first === null || !in_array($first['agg'], ['sum', 'count'], true)) {
                throw new \InvalidArgumentException('top needs a sum or count measure first.');
            }

            usort($groups, static function ($a, $b) use ($acc, $first) {
                $va = self::finish($first['agg'], $acc[$a][''][0]) ?? 0;
                $vb = self::finish($first['agg'], $acc[$b][''][0]) ?? 0;

                return $vb <=> $va;
            });

            $other = array_fill(0, max(1, $na), self::blank());

            foreach (array_slice($groups, $top) as $g) {
                foreach ($acc[$g][''] as $i => $cell) {
                    $other[$i] = self::merge($other[$i], $cell);
                }

                unset($acc[$g]);
            }

            $acc['Other'][''] = $other;
            $groups = array_merge(array_slice($groups, 0, $top), ['Other']);
        }

        foreach ($groups as $g) {
            $cells = $acc[$g][''];
            $vals  = [];

            foreach ($aggs as $i => $m) {
                $vals[$m['key']] = self::finish($m['agg'], $cells[$i]);
            }

            $rowsInGroup = $cells[0]['r'];
            $hide        = $min > 0 && $rowsInGroup < $min;

            $line = [];

            if ($group !== null) {
                $line[] = (string) $g;
            }

            $ai = 0;

            foreach ($defs as $i => $d) {
                $isCalc = false;

                foreach ($calcs as $c) {
                    if ($c['key'] === $d['key']) {
                        $isCalc = true;
                        $line[] = $hide ? null : self::calc($c['op'], $vals[$c['a']] ?? self::lookup($line, $defs, $c['a'], $group !== null), $vals[$c['b']] ?? self::lookup($line, $defs, $c['b'], $group !== null));
                    }
                }

                if (!$isCalc) {
                    $line[] = $hide ? null : $vals[$d['key']];
                }
            }

            if ($hide) {
                $hidden[] = [count($lines), $group !== null ? 1 : 0, count($defs)];
            }

            $lines[] = $line;
        }

        // sorting
        $outDefs = $group !== null ? array_merge([self::nameOf($group, $gb, $q, 'groupLabel')], $defs) : $defs;
        $names   = array_column($outDefs, 'key');

        if (isset($q['sort']['by'])) {
            $idx = array_search($q['sort']['by'], $names, true);

            if ($idx === false) {
                throw new \InvalidArgumentException('Bad sort key.');
            }

            $dir = ($q['sort']['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        } elseif ($group !== null) {
            $idx = $gb ? 0 : 1;
            $dir = $gb ? 1 : -1;
        } else {
            $idx = null;
            $dir = 1;
        }

        if ($idx !== null && $lines) {
            $order = range(0, count($lines) - 1);

            usort($order, static function ($a, $b) use ($lines, $idx, $dir) {
                $x = $lines[$a][$idx];
                $y = $lines[$b][$idx];

                if ($x === null || $y === null) {
                    return $x === $y ? 0 : ($x === null ? 1 : -1);
                }

                return $dir * ($x <=> $y);
            });

            $sorted = [];
            $remap  = [];

            foreach ($order as $n => $o) {
                $sorted[$n] = $lines[$o];
                $remap[$o]  = $n;
            }

            $lines = $sorted;

            foreach ($hidden as $k => $h) {
                $hidden[$k][0] = $remap[$h[0]];
            }
        }

        $limit = max(1, min((int) ($q['limit'] ?? self::MAX_GROUPS), self::MAX_GROUPS));
        $lines = array_slice($lines, 0, $limit);

        $suppressed = [];

        foreach ($hidden as $h) {
            if ($h[0] < $limit) {
                for ($c = $h[1]; $c < $h[1] + $h[2]; $c++) {
                    $suppressed[] = [$h[0], $c];
                }
            }
        }

        $res = ['columns' => $outDefs, 'rows' => $lines, 'meta' => ['groups' => count($lines)]];

        if ($suppressed) {
            $res['meta']['suppressed'] = array_slice($suppressed, 0, 5000);
            $res['meta']['hiddenGroups'] = count($hidden);
        }

        if (!empty($q['totals']) && $group !== null) {
            $res['totals'] = self::totalsRow($lines, $outDefs, $aggs, $calcs, $group !== null, $suppressed);
        }

        return $res;
    }

    /** Value of an already-computed measure in the current line (for calc measures built on other calc measures). */
    private static function lookup(array $line, array $defs, string $key, bool $hasGroup): mixed
    {
        foreach ($defs as $i => $d) {
            if ($d['key'] === $key) {
                return $line[$i + ($hasGroup ? 1 : 0)] ?? null;
            }
        }

        return null;
    }

    private static function calc(string $op, mixed $a, mixed $b): int|float|null
    {
        if ($a === null || $b === null) {
            return null;
        }

        return match ($op) {
            'add'   => round($a + $b, 6),
            'sub'   => round($a - $b, 6),
            'mul'   => round($a * $b, 6),
            default => (float) $b === 0.0 ? null : round($a / $b, 6),
        };
    }

    /**
     * Totals row: only for sum and count measures, and only over the groups that are visible,
     * so the total never gives away a hidden group.
     */
    private static function totalsRow(array $lines, array $outDefs, array $aggs, array $calcs, bool $hasGroup, array $suppressed): array
    {
        $hide = [];

        foreach ($suppressed as $s) {
            $hide[$s[0]] = true;
        }

        $totals = [];
        $by     = [];
        $off    = $hasGroup ? 1 : 0;

        foreach ($outDefs as $c => $d) {
            if ($hasGroup && $c === 0) {
                $totals[] = null;

                continue;
            }

            $agg = null;

            foreach ($aggs as $m) {
                if ($m['key'] === $d['key']) {
                    $agg = $m['agg'];
                }
            }

            if ($agg === 'sum' || $agg === 'count') {
                $sum = 0.0;

                foreach ($lines as $i => $l) {
                    if (!isset($hide[$i])) {
                        $sum += (float) ($l[$c] ?? 0);
                    }
                }

                $totals[]       = round($sum, 4);
                $by[$d['key']]  = round($sum, 4);
            } else {
                $totals[] = null;
            }
        }

        foreach ($calcs as $cd) {
            if (isset($by[$cd['a']], $by[$cd['b']])) {
                foreach ($outDefs as $c => $d) {
                    if ($d['key'] === $cd['key']) {
                        $totals[$c] = self::calc($cd['op'], $by[$cd['a']], $by[$cd['b']]);
                    }
                }
            }
        }

        return $totals;
    }

    private static function pivot(array $acc, array $agg, array $def, array $q, string $group, ?string $gb, int $min, array $opts): array
    {
        // series ordered by their total, biggest first; past eight they fold into "Other"
        $tot = [];

        foreach ($acc as $per) {
            foreach ($per as $s => $cells) {
                $tot[$s] = ($tot[$s] ?? 0.0) + (float) ($agg['agg'] === 'count' ? $cells[0]['n'] : $cells[0]['s']);
            }
        }

        arsort($tot);
        $series = array_keys($tot);
        $limit  = max(1, min((int) ($q['seriesLimit'] ?? self::MAX_SERIES), self::MAX_SERIES));

        if (count($series) > $limit + 1) {
            $keep  = array_slice($series, 0, $limit);
            $fold  = array_slice($series, $limit);

            foreach ($acc as $g => $per) {
                $other = self::blank();
                $any   = false;

                foreach ($fold as $s) {
                    if (isset($per[$s])) {
                        $other = self::merge($other, $per[$s][0]);
                        $any   = true;

                        unset($acc[$g][$s]);
                    }
                }

                if ($any) {
                    $acc[$g]['Other'] = [$other];
                }
            }

            $series = array_merge($keep, ['Other']);
        }

        $groups = array_keys($acc);
        sort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        if ($gb === null) {
            // plain groups: biggest first, like the flat charts
            usort($groups, static function ($a, $b) use ($acc, $agg) {
                $sa = 0.0;
                $sb = 0.0;

                foreach ($acc[$a] as $c) {
                    $sa += (float) (self::finish($agg['agg'], $c[0]) ?? 0);
                }

                foreach ($acc[$b] as $c) {
                    $sb += (float) (self::finish($agg['agg'], $c[0]) ?? 0);
                }

                return $sb <=> $sa;
            });
        }

        $groups = array_slice($groups, 0, max(1, min((int) ($q['limit'] ?? self::MAX_GROUPS), self::MAX_GROUPS)));
        $defs   = [self::nameOf($group, $gb, $q, 'groupLabel')];

        foreach ($series as $s) {
            $defs[] = [
                'key'    => 's_' . $s,
                'label'  => $s === '' ? '(none)' : (string) $s,
                'type'   => 'number',
                'format' => $def['format'],
            ] + (isset($def['decimals']) ? ['decimals' => $def['decimals']] : []);
        }

        $lines      = [];
        $suppressed = [];

        foreach ($groups as $ri => $g) {
            $line = [(string) $g];

            foreach ($series as $ci => $s) {
                $cell = $acc[$g][$s][0] ?? null;

                if ($cell !== null && $min > 0 && $cell['r'] < $min) {
                    $line[]       = null;
                    $suppressed[] = [$ri, $ci + 1];

                    continue;
                }

                $line[] = $cell === null ? null : self::finish($agg['agg'], $cell);
            }

            $lines[] = $line;
        }

        $res = ['columns' => $defs, 'rows' => $lines, 'meta' => ['groups' => count($lines), 'series' => count($series)]];

        if ($suppressed) {
            $res['meta']['suppressed'] = array_slice($suppressed, 0, 5000);
            $res['meta']['hiddenGroups'] = count($suppressed);
        }

        if (!empty($q['totals']) && in_array($agg['agg'], ['sum', 'count'], true)) {
            $hide = [];

            foreach ($suppressed as $s) {
                $hide[$s[0] . ':' . $s[1]] = true;
            }

            $t = [null];

            foreach ($series as $ci => $s) {
                $sum = 0.0;

                foreach ($lines as $ri => $l) {
                    if (!isset($hide[$ri . ':' . ($ci + 1)])) {
                        $sum += (float) ($l[$ci + 1] ?? 0);
                    }
                }

                $t[] = round($sum, 4);
            }

            $res['totals'] = $t;
        }

        return $res;
    }

    private static function bucketOf(mixed $v, ?string $bucket, int $fiscalStart): string
    {
        if ($v === null || $v === '') {
            return '(none)';
        }

        if ($bucket === null) {
            return (string) $v;
        }

        if (!preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?/', (string) $v, $m)) {
            return '(unknown date)';
        }

        $y  = (int) $m[1];
        $mo = (int) $m[2];

        return match ($bucket) {
            'year'    => $m[1],
            'month'   => $m[1] . '-' . $m[2],
            'quarter' => $m[1] . '-Q' . (int) ceil($mo / 3),
            'fy'      => 'FY' . ($fiscalStart > 1 && $mo >= $fiscalStart ? $y + 1 : $y),
            default   => isset($m[3]) ? $m[1] . '-' . $m[2] . '-' . $m[3] : '(unknown date)',
        };
    }

    private static function nice(string $s): string
    {
        return ucfirst(trim(str_replace('_', ' ', $s)));
    }
}
