<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Model;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Spec;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class AquariumModel extends AdminModel
{
    public $typeAlias = 'com_lateralline.aquarium';

    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_lateralline.aquarium', 'aquarium', ['control' => 'jform', 'load_data' => $loadData]);

        return $form ?: false;
    }

    protected function loadFormData()
    {
        $data = Factory::getApplication()->getUserState('com_lateralline.edit.aquarium.data', []);

        if (empty($data)) {
            $data = $this->getItem();

            if (empty($data->id)) {
                $data->spec = Spec::starter();
            }
        }

        return $data;
    }

    protected function canDelete($record)
    {
        return Factory::getApplication()->getIdentity()->authorise('core.delete', 'com_lateralline');
    }

    protected function canEditState($record)
    {
        return Factory::getApplication()->getIdentity()->authorise('core.edit.state', 'com_lateralline');
    }

    /**
     * Copy Aquariums. The copy starts unpublished and has its own alias.
     *
     * @param   int[]  $pks  Ids to copy.
     */
    public function duplicate(array $pks): bool
    {
        foreach ($pks as $pk) {
            $table = $this->getTable();

            if (!$table->load((int) $pk)) {
                continue;
            }

            $base = $table->alias;
            $n    = 1;

            do {
                $alias = $base . '-copy' . ($n > 1 ? '-' . $n : '');
                $n++;
                $probe = $this->getTable();
            } while ($probe->load(['alias' => $alias]));

            $table->id        = 0;
            $table->title     = $table->title . ' (copy)';
            $table->alias     = $alias;
            $table->published = 0;
            $table->created   = null;
            $table->modified  = null;

            if (!$table->store()) {
                $this->setError($table->getError());

                return false;
            }
        }

        return true;
    }
}
