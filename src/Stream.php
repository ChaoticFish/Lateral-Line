<?php
/**
 * Lateral Line: Streams. A Stream turns one local data file (CSV or JSON) into a table.
 *
 * @package    Lateral Line
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace LateralLine;

final class Stream
{
    public const MAX_BYTES = 10485760; // 10 MB
    public const MAX_ROWS  = 100000;

    /**
     * Load one data file from $dir.
     *
     * @return array{columns: array<string,string>, rows: list<array<string,mixed>>}
     *         columns maps name => 'number' | 'string'
     *
     * @throws \InvalidArgumentException
     */
    public static function load(string $dir, string $file): array
    {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}\.(csv|json)$/', $file, $m)) {
            throw new \InvalidArgumentException('Bad stream file name.');
        }

        $base = realpath($dir);
        $path = $base === false ? false : realpath($base . DIRECTORY_SEPARATOR . $file);

        if ($path === false || strncmp($path, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0 || !is_file($path)) {
            throw new \InvalidArgumentException('Stream file not found.');
        }

        if (filesize($path) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Stream file is too large.');
        }

        $rows = $m[1] === 'csv' ? self::readCsv($path) : self::readJson($path);

        return self::typed($rows);
    }

    /** @return list<array<string,mixed>> */
    private static function readCsv(string $path): array
    {
        $fh = fopen($path, 'rb');

        if ($fh === false) {
            throw new \InvalidArgumentException('Stream file cannot be read.');
        }

        $first = fgets($fh);

        if ($first === false) {
            fclose($fh);
            return [];
        }

        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = ',';
        $best  = substr_count($first, ',');

        foreach ([';' => ';', "\t" => "\t"] as $d) {
            if (substr_count($first, $d) > $best) {
                $best  = substr_count($first, $d);
                $delim = $d;
            }
        }

        rewind($fh);
        $head = null;
        $rows = [];

        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($r === [null]) {
                continue; // blank line
            }

            if ($head === null) {
                $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $r[0]);
                $head = array_map(static fn($h) => trim((string) $h), $r);
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                break;
            }

            $row = [];

            foreach ($head as $i => $name) {
                if ($name === '') {
                    continue;
                }

                $v         = isset($r[$i]) ? trim((string) $r[$i]) : '';
                $row[$name] = $v === '' ? null : $v;
            }

            $rows[] = $row;
        }

        fclose($fh);

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private static function readJson(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true, 8);

        if (is_array($data) && isset($data['rows']) && is_array($data['rows'])) {
            $data = $data['rows'];
        }

        if (!is_array($data)) {
            throw new \InvalidArgumentException('Stream JSON must be a list of objects.');
        }

        $rows = [];

        foreach ($data as $r) {
            if (!is_array($r)) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                break;
            }

            $row = [];

            foreach ($r as $k => $v) {
                $k = trim((string) $k);

                if ($k === '') {
                    continue;
                }

                if (is_bool($v)) {
                    $v = $v ? 'true' : 'false';
                } elseif (is_array($v)) {
                    $v = json_encode($v);
                }

                $row[$k] = $v === '' ? null : $v;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Work out which columns are numbers, and cast them.
     *
     * @param list<array<string,mixed>> $rows
     * @return array{columns: array<string,string>, rows: list<array<string,mixed>>}
     */
    private static function typed(array $rows): array
    {
        $names = [];

        foreach ($rows as $r) {
            foreach ($r as $k => $v) {
                $names[$k] = true;
            }
        }

        $cols = [];

        foreach (array_keys($names) as $name) {
            $isNum = true;
            $seen  = false;

            foreach ($rows as $r) {
                $v = $r[$name] ?? null;

                if ($v === null) {
                    continue;
                }

                $seen = true;

                if (!is_int($v) && !is_float($v) && !(is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v))) {
                    $isNum = false;
                    break;
                }
            }

            $cols[(string) $name] = $isNum && $seen ? 'number' : 'string';
        }

        foreach ($rows as $i => $r) {
            $out = [];

            foreach ($cols as $name => $type) {
                $v = $r[$name] ?? null;

                if ($v !== null) {
                    $v = $type === 'number' ? $v + 0 : (string) $v;
                }

                $out[$name] = $v;
            }

            $rows[$i] = $out;
        }

        return ['columns' => $cols, 'rows' => $rows];
    }
}
