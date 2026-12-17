<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Joomla\Utilities\ArrayHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class AquariumsController extends AdminController
{
    protected $text_prefix = 'COM_LATERALLINE';

    public function getModel($name = 'Aquarium', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    public function duplicate(): void
    {
        $this->checkToken();

        $pks = ArrayHelper::toInteger((array) $this->input->post->get('cid', [], 'array'));

        if (!$this->app->getIdentity()->authorise('core.create', 'com_lateralline')) {
            $this->app->enqueueMessage(Text::_('JLIB_APPLICATION_ERROR_CREATE_RECORD_NOT_PERMITTED'), 'error');
        } elseif (!$pks) {
            $this->app->enqueueMessage(Text::_('JGLOBAL_NO_ITEM_SELECTED'), 'warning');
        } elseif ($this->getModel()->duplicate($pks)) {
            $this->setMessage(Text::plural('COM_LATERALLINE_N_ITEMS_DUPLICATED', count($pks)));
        } else {
            $this->app->enqueueMessage($this->getModel()->getError(), 'error');
        }

        $this->setRedirect(Route::_('index.php?option=com_lateralline&view=aquariums', false));
    }
}
