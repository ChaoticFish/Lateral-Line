<?php

/**
 * Lateral Line: Spec. Checks an Aquarium's JSON before it is saved or drawn.
 * Joomla-free so the unit tests can run it.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Data;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Spec
{
    public const FISH_TYPES = ['kpi', 'bar', 'line', 'pie', 'table'];

    /** Smallest grid size a fish type can be drawn at: [columns, rows]. */
    public const MIN_SIZE = ['kpi' => [2, 2], 'bar' => [3, 3], 'line' => [3, 3], 'pie' => [3, 3], 'table' => [3, 3]];

    public const GRID_COLUMNS = 12;

    /**
     * Read the JSON text of an Aquarium.
     *
     * @return  array{0: ?array, 1: list<string>}  The spec (null if it cannot be read) and the problems found.
     */
    public static function parse(string $json, array $streamAliases): array
    {
        $spec = json_decode($json, true, 16);

        if (!is_array($spec)) {
            return [null, ['The Aquarium is not valid JSON: ' . json_last_error_msg() . '.']];
        }

        return [$spec, self::check($spec, $streamAliases)];
    }

    /**
     * @param   array         $spec            The Aquarium.
     * @param   list<string>  $streamAliases   Aliases of the Streams that exist.
     *
     * @return  list<string>
     */
    public static function check(array $spec, array $streamAliases): array
    {
        $err = [];

        if (!isset($spec['fish']) || !is_array($spec['fish']) || !array_is_list($spec['fish'])) {
            return ['"fish" must be a list.'];
        }

        if (count($spec['fish']) > 40) {
            $err[] = 'An Aquarium holds at most 40 fish.';
        }

        $ids = [];

        foreach ($spec['fish'] as $n => $f) {
            $at = 'Fish ' . ($n + 1);

            if (!is_array($f)) {
                $err[] = $at . ' must be an object.';
                continue;
            }

            $id = $f['id'] ?? null;

            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $id)) {
                $err[] = $at . ': "id" must be lower case letters, numbers, - or _ (up to 32).';
            } elseif (isset($ids[$id])) {
                $err[] = $at . ': id "' . $id . '" is used twice.';
            } else {
                $ids[$id] = true;
                $at       = 'Fish "' . $id . '"';
            }

            $type = $f['type'] ?? null;

            if (!in_array($type, self::FISH_TYPES, true)) {
                $err[] = $at . ': "type" must be one of ' . implode(', ', self::FISH_TYPES) . '.';
                $type = null;
            }

            if (!isset($f['title']) || !is_string($f['title']) || trim($f['title']) === '' || mb_strlen($f['title']) > 120) {
                $err[] = $at . ': "title" is needed (up to 120 characters).';
            }

            if (!isset($f['stream']) || !is_string($f['stream']) || !in_array($f['stream'], $streamAliases, true)) {
                $err[] = $at . ': "stream" must be the alias of a Stream that exists.';
            }

            if (isset($f['access']) && (!is_int($f['access']) || $f['access'] < 1)) {
                $err[] = $at . ': "access" must be a view level number.';
            }

            if (!isset($f['query']) || !is_array($f['query']) || (!isset($f['query']['measures']) && !isset($f['query']['select']))) {
                $err[] = $at . ': "query" needs "measures" or "select".';
            }

            $g = $f['grid'] ?? null;

            if (!is_array($g)) {
                $err[] = $at . ': "grid" {x, y, w, h} is needed.';
                continue;
            }

            foreach (['x', 'y', 'w', 'h'] as $k) {
                if (!isset($g[$k]) || !is_int($g[$k]) || $g[$k] < 0 || $g[$k] > 200) {
                    $err[] = $at . ': grid "' . $k . '" must be a whole number.';
                    continue 2;
                }
            }

            if ($g['w'] < 1 || $g['h'] < 1 || $g['x'] + $g['w'] > self::GRID_COLUMNS) {
                $err[] = $at . ': it does not fit the ' . self::GRID_COLUMNS . '-column grid.';
            }

            if ($type !== null) {
                [$mw, $mh] = self::MIN_SIZE[$type];

                if (isset($g['w']) && ($g['w'] < $mw || $g['h'] < $mh)) {
                    $err[] = $at . ': a ' . $type . ' fish needs at least ' . $mw . ' columns and ' . $mh . ' rows.';
                }
            }

            if ($type === 'kpi' && isset($f['kpi'])) {
                $keys = [];

                foreach ((array) ($f['query']['measures'] ?? []) as $m) {
                    if (is_array($m) && isset($m['as'])) {
                        $keys[] = $m['as'];
                    }
                }

                foreach (['value', 'target'] as $k) {
                    if (isset($f['kpi'][$k]) && !in_array($f['kpi'][$k], $keys, true)) {
                        $err[] = $at . ': kpi.' . $k . ' must name one of the query measures ("as").';
                    }
                }
            }
        }

        foreach ((array) ($spec['controls'] ?? []) as $n => $c) {
            $at = 'Control ' . ($n + 1);

            if (!is_array($c) || !isset($c['id']) || !is_string($c['id']) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $c['id'])) {
                $err[] = $at . ': "id" must be lower case letters, numbers, - or _.';
                continue;
            }

            if (!in_array($c['type'] ?? null, ['select', 'search'], true)) {
                $err[] = $at . ': "type" must be select or search.';
            }

            if (($c['type'] ?? null) === 'select' && (!isset($c['column']) || !is_string($c['column']))) {
                $err[] = $at . ': a select control needs a "column".';
            }
        }

        return $err;
    }

    /** Starter text for a new Aquarium. */
    public static function starter(): string
    {
        return json_encode([
            'title'    => 'New Aquarium',
            'subtitle' => 'Describe what this shows.',
            'controls' => [],
            'fish'     => [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
