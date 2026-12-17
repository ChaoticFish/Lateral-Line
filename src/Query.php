<?php
/**
 * Lateral Line: Query. Filters, groups, totals and sorts a table on the server.
 *
 * @package    Lateral Line
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace LateralLine;

final class Query
{
    private const AGGS    = ['sum', 'count', 'avg', 'min', 'max'];
    private const OPS     = ['=', '!=', '>', '>=', '<', '<=', 'in', 'contains'];
    private const BUCKETS = ['day', 'month', 'year'];
    private const MAX_OUT = 5000;

    /**
     * @param array{columns: array<string,string>, rows: list<array<string,mixed>>} $table
     * @param array<string,mixed>  $q       query from the saved Aquarium file
     * @param list<array<string,mixed>> $extra  filters coming from the visitor (checked the same way)
     *
     * @return array{columns: list<array<string,string>>, rows: list<list<mixed>>, meta: array<string,int>}
     *
     * @throws \InvalidArgumentException
     */
    public static function run(array $table, array $q, array $extra = []): array
    {
        $cols    = $table['columns'];
        $rows    = $table['rows'];
        $filters = array_merge(is_array($q['filters'] ?? null) ? $q['filters'] : [], $extra);

        foreach ($filters as $f) {
            self::checkFilter($f, $cols);
        }

        $read = count($rows);

        if ($filters) {
            $rows = array_values(array_filter($rows, static fn($r) => self::pass($r, $filters, $cols)));
        }

        $matched = count($rows);
        $limit   = max(1, min((int) ($q['limit'] ?? self::MAX_OUT), self::MAX_OUT));

        $out = isset($q['measures']) ? self::aggregate($rows, $cols, $q, $limit) : self::select($rows, $cols, $q, $limit);

        $out['meta'] = ['rowsRead' => $read, 'rowsMatched' => $matched];

        return $out;
    }

    /** @param array<string,string> $cols */
    private static function checkFilter(mixed $f, array $cols): void
    {
        if (!is_array($f) || !isset($f['field'], $f['op']) || !is_string($f['field']) || !isset($cols[$f['field']])) {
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
    }

    /**
     * @param array<string,mixed> $r
     * @param list<array<string,mixed>> $filters
     * @param array<string,string> $cols
     */
    private static function pass(array $r, array $filters, array $cols): bool
    {
        foreach ($filters as $f) {
            $v   = $r[$f['field']] ?? null;
            $num = $cols[$f['field']] === 'number';
            $op  = $f['op'];
            $t   = $f['value'];

            if ($v === null) {
                return false;
            }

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
                '='  => $c === 0,
                '!=' => $c !== 0,
                '>'  => $c > 0,
                '>=' => $c >= 0,
                '<'  => $c < 0,
                default => $c <= 0,
            };

            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,string> $cols
     * @param array<string,mixed> $q
     * @return array{columns: list<array<string,string>>, rows: list<list<mixed>>}
     */
    private static function select(array $rows, array $cols, array $q, int $limit): array
    {
        $sel = $q['select'] ?? null;

        if (!is_array($sel) || !$sel) {
            throw new \InvalidArgumentException('Query needs select or measures.');
        }

        $defs = [];

        foreach ($sel as $s) {
            $s = is_string($s) ? ['field' => $s] : $s;

            if (!is_array($s) || !isset($s['field']) || !is_string($s['field']) || !isset($cols[$s['field']])) {
                throw new \InvalidArgumentException('Bad select field.');
            }

            $defs[] = [
                'key'    => $s['field'],
                'label'  => (string) ($s['label'] ?? self::nice($s['field'])),
                'type'   => $cols[$s['field']],
                'format' => (string) ($s['format'] ?? ($cols[$s['field']] === 'number' ? 'number' : 'text')),
            ];

            if (isset($s['decimals'])) {
                $defs[count($defs) - 1]['decimals'] = (string) (int) $s['decimals'];
            }
        }

        $sortKey = $q['sort']['by'] ?? null;
        $dir     = ($q['sort']['dir'] ?? 'asc') === 'desc' ? -1 : 1;

        if ($sortKey !== null) {
            if (!is_string($sortKey) || !isset($cols[$sortKey])) {
                throw new \InvalidArgumentException('Bad sort field.');
            }

            usort($rows, static function ($a, $b) use ($sortKey, $dir) {
                return $dir * (($a[$sortKey] ?? null) <=> ($b[$sortKey] ?? null));
            });
        }

        $out = [];

        foreach (array_slice($rows, 0, $limit) as $r) {
            $line = [];

            foreach ($defs as $d) {
                $line[] = $r[$d['key']] ?? null;
            }

            $out[] = $line;
        }

        return ['columns' => $defs, 'rows' => $out];
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param array<string,string> $cols
     * @param array<string,mixed> $q
     * @return array{columns: list<array<string,string>>, rows: list<list<mixed>>}
     */
    private static function aggregate(array $rows, array $cols, array $q, int $limit): array
    {
        $measures = $q['measures'];

        if (!is_array($measures) || !$measures || count($measures) > 8) {
            throw new \InvalidArgumentException('Bad measures.');
        }

        $group  = null;
        $bucket = null;
        $defs   = [];

        if (isset($q['groupBy'])) {
            if (!is_string($q['groupBy'])) {
                throw new \InvalidArgumentException('Bad groupBy.');
            }

            [$group, $bucket] = array_pad(explode(':', $q['groupBy'], 2), 2, null);

            if (!isset($cols[$group]) || ($bucket !== null && !in_array($bucket, self::BUCKETS, true))) {
                throw new \InvalidArgumentException('Bad groupBy.');
            }

            $defs[] = [
                'key'    => $bucket ? $group . '_' . $bucket : $group,
                'label'  => (string) ($q['groupLabel'] ?? self::nice($group)),
                'type'   => 'string',
                'format' => $bucket === 'month' ? 'month' : ($bucket ? 'date' : 'text'),
            ];
        }

        $ms = [];

        foreach ($measures as $m) {
            if (!is_array($m) || !isset($m['agg']) || !in_array($m['agg'], self::AGGS, true)) {
                throw new \InvalidArgumentException('Bad aggregate.');
            }

            $field = $m['field'] ?? '*';

            if ($field === '*') {
                if ($m['agg'] !== 'count') {
                    throw new \InvalidArgumentException('Only count can use *.');
                }
            } elseif (!is_string($field) || !isset($cols[$field])) {
                throw new \InvalidArgumentException('Bad measure field.');
            } elseif ($m['agg'] !== 'count' && $cols[$field] !== 'number') {
                throw new \InvalidArgumentException('That aggregate needs a number column.');
            }

            $key  = (string) ($m['as'] ?? $m['agg'] . '_' . ($field === '*' ? 'rows' : $field));
            $d    = [
                'key'    => $key,
                'label'  => (string) ($m['label'] ?? self::nice($key)),
                'type'   => 'number',
                'format' => (string) ($m['format'] ?? 'number'),
            ];

            if (isset($m['decimals'])) {
                $d['decimals'] = (string) max(0, min(6, (int) $m['decimals']));
            }

            $defs[] = $d;
            $ms[]   = ['agg' => $m['agg'], 'field' => $field];
        }

        // accumulate
        $groups = [];

        foreach ($rows as $r) {
            $g = '';

            if ($group !== null) {
                $g = self::groupValue($r[$group] ?? null, $bucket);
            }

            if (!isset($groups[$g])) {
                $groups[$g] = array_fill(0, count($ms), ['n' => 0, 's' => 0.0, 'min' => null, 'max' => null]);
            }

            foreach ($ms as $i => $m) {
                $a = &$groups[$g][$i];

                if ($m['field'] === '*') {
                    $a['n']++;
                } else {
                    $v = $r[$m['field']] ?? null;

                    if ($v !== null) {
                        $v = (float) $v;
                        $a['n']++;
                        $a['s'] += $v;
                        $a['min'] = $a['min'] === null ? $v : min($a['min'], $v);
                        $a['max'] = $a['max'] === null ? $v : max($a['max'], $v);
                    }
                }

                unset($a);
            }
        }

        if ($group === null && !$groups) {
            $groups[''] = array_fill(0, count($ms), ['n' => 0, 's' => 0.0, 'min' => null, 'max' => null]);
        }

        $out = [];

        foreach ($groups as $g => $accs) {
            $line = $group !== null ? [(string) $g] : [];

            foreach ($ms as $i => $m) {
                $a      = $accs[$i];
                $line[] = match ($m['agg']) {
                    'count' => $a['n'],
                    'sum'   => round($a['s'], 4),
                    'avg'   => $a['n'] ? round($a['s'] / $a['n'], 4) : null,
                    'min'   => $a['min'],
                    default => $a['max'],
                };
            }

            $out[] = $line;
        }

        // sort: by key if given, else buckets run oldest first and other groups biggest first
        $keys = array_column($defs, 'key');

        if (isset($q['sort']['by'])) {
            $idx = array_search($q['sort']['by'], $keys, true);

            if ($idx === false) {
                throw new \InvalidArgumentException('Bad sort key.');
            }

            $dir = ($q['sort']['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        } elseif ($group !== null) {
            $idx = $bucket ? 0 : 1;
            $dir = $bucket ? 1 : -1;
        } else {
            $idx = null;
            $dir = 1;
        }

        if ($idx !== null) {
            usort($out, static fn($a, $b) => $dir * ($a[$idx] <=> $b[$idx]));
        }

        return ['columns' => $defs, 'rows' => array_slice($out, 0, $limit)];
    }

    private static function groupValue(mixed $v, ?string $bucket): string
    {
        if ($v === null || $v === '') {
            return '(none)';
        }

        if ($bucket === null) {
            return (string) $v;
        }

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m)) {
            return '(unknown date)';
        }

        return match ($bucket) {
            'year'  => $m[1],
            'month' => $m[1] . '-' . $m[2],
            default => $m[1] . '-' . $m[2] . '-' . $m[3],
        };
    }

    private static function nice(string $s): string
    {
        $s = trim(str_replace('_', ' ', $s));

        return ucfirst($s);
    }
}
