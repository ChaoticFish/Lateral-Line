<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Model;

use Joomla\CMS\MVC\Model\ListModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class StreamsModel extends ListModel
{
    public function __construct($config = [], $factory = null)
    {
        $config['filter_fields'] = ['id', 'a.id', 'title', 'a.title', 'published', 'a.published', 'access', 'a.access', 'type', 'a.type'];

        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.title', $direction = 'asc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $q  = $db->getQuery(true)
            ->select('a.id, a.title, a.alias, a.type, a.original_name, a.file_size, a.published, a.access, a.created, a.modified, ag.title AS access_level')
            ->from($db->quoteName('#__lateralline_streams', 'a'))
            ->join('LEFT', $db->quoteName('#__viewlevels', 'ag') . ' ON ag.id = a.access');

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $q->where('(a.title LIKE :s1 OR a.alias LIKE :s2 OR a.original_name LIKE :s3)')->bind([':s1', ':s2', ':s3'], $like);
        }

        $pub = $this->getState('filter.published');

        if (is_numeric($pub)) {
            $pub = (int) $pub;
            $q->where('a.published = :p')->bind(':p', $pub, \Joomla\Database\ParameterType::INTEGER);
        }

        $order = $db->escape($this->getState('list.ordering', 'a.title'));
        $dir   = strtoupper($this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $q->order($order . ' ' . $dir);

        return $q;
    }
}
