<?php

/**
 * Lateral Line: Reader. Turns one CSV or JSON file into a table (column names, column types, rows).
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

/**
 * A table is: ['columns' => [name => 'number'|'date'|'string'], 'rows' => list<list<mixed>>,
 * 'bad' => [name => count of values that could not be read as the column's type], 'truncated' => bool].
 * Rows are positional lists (same order as the columns) to keep big files small in memory.
 */
final class Reader
{
    public const MAX_BYTES = 10485760; // 10 MB
    public const MAX_ROWS  = 100000;
    public const TYPES     = ['number', 'date', 'string'];

    /**
     * Load a file that is already known to be safe (see DataFolder::resolve).
     *
     * @param   string  $path      Full path.
     * @param   string  $ext       'csv' or 'json'.
     * @param   array   $settings  Stream settings: column_types [name => type], date_order 'mdy'|'dmy'.
     *
     * @return  array
     *
     * @throws  \InvalidArgumentException
     */
    public static function load(string $path, string $ext, array $settings = []): array
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException('Stream file not found.');
        }

        if (filesize($path) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Stream file is too large.');
        }

        $truncated = false;
        [$head, $raw] = $ext === 'csv' ? self::readCsv($path, $truncated) : self::readJson($path, $truncated);

        $table = self::typed($head, $raw, $settings);

        $table['truncated'] = $truncated;

        return $table;
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private static function readCsv(string $path, bool &$truncated): array
    {
        $fh = fopen($path, 'rb');

        if ($fh === false) {
            throw new \InvalidArgumentException('Stream file cannot be read.');
        }

        $first = fgets($fh);

        if ($first === false) {
            fclose($fh);

            return [[], []];
        }

        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = ',';
        $best  = substr_count($first, ',');

        foreach ([';', "\t", '|'] as $d) {
            if (substr_count($first, $d) > $best) {
                $best  = substr_count($first, $d);
                $delim = $d;
            }
        }

        rewind($fh);

        $head = null;
        $rows = [];
        $keep = [];

        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($r === [null]) {
                continue; // blank line
            }

            if ($head === null) {
                $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $r[0]);
                $head = [];

                foreach ($r as $i => $h) {
                    $h = trim((string) $h);

                    if ($h !== '' && !in_array($h, $head, true)) {
                        $head[]     = $h;
                        $keep[$i]   = count($head) - 1;
                    }
                }

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }

            $line = array_fill(0, count($head), null);

            foreach ($keep as $i => $pos) {
                if (isset($r[$i])) {
                    $v = trim((string) $r[$i]);

                    if ($v !== '') {
                        $line[$pos] = $v;
                    }
                }
            }

            $rows[] = $line;
        }

        fclose($fh);

        return [$head ?? [], $rows];
    }

    /**
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private static function readJson(string $path, bool &$truncated): array
    {
        $data = json_decode((string) file_get_contents($path), true, 8);

        if (is_array($data) && isset($data['rows']) && is_array($data['rows'])) {
            $data = $data['rows'];
        }

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Stream JSON must be a list of objects.');
        }

        $head = [];
        $objs = [];

        foreach ($data as $r) {
            if (!is_array($r)) {
                continue;
            }

            if (count($objs) >= self::MAX_ROWS) {
                $truncated = true;
                break;
            }

            $o = [];

            foreach ($r as $k => $v) {
                $k = trim((string) $k);

                if ($k === '') {
                    continue;
                }

                if (is_bool($v)) {
                    $v = $v ? 'true' : 'false';
                } elseif (is_array($v)) {
                    $v = json_encode($v);
                } elseif (is_string($v)) {
                    $v = trim($v);
                }

                $o[$k] = $v === '' ? null : $v;

                if (!in_array($k, $head, true)) {
                    $head[] = $k;
                }
            }

            $objs[] = $o;
        }

        $rows = [];

        foreach ($objs as $o) {
            $line = [];

            foreach ($head as $h) {
                $line[] = $o[$h] ?? null;
            }

            $rows[] = $line;
        }

        return [$head, $rows];
    }

    /** Read one cell as a number: handles $1,234.50 and (1,234) and refuses ZIP-like values with a leading zero. */
    public static function toNumber(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }

        if (!is_string($v)) {
            return null;
        }

        $s   = trim($v);
        $neg = false;

        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $neg = true;
            $s   = trim($m[1]);
        }

        $s = preg_replace('/^([-+]?)\s*\$\s*/', '$1', $s);

        if (preg_match('/^[-+]?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        }

        if (!preg_match('/^[-+]?(\d+(\.\d*)?|\.\d+)$/', $s)) {
            return null;
        }

        if (preg_match('/^[-+]?0\d/', $s)) {
            return null; // 01234 is an ID or a ZIP code, not an amount
        }

        $n = (float) $s;

        return $neg ? -$n : $n;
    }

    /** Read one cell as a date and return it as YYYY-MM-DD. */
    public static function toDate(mixed $v, string $order = 'mdy'): ?string
    {
        if (!is_string($v)) {
            return null;
        }

        $s = trim($v);
        $y = $m = $d = 0;

        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})(?:[T ]\d{1,2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $s, $x)) {
            [$y, $m, $d] = [(int) $x[1], (int) $x[2], (int) $x[3]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $s, $x)) {
            if ($order === 'dmy') {
                [$d, $m, $y] = [(int) $x[1], (int) $x[2], (int) $x[3]];
            } else {
                [$m, $d, $y] = [(int) $x[1], (int) $x[2], (int) $x[3]];
            }
        } else {
            return null;
        }

        return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    /**
     * @param   list<string>        $head
     * @param   list<list<mixed>>   $rows
     * @param   array               $settings
     *
     * @return  array
     */
    private static function typed(array $head, array $rows, array $settings): array
    {
        $force = is_array($settings['column_types'] ?? null) ? $settings['column_types'] : [];
        $order = ($settings['date_order'] ?? 'mdy') === 'dmy' ? 'dmy' : 'mdy';
        $cols  = [];
        $bad   = [];

        foreach ($head as $i => $name) {
            $type = $force[$name] ?? null;

            if (!in_array($type, self::TYPES, true)) {
                $type = self::guess($rows, $i, $order);
            }

            $cols[$name] = $type;

            if ($type === 'string') {
                foreach ($rows as $k => $r) {
                    if ($r[$i] !== null) {
                        $rows[$k][$i] = (string) $r[$i];
                    }
                }

                continue;
            }

            $n = 0;

            foreach ($rows as $k => $r) {
                $v = $r[$i];

                if ($v === null) {
                    continue;
                }

                $out = $type === 'number' ? self::toNumber($v) : self::toDate($v, $order);

                if ($out === null) {
                    $n++;
                } elseif ($type === 'number' && floor($out) === $out && abs($out) < 1e15) {
                    $out = (int) $out;
                }

                $rows[$k][$i] = $out;
            }

            if ($n) {
                $bad[$name] = $n;
            }
        }

        return ['columns' => $cols, 'rows' => $rows, 'bad' => $bad];
    }

    /** @param list<list<mixed>> $rows */
    private static function guess(array $rows, int $i, string $order): string
    {
        $num  = true;
        $date = true;
        $seen = false;

        foreach ($rows as $r) {
            $v = $r[$i];

            if ($v === null) {
                continue;
            }

            $seen = true;

            if ($num && self::toNumber($v) === null) {
                $num = false;
            }

            if ($date && self::toDate($v, $order) === null) {
                $date = false;
            }

            if (!$num && !$date) {
                break;
            }
        }

        if (!$seen) {
            return 'string';
        }

        return $num ? 'number' : ($date ? 'date' : 'string');
    }
}
