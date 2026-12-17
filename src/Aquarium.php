<?php
/**
 * Lateral Line: Aquarium. Loads one saved dashboard file and answers data requests for its fish.
 * The visitor's browser asks for a fish by id; the query itself always comes from the saved file.
 *
 * @package    Lateral Line
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace LateralLine;

final class Aquarium
{
    public const FISH_TYPES = ['kpi', 'bar', 'line', 'table'];

    /** @param array<string,mixed> $spec */
    private function __construct(
        public readonly array $spec,
        private readonly string $dataDir
    ) {
    }

    /** @throws \InvalidArgumentException */
    public static function load(string $root, string $id): self
    {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $id)) {
            throw new \InvalidArgumentException('Bad aquarium id.');
        }

        $file = $root . '/aquariums/' . $id . '.json';

        if (!is_file($file)) {
            throw new \InvalidArgumentException('Aquarium not found.');
        }

        $spec = json_decode((string) file_get_contents($file), true, 16);

        if (!is_array($spec)) {
            throw new \InvalidArgumentException('Aquarium file is not valid JSON.');
        }

        self::check($spec);

        return new self($spec, $root . '/data');
    }

    /** @param array<string,mixed> $spec */
    private static function check(array $spec): void
    {
        if (!isset($spec['streams'], $spec['fish']) || !is_array($spec['streams']) || !is_array($spec['fish'])) {
            throw new \InvalidArgumentException('Aquarium needs streams and fish.');
        }

        $ids = [];

        foreach ($spec['fish'] as $f) {
            if (!is_array($f) || !isset($f['id'], $f['type'], $f['grid']) || !is_string($f['id'])
                || !preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $f['id']) || isset($ids[$f['id']])) {
                throw new \InvalidArgumentException('Bad fish id.');
            }

            $ids[$f['id']] = true;

            if (!in_array($f['type'], self::FISH_TYPES, true)) {
                throw new \InvalidArgumentException('Unknown fish type.');
            }

            if (!isset($spec['streams'][$f['stream'] ?? ''])) {
                throw new \InvalidArgumentException('Fish points at an unknown stream.');
            }

            $g = $f['grid'];

            foreach (['x', 'y', 'w', 'h'] as $k) {
                if (!isset($g[$k]) || !is_int($g[$k]) || $g[$k] < 0) {
                    throw new \InvalidArgumentException('Bad fish grid.');
                }
            }

            if ($g['w'] < 1 || $g['h'] < 1 || $g['x'] + $g['w'] > 12) {
                throw new \InvalidArgumentException('Fish does not fit the grid.');
            }
        }
    }

    /** @return array<string,mixed>|null */
    public function fish(string $id): ?array
    {
        foreach ($this->spec['fish'] as $f) {
            if ($f['id'] === $id) {
                return $f;
            }
        }

        return null;
    }

    /**
     * @param list<array<string,mixed>> $visitorFilters
     * @return array<string,mixed>
     * @throws \InvalidArgumentException
     */
    public function data(string $fishId, array $visitorFilters = []): array
    {
        $fish = $this->fish($fishId);

        if ($fish === null) {
            throw new \OutOfBoundsException('No such fish.');
        }

        $def   = $this->spec['streams'][$fish['stream']];
        $table = Stream::load($this->dataDir, (string) ($def['file'] ?? ''));

        return Query::run($table, (array) ($fish['query'] ?? []), $visitorFilters);
    }
}
