<?php

/**
 * Lateral Line: Linker. Joins two tables on shared columns (a "linked Stream"), for example a budget file
 * and an actual file that share department and month. Joomla-free so the unit tests can run it.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Data;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Linker
{
    public const MAX_KEYS = 3;

    /**
     * Join $right onto $left.
     *
     * The right table is first rolled up to one row per key (numbers added, other columns kept when they agree)
     * unless $aggregate is false; this stops a many-to-one join from counting left rows twice.
     * Mode 'left' keeps only the left rows; mode 'full' also keeps right rows that match nothing on the left.
     *
     * @param   array    $left       Table (see Reader).
     * @param   array    $right      Table.
     * @param   array    $keys       List of [leftColumn, rightColumn] pairs.
     * @param   string   $prefix     Put in front of every right column that is not a key.
     * @param   bool     $aggregate  Roll the right table up to one row per key first.
     * @param   string   $mode       'left' or 'full'.
     *
     * @return  array{table: array, report: array}
     *
     * @throws  \InvalidArgumentException
     */
    public static function join(array $left, array $right, array $keys, string $prefix, bool $aggregate = true, string $mode = 'left'): array
    {
        if (!$keys || count($keys) > self::MAX_KEYS) {
            throw new \InvalidArgumentException('A linked Stream needs one to three key pairs.');
        }

        if (!preg_match('/^[A-Za-z0-9_]{0,20}$/', $prefix)) {
            throw new \InvalidArgumentException('Bad column prefix.');
        }

        $lpos = array_flip(array_keys($left['columns']));
        $rpos = array_flip(array_keys($right['columns']));
        $lk   = [];
        $rk   = [];

        foreach ($keys as $pair) {
            if (!is_array($pair) || count($pair) !== 2 || !isset($lpos[$pair[0]]) || !isset($rpos[$pair[1]])) {
                throw new \InvalidArgumentException('A key column was not found in its Stream.');
            }

            $lk[] = $lpos[$pair[0]];
            $rk[] = $rpos[$pair[1]];
        }

        $rcols = [];

        foreach ($right['columns'] as $name => $type) {
            if (!in_array($rpos[$name], $rk, true)) {
                $rcols[$name] = $type;
            }
        }

        $outCols = $left['columns'];

        foreach ($rcols as $name => $type) {
            $new = $prefix . $name;

            if (isset($outCols[$new])) {
                throw new \InvalidArgumentException('Column name clash on "' . $new . '". Choose a different prefix.');
            }

            $outCols[$new] = $aggregate ? ($type === 'number' ? 'number' : 'string') : $type;
        }

        if ($aggregate) {
            $rowsCol = $prefix . 'rows';

            if (isset($outCols[$rowsCol])) {
                throw new \InvalidArgumentException('Column name clash on "' . $rowsCol . '". Choose a different prefix.');
            }

            $outCols[$rowsCol] = 'number';
        }

        // group the right table by key
        $groups = [];
        $order  = [];

        foreach ($right['rows'] as $r) {
            $k = self::keyOf($r, $rk);

            if ($k === null) {
                $groups['#none'][] = $r;

                continue;
            }

            if (!isset($groups[$k])) {
                $order[] = $k;
            }

            $groups[$k][] = $r;
        }

        $rcolPos = [];

        foreach ($rcols as $name => $type) {
            $rcolPos[$name] = $rpos[$name];
        }

        $rolled = [];

        foreach ($order as $k) {
            $rows = $groups[$k];

            if (!$aggregate) {
                $rolled[$k] = $rows;

                continue;
            }

            $line = [];

            foreach ($rcols as $name => $type) {
                $p   = $rcolPos[$name];
                $sum = 0.0;
                $any = false;
                $val = null;
                $mix = false;

                foreach ($rows as $r) {
                    $v = $r[$p];

                    if ($v === null) {
                        continue;
                    }

                    if ($type === 'number') {
                        $sum += (float) $v;
                        $any  = true;
                    } elseif ($val === null) {
                        $val = (string) $v;
                    } elseif ((string) $v !== $val) {
                        $mix = true;
                    }
                }

                $line[] = $type === 'number' ? ($any ? round($sum, 4) : null) : ($mix ? '(several)' : $val);
            }

            $line[] = count($rows);
            $rolled[$k] = [$line];
        }

        // join
        $out        = [];
        $seen       = [];
        $leftNo     = [];
        $matchedL   = 0;
        $nr         = count($rcols) + ($aggregate ? 1 : 0);
        $empty      = array_fill(0, $nr, null);

        foreach ($left['rows'] as $l) {
            $k = self::keyOf($l, $lk);

            if ($k === null || !isset($rolled[$k])) {
                $out[] = array_merge($l, $empty);

                if (count($leftNo) < 10 && $k !== null) {
                    $leftNo[$k] = true;
                }

                continue;
            }

            $matchedL++;
            $seen[$k] = true;

            foreach ($rolled[$k] as $rr) {
                $out[] = array_merge($l, $aggregate ? $rr : self::pick($rr, $rcolPos));
            }
        }

        $rightNo   = [];
        $rightCnt  = 0;
        $leftNames = array_keys($left['columns']);

        foreach ($order as $k) {
            if (isset($seen[$k])) {
                continue;
            }

            $rightCnt++;

            if (count($rightNo) < 10) {
                $rightNo[$k] = true;
            }

            if ($mode === 'full') {
                foreach ($rolled[$k] as $rr) {
                    $line = array_fill(0, count($leftNames), null);
                    $raw  = $groups[$k][0];

                    foreach ($keys as $i => $pair) {
                        $line[$lpos[$pair[0]]] = $raw[$rk[$i]];
                    }

                    $out[] = array_merge($line, $aggregate ? $rr : self::pick($rr, $rcolPos));
                }
            }
        }

        $report = [
            'leftRows'        => count($left['rows']),
            'rightRows'       => count($right['rows']),
            'rightKeys'       => count($order),
            'leftMatched'     => $matchedL,
            'leftUnmatched'   => count($left['rows']) - $matchedL,
            'rightUnmatched'  => $rightCnt,
            'leftExamples'    => array_keys($leftNo),
            'rightExamples'   => array_keys($rightNo),
            'mode'            => $mode,
        ];

        return [
            'table'  => [
                'columns'   => $outCols,
                'rows'      => $out,
                'bad'       => [],
                'truncated' => !empty($left['truncated']) || !empty($right['truncated']),
            ],
            'report' => $report,
        ];
    }

    /** @param list<mixed> $r */
    private static function pick(array $r, array $pos): array
    {
        $line = [];

        foreach ($pos as $p) {
            $line[] = $r[$p];
        }

        return $line;
    }

    /** Key text for one row: lower case, trimmed, joined; null when any key part is empty. */
    private static function keyOf(array $row, array $positions): ?string
    {
        $parts = [];

        foreach ($positions as $p) {
            if ($row[$p] === null || trim((string) $row[$p]) === '') {
                return null;
            }

            $parts[] = mb_strtolower(trim((string) $row[$p]));
        }

        return implode("\x1f", $parts);
    }
}
