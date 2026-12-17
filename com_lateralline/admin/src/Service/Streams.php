<?php

/**
 * Lateral Line: Streams. Finds a Stream in the database and turns it into a table
 * (a file read by Reader, or two Streams joined by Linker).
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Service;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\DataFolder;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Linker;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Reader;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Streams
{
    private DatabaseInterface $db;

    private string $dir;

    /** @var array<int, array> */
    private array $tables = [];

    /** @var array<int, array> */
    private array $reports = [];

    public function __construct(DatabaseInterface $db, ?string $dir = null)
    {
        $this->db  = $db;
        $this->dir = $dir ?? self::folder();
    }

    /** The data folder, from the component options. */
    public static function folder(): string
    {
        $p = trim((string) ComponentHelper::getParams('com_lateralline')->get('data_folder', 'lateralline-data'));

        if ($p === '') {
            $p = 'lateralline-data';
        }

        $p = rtrim($p, '/\\');

        return DataFolder::isAbsolute($p) ? $p : JPATH_ROOT . '/' . $p;
    }

    /** A Stream row with its settings decoded, or null. */
    public function row(int|string $key): ?object
    {
        $q = $this->db->getQuery(true)->select('*')->from($this->db->quoteName('#__lateralline_streams'));

        if (is_int($key)) {
            $q->where($this->db->quoteName('id') . ' = :k')->bind(':k', $key, \Joomla\Database\ParameterType::INTEGER);
        } else {
            $q->where($this->db->quoteName('alias') . ' = :k')->bind(':k', $key);
        }

        $row = $this->db->setQuery($q, 0, 1)->loadObject();

        if (!$row) {
            return null;
        }

        $s = json_decode((string) $row->settings, true);

        $row->cfg = is_array($s) ? $s : [];

        return $row;
    }

    /** @return list<string> aliases of every Stream, for checking an Aquarium. */
    public function aliases(): array
    {
        $q = $this->db->getQuery(true)->select($this->db->quoteName('alias'))->from($this->db->quoteName('#__lateralline_streams'));

        return array_map('strval', $this->db->setQuery($q)->loadColumn() ?: []);
    }

    /**
     * Every view level a visitor must hold to read this Stream (its own, plus the Streams a link is built from).
     *
     * @return list<int>
     */
    public function levels(object $row, int $depth = 0): array
    {
        $out = [(int) $row->access];

        if ($row->type === 'linked' && $depth < 2) {
            foreach (['left', 'right'] as $side) {
                $sub = $this->row((int) ($row->cfg[$side] ?? 0));

                if ($sub) {
                    $out = array_merge($out, $this->levels($sub, $depth + 1));
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * The table for a Stream. Hidden columns are removed here, so nothing downstream can reach them.
     *
     * @throws \InvalidArgumentException
     */
    public function table(object $row, int $depth = 0): array
    {
        $id = (int) $row->id;

        if (isset($this->tables[$id])) {
            return $this->tables[$id];
        }

        if ($row->type === 'linked') {
            $table = $this->linked($row, $depth);
        } else {
            $path  = DataFolder::resolve($this->dir, (string) $row->file);
            $table = Reader::load($path, str_ends_with((string) $row->file, '.json') ? 'json' : 'csv', $row->cfg);
        }

        $table = self::withoutHidden($table, (array) ($row->cfg['hidden'] ?? []));

        return $this->tables[$id] = $table;
    }

    /** @return array The report of a linked Stream's last join (counts, unmatched keys). */
    public function report(object $row): array
    {
        $this->table($row);

        return $this->reports[(int) $row->id] ?? [];
    }

    private function linked(object $row, int $depth): array
    {
        if ($depth > 0) {
            throw new \InvalidArgumentException('A linked Stream cannot be built from another linked Stream.');
        }

        $left  = $this->row((int) ($row->cfg['left'] ?? 0));
        $right = $this->row((int) ($row->cfg['right'] ?? 0));

        if (!$left || !$right || $left->type !== 'file' || $right->type !== 'file') {
            throw new \InvalidArgumentException('A linked Stream needs two file Streams.');
        }

        $res = Linker::join(
            $this->table($left, $depth + 1),
            $this->table($right, $depth + 1),
            (array) ($row->cfg['keys'] ?? []),
            (string) ($row->cfg['prefix'] ?? 'actual_'),
            !isset($row->cfg['aggregate']) || (bool) $row->cfg['aggregate'],
            ($row->cfg['mode'] ?? 'left') === 'full' ? 'full' : 'left'
        );

        $this->reports[(int) $row->id] = $res['report'];

        return $res['table'];
    }

    /** @param list<string> $hidden */
    public static function withoutHidden(array $table, array $hidden): array
    {
        if (!$hidden) {
            return $table;
        }

        $names = array_keys($table['columns']);
        $drop  = [];

        foreach ($names as $i => $n) {
            if (in_array($n, $hidden, true)) {
                $drop[$i] = $n;
            }
        }

        if (!$drop) {
            return $table;
        }

        $rows = [];

        foreach ($table['rows'] as $r) {
            foreach ($drop as $i => $n) {
                unset($r[$i]);
            }

            $rows[] = array_values($r);
        }

        foreach ($drop as $n) {
            unset($table['columns'][$n]);
        }

        $table['rows'] = $rows;

        return $table;
    }
}
