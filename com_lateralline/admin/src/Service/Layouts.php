<?php

/**
 * Lateral Line: Layouts. One signed-in person's saved changes to one Aquarium (fish added from the Hatchery, fish removed).
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Service;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class Layouts
{
    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /** @return array{add: list<string>, remove: list<string>, pos: array} */
    public function load(int $aquarium, int $user): array
    {
        $empty = ['add' => [], 'remove' => [], 'pos' => []];

        if ($user < 1) {
            return $empty;
        }

        $q = $this->db->getQuery(true)->select($this->db->quoteName('layout'))
            ->from($this->db->quoteName('#__lateralline_layouts'))
            ->where($this->db->quoteName('aquarium_id') . ' = :a')->where($this->db->quoteName('user_id') . ' = :u')
            ->bind(':a', $aquarium, ParameterType::INTEGER)->bind(':u', $user, ParameterType::INTEGER);
        $raw = json_decode((string) $this->db->setQuery($q)->loadResult(), true);

        return is_array($raw) ? ['add' => array_values((array) ($raw['add'] ?? [])), 'remove' => array_values((array) ($raw['remove'] ?? [])), 'pos' => (array) ($raw['pos'] ?? [])] : $empty;
    }

    /** Save (or, when nothing differs from the original, forget) a layout. */
    public function save(int $aquarium, int $user, array $layout): void
    {
        if ($user < 1) {
            return;
        }

        $this->forget($aquarium, $user);

        if (!$layout['add'] && !$layout['remove'] && !$layout['pos']) {
            return;
        }

        $row = (object) [
            'aquarium_id' => $aquarium, 'user_id' => $user,
            'layout'      => json_encode($layout), 'modified' => Factory::getDate()->toSql(),
        ];
        $this->db->insertObject('#__lateralline_layouts', $row);
    }

    public function forget(int $aquarium, int $user): void
    {
        $q = $this->db->getQuery(true)->delete($this->db->quoteName('#__lateralline_layouts'))
            ->where($this->db->quoteName('aquarium_id') . ' = :a')->where($this->db->quoteName('user_id') . ' = :u')
            ->bind(':a', $aquarium, ParameterType::INTEGER)->bind(':u', $user, ParameterType::INTEGER);
        $this->db->setQuery($q)->execute();
    }

    public function forgetAquarium(int $aquarium): void
    {
        $q = $this->db->getQuery(true)->delete($this->db->quoteName('#__lateralline_layouts'))
            ->where($this->db->quoteName('aquarium_id') . ' = :a')->bind(':a', $aquarium, ParameterType::INTEGER);
        $this->db->setQuery($q)->execute();
    }
}
