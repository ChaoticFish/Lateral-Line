<?php

/**
 * Lateral Line: Dashboard. Works out what one visitor may see in one Aquarium and answers data requests.
 * Access is the strictest of: the Aquarium's level, the fish's own level and every Stream the fish reads.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Service;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Query;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Spec;
use Joomla\CMS\User\User;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Dashboard
{
    private Streams $streams;

    /** @var list<int> */
    private array $levels;

    private bool $debug;

    public function __construct(Streams $streams, User $user, bool $debug = false)
    {
        $this->streams = $streams;
        $this->levels  = array_map('intval', $user->getAuthorisedViewLevels());
        $this->debug   = $debug;
    }

    public function holds(int $level): bool
    {
        return in_array($level, $this->levels, true);
    }

    /** Can this visitor read this fish? (Its own level, and the level of every Stream it reads.) */
    public function mayRead(array $fish): bool
    {
        if (isset($fish['access']) && !$this->holds((int) $fish['access'])) {
            return false;
        }

        $row = $this->streams->row((string) ($fish['stream'] ?? ''));

        if (!$row || (int) $row->published !== 1) {
            return false;
        }

        foreach ($this->streams->levels($row) as $level) {
            if (!$this->holds($level)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The Aquarium as this visitor may see it: fish they may not read are removed, so their titles
     * and queries never leave the server.
     *
     * @return array
     */
    public function visible(array $spec): array
    {
        $fish = [];

        foreach ((array) ($spec['fish'] ?? []) as $f) {
            if (is_array($f) && $this->mayRead($f)) {
                $fish[] = $f;
            }
        }

        $spec['fish'] = $fish;

        $hatch = [];

        foreach ((array) ($spec['hatchery'] ?? []) as $f) {
            if (is_array($f) && $this->mayRead($f)) {
                $hatch[] = $f;
            }
        }

        $spec['hatchery'] = $hatch;

        $controls = [];

        foreach ((array) ($spec['controls'] ?? []) as $c) {
            if (!is_array($c)) {
                continue;
            }

            if (($c['type'] ?? '') === 'search' || $this->controlTable($spec, $c) !== null) {
                $controls[] = $c;
            }
        }

        $spec['controls'] = $controls;

        return $spec;
    }

    /**
     * Put one visitor's saved changes on top of the visible Aquarium: fish they removed are taken off the page,
     * Hatchery fish they added are put on it (in the order they added them). Ids that no longer exist are ignored.
     * The result keeps every visible fish in "pool" so a removed fish can be put back without another request to the server.
     *
     * @param   array  $spec    The visible spec (see visible()).
     * @param   array  $layout  ['add' => list of Hatchery ids, 'remove' => list of fish ids].
     *
     * @return  array
     */
    public function withLayout(array $spec, array $layout): array
    {
        $base   = [];
        $hatch  = [];
        $remove = array_flip(array_map('strval', (array) ($layout['remove'] ?? [])));

        foreach ((array) $spec['fish'] as $f) {
            $base[$f['id']] = $f;
        }

        foreach ((array) ($spec['hatchery'] ?? []) as $f) {
            $hatch[$f['id']] = $f;
        }

        $pos          = (array) ($layout['pos'] ?? []);
        $spec['pool'] = array_values($base + $hatch);
        $fish         = [];

        foreach ($base as $id => $f) {
            if (!isset($remove[$id])) {
                $fish[] = $f;
            }
        }

        foreach (array_unique(array_map('strval', (array) ($layout['add'] ?? []))) as $id) {
            if (isset($hatch[$id])) {
                $f         = $hatch[$id];
                $f['added'] = true;
                $fish[]    = $f;
            }
        }

        // positions people chose (snapped to the grid) replace the saved ones
        foreach ($fish as $i => $f) {
            if (isset($pos[$f['id']])) {
                $fish[$i]['grid'] = $pos[$f['id']];
            }
        }

        $spec['fish'] = $fish;

        return $spec;
    }

    /**
     * Positions that are safe to keep: whole numbers, on the 12-column grid, not smaller than the fish type allows.
     *
     * @param   mixed  $given  id => {x, y, w, h}
     * @param   array  $types  id => fish type
     *
     * @return  array<string,array{x:int,y:int,w:int,h:int}>
     */
    public static function cleanPositions(mixed $given, array $types): array
    {
        $out = [];

        foreach ((array) $given as $id => $g) {
            $id = (string) $id;

            if (!isset($types[$id]) || !is_array($g) || count($out) >= 60) {
                continue;
            }

            foreach (['x', 'y', 'w', 'h'] as $k) {
                if (!isset($g[$k]) || !is_numeric($g[$k]) || (int) $g[$k] != $g[$k]) {
                    continue 2;
                }
            }

            [$mw, $mh] = Spec::MIN_SIZE[$types[$id]] ?? [1, 1];
            $x = (int) $g['x'];
            $y = (int) $g['y'];
            $w = (int) $g['w'];
            $h = (int) $g['h'];

            if ($x < 0 || $y < 0 || $y > 200 || $w < $mw || $h < $mh || $h > 60 || $x + $w > Spec::GRID_COLUMNS) {
                continue;
            }

            $out[$id] = ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
        }

        return $out;
    }

    /**
     * Keep only what makes sense for this Aquarium and visitor: Hatchery ids that exist and are readable,
     * fish ids that exist on the page. Used before saving, so a saved layout never holds junk.
     *
     * @return  array{add: list<string>, remove: list<string>, pos: array}
     */
    public function cleanLayout(array $spec, array $given): array
    {
        $fish   = array_column((array) ($spec['fish'] ?? []), 'id');
        $hatch  = array_column((array) ($spec['hatchery'] ?? []), 'id');
        $add    = array_values(array_unique(array_filter(array_map('strval', (array) ($given['add'] ?? [])), static fn($i) => in_array($i, $hatch, true))));
        $remove = array_values(array_unique(array_filter(array_map('strval', (array) ($given['remove'] ?? [])), static fn($i) => in_array($i, $fish, true))));

        $types = [];

        foreach ((array) ($spec['fish'] ?? []) as $f) {
            $types[$f['id']] = $f['type'];
        }

        foreach ((array) ($spec['hatchery'] ?? []) as $f) {
            $types[$f['id']] = $f['type'];
        }

        $pos = $given['pos'] ?? [];

        if (is_string($pos)) {
            $pos = json_decode($pos, true, 6);
        }

        return [
            'add'    => array_slice($add, 0, 30),
            'remove' => array_slice($remove, 0, 40),
            'pos'    => self::cleanPositions($pos, $types),
        ];
    }

    /**
     * Data for the fish a visitor asked for (all of them, or one), with their filter choices applied.
     *
     * @param   array        $spec   The visible spec.
     * @param   array        $input  controls [id => value], fish (id or ''), page, sortBy, sortDir.
     *
     * @return  array
     */
    public function data(array $spec, array $input): array
    {
        $out      = ['fish' => [], 'controls' => []];
        $controls = $this->cleanControls($spec, (array) ($input['controls'] ?? []));
        $only     = (string) ($input['fish'] ?? '');

        // one fish may be any fish the visitor can read (a fish they removed, or one from the Hatchery, can be put back)
        foreach ($only !== '' ? (array) ($spec['pool'] ?? $spec['fish']) : $spec['fish'] as $f) {
            if ($only !== '' && $f['id'] !== $only) {
                continue;
            }

            try {
                $out['fish'][$f['id']] = $this->one($f, $controls, $spec, $only !== '' ? $input : []);
            } catch (\Throwable $e) {
                $out['fish'][$f['id']] = ['error' => 'This fish could not be drawn.'] + ($this->debug ? ['detail' => $e->getMessage()] : []);
            }
        }

        if ($only === '') {
            foreach ((array) ($spec['controls'] ?? []) as $c) {
                if (($c['type'] ?? '') !== 'select') {
                    continue;
                }

                $t = $this->controlTable($spec, $c, $min);

                if ($t !== null) {
                    $out['controls'][$c['id']] = Query::distinct($t, (string) $c['column'], $min);
                }
            }
        }

        return $out;
    }

    /** @return array<string,string|list<string>> */
    private function cleanControls(array $spec, array $given): array
    {
        $out = [];

        foreach ((array) ($spec['controls'] ?? []) as $c) {
            $v = $given[$c['id']] ?? null;

            if (is_string($v) && $v !== '' && mb_strlen($v) <= 100) {
                $out[$c['id']] = $v;
            } elseif (is_array($v) && ($c['type'] ?? '') === 'select') {
                // several values ticked in the checkbox list
                $list = [];

                foreach (array_slice($v, 0, 100) as $x) {
                    if (is_string($x) && $x !== '' && mb_strlen($x) <= 100) {
                        $list[] = $x;
                    }
                }

                if ($list) {
                    $out[$c['id']] = array_values(array_unique($list));
                }
            }
        }

        return $out;
    }

    /** The table of the first visible fish whose Stream has this control's column. */
    private function controlTable(array $spec, array $c, ?int &$min = null): ?array
    {
        $min = 0;

        foreach ((array) ($spec['pool'] ?? $spec['fish'] ?? []) as $f) {
            $row = $this->streams->row((string) $f['stream']);

            if (!$row) {
                continue;
            }

            try {
                $t = $this->streams->table($row);
            } catch (\Throwable $e) {
                continue;
            }

            if (isset($t['columns'][$c['column'] ?? ''])) {
                $min = (int) ($row->cfg['min_group'] ?? 0);

                return $t;
            }
        }

        return null;
    }

    private function one(array $f, array $controls, array $spec, array $page): array
    {
        $row = $this->streams->row((string) $f['stream']);

        if (!$row) {
            throw new \InvalidArgumentException('Stream not found.');
        }

        $table = $this->streams->table($row);
        $min   = (int) ($row->cfg['min_group'] ?? 0);

        $filters = [];
        $search  = '';

        foreach ((array) ($spec['controls'] ?? []) as $c) {
            if (!isset($controls[$c['id']])) {
                continue;
            }

            $given = $controls[$c['id']];

            if ($c['type'] === 'search') {
                $search = is_string($given) ? $given : '';
            } elseif (isset($table['columns'][$c['column']])) {
                $filters[] = is_array($given)
                    ? ['field' => $c['column'], 'op' => 'in', 'value' => $given]
                    : ['field' => $c['column'], 'op' => '=', 'value' => $given];
            }
        }

        $opts = [
            'filters'     => $filters,
            'search'      => $search,
            'minGroup'    => $min,
            // row listings on a protected Stream must carry their own access level in the saved Aquarium
            'rowsOk'      => isset($f['access']),
            'fiscalStart' => (int) ($row->cfg['fiscal_start'] ?? 1),
        ];

        if ($page) {
            $opts['page'] = (int) ($page['page'] ?? 1);

            if (isset($page['sortBy']) && is_string($page['sortBy'])) {
                $opts['sortBy']  = $page['sortBy'];
                $opts['sortDir'] = ($page['sortDir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
            }
        }

        $res = Query::run($table, (array) $f['query'], $opts);

        return $res;
    }
}
