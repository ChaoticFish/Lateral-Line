<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\View\Aquarium;

use ChaoticFishDesign\Component\LateralLine\Administrator\Service\Streams;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class HtmlView extends BaseHtmlView
{
    public $form;

    public $item;

    public $state;

    /** @var list<object> Streams that exist (alias, title, type), listed beside the editor. */
    public $streams = [];

    /** @var list<object> View levels, listed beside the editor so the numbers can be used in the JSON. */
    public $levels = [];

    public function display($tpl = null)
    {
        $model       = $this->getModel();
        $this->form  = $model->getForm();
        $this->item  = $model->getItem();
        $this->state = $model->getState();

        if (count($errors = $model->getErrors())) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

        $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

        $this->streams = $db->setQuery($db->getQuery(true)->select('alias, title, type, access')->from($db->quoteName('#__lateralline_streams'))->order('title'))->loadObjectList();
        $this->levels  = $db->setQuery($db->getQuery(true)->select('id, title')->from($db->quoteName('#__viewlevels'))->order('ordering, id'))->loadObjectList();

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $isNew   = (int) $this->item->id === 0;
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_($isNew ? 'COM_LATERALLINE_AQUARIUM_NEW' : 'COM_LATERALLINE_AQUARIUM_EDIT'), 'chart-bar');

        $toolbar->apply('aquarium.apply');
        $toolbar->save('aquarium.save');

        if ($this->getCurrentUser()->authorise('core.create', 'com_lateralline')) {
            $toolbar->save2new('aquarium.save2new');
        }

        $toolbar->cancel('aquarium.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
    }
}
