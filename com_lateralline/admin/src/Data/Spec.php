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
    public const FISH_TYPES = ['kpi', 'bar', 'line', 'pie', 'table', 'text'];

    /** Smallest grid size a fish type can be drawn at: [columns, rows]. */
    public const MIN_SIZE = ['kpi' => [2, 2], 'bar' => [3, 3], 'line' => [3, 3], 'pie' => [3, 3], 'table' => [3, 3], 'text' => [3, 2]];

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
            self::checkFish($f, 'Fish ' . ($n + 1), $ids, $streamAliases, $err, false);
        }

        if (isset($spec['hatchery'])) {
            if (!is_array($spec['hatchery']) || !array_is_list($spec['hatchery'])) {
                $err[] = '"hatchery" must be a list of fish.';
            } else {
                if (count($spec['hatchery']) > 30) {
                    $err[] = 'The Hatchery holds at most 30 fish.';
                }

                foreach ($spec['hatchery'] as $n => $f) {
                    self::checkFish($f, 'Hatchery fish ' . ($n + 1), $ids, $streamAliases, $err, true);
                }
            }
        }

        if (isset($spec['look']) && !in_array(strtolower((string) (is_scalar($spec['look']) ? $spec['look'] : '')), ['standard', 'cleanchaos', 'appropriatechaos', 'chaos', 'chaotic'], true)) {
            $err[] = '"look" must be standard, cleanchaos or appropriatechaos.';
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

    /** Check one fish (an Aquarium fish or a Hatchery fish). */
    private static function checkFish(mixed $f, string $at0, array &$ids, array $streamAliases, array &$err, bool $hatch): void
    {
        $at = $at0;

        if (!is_array($f)) {
            $err[] = $at . ' must be an object.';
            return;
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

        if ($hatch) {
            foreach (['label', 'group', 'description'] as $k) {
                if (isset($f[$k]) && (!is_string($f[$k]) || mb_strlen($f[$k]) > 200)) {
                    $err[] = $at . ': "' . $k . '" must be text (up to 200 characters).';
                }
            }
        }

        $g = $f['grid'] ?? null;

        if (!is_array($g)) {
            $err[] = $at . ': "grid" ' . ($hatch ? '{w, h}' : '{x, y, w, h}') . ' is needed.';
            return;
        }

        if ($hatch) {
            // a Hatchery fish is placed by the page, so x and y are optional
            $g['x'] = $g['x'] ?? 0;
            $g['y'] = $g['y'] ?? 0;
        }

        foreach (['x', 'y', 'w', 'h'] as $k) {
            if (!isset($g[$k]) || !is_int($g[$k]) || $g[$k] < 0 || $g[$k] > 200) {
                $err[] = $at . ': grid "' . $k . '" must be a whole number.';
                return;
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

        if ($type === 'text' && !isset($f['query']['select'])) {
            $err[] = $at . ': a text fish needs "query.select" (for example the columns heading, body, updated).';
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
