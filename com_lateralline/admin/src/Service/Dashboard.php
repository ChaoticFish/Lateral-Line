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

        $spec['fish'] = $fish;

        return $spec;
    }

    /**
     * Keep only what makes sense for this Aquarium and visitor: Hatchery ids that exist and are readable,
     * fish ids that exist on the page. Used before saving, so a saved layout never holds junk.
     *
     * @return  array{add: list<string>, remove: list<string>}
     */
    public function cleanLayout(array $spec, array $given): array
    {
        $fish   = array_column((array) ($spec['fish'] ?? []), 'id');
        $hatch  = array_column((array) ($spec['hatchery'] ?? []), 'id');
        $add    = array_values(array_unique(array_filter(array_map('strval', (array) ($given['add'] ?? [])), static fn($i) => in_array($i, $hatch, true))));
        $remove = array_values(array_unique(array_filter(array_map('strval', (array) ($given['remove'] ?? [])), static fn($i) => in_array($i, $fish, true))));

        return ['add' => array_slice($add, 0, 30), 'remove' => array_slice($remove, 0, 40)];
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

    /** @return array<string,string> */
    private function cleanControls(array $spec, array $given): array
    {
        $out = [];

        foreach ((array) ($spec['controls'] ?? []) as $c) {
            $v = $given[$c['id']] ?? null;

            if (is_string($v) && $v !== '' && mb_strlen($v) <= 100) {
                $out[$c['id']] = $v;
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

            if ($c['type'] === 'search') {
                $search = $controls[$c['id']];
            } elseif (isset($table['columns'][$c['column']])) {
                $filters[] = ['field' => $c['column'], 'op' => '=', 'value' => $controls[$c['id']]];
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
