<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Table;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * A Stream: one data source (an uploaded file, or two Streams linked).
 */
class StreamTable extends Table
{
    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct('#__lateralline_streams', 'id', $db, $dispatcher);
    }

    public function check()
    {
        $this->title = trim((string) $this->title);

        if ($this->title === '') {
            $this->setError(Text::_('COM_LATERALLINE_ERROR_TITLE'));

            return false;
        }

        $typed = trim((string) $this->alias) !== '';
        $alias = trim((string) $this->alias);
        $alias = $alias === '' ? $this->title : $alias;
        $alias = str_replace('-', '_', ApplicationHelper::stringURLSafe($alias));

        if ($alias === '') {
            $alias = 'stream_' . date('YmdHis');
        }

        $this->alias = $alias;

        $db   = $this->getDbo();
        $base = $this->alias;
        $n    = 1;

        while (true) {
            $q = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__lateralline_streams'))
                ->where($db->quoteName('alias') . ' = :a')
                ->bind(':a', $this->alias);
            $other = (int) $db->setQuery($q)->loadResult();

            if (!$other || $other === (int) $this->id) {
                break;
            }

            if ($typed) {
                $this->setError(Text::_('COM_LATERALLINE_ERROR_ALIAS_USED'));

                return false;
            }

            $this->alias = $base . '_' . (++$n);
        }

        if (!in_array($this->type, ['file', 'linked'], true)) {
            $this->type = 'file';
        }

        if (!$this->access) {
            $this->access = 1;
        }

        $now  = (new Date())->toSql();
        $user = Factory::getApplication()->getIdentity();

        if (!$this->id) {
            $this->created    = $this->created ?: $now;
            $this->created_by = $this->created_by ?: (int) $user->id;
        } else {
            $this->modified    = $now;
            $this->modified_by = (int) $user->id;
        }

        return true;
    }
}
