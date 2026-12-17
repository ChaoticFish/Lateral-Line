<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\View\Aquariums;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class HtmlView extends BaseHtmlView
{
    public $items;

    public $pagination;

    public $state;

    public $filterForm;

    public $activeFilters;

    public function display($tpl = null)
    {
        $model = $this->getModel();

        $this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->state         = $model->getState();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        $user    = $this->getCurrentUser();
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_LATERALLINE_AQUARIUMS'), 'chart-bar');

        if ($user->authorise('core.create', 'com_lateralline')) {
            $toolbar->addNew('aquarium.add');
        }

        if ($user->authorise('core.edit.state', 'com_lateralline')) {
            $toolbar->publish('aquariums.publish')->listCheck(true);
            $toolbar->unpublish('aquariums.unpublish')->listCheck(true);
        }

        if ($user->authorise('core.create', 'com_lateralline')) {
            $toolbar->standardButton('duplicate', 'JTOOLBAR_DUPLICATE', 'aquariums.duplicate')->icon('icon-copy')->listCheck(true);
        }

        if ($user->authorise('core.delete', 'com_lateralline')) {
            $toolbar->delete('aquariums.delete', 'JTOOLBAR_DELETE')->message('JGLOBAL_CONFIRM_DELETE')->listCheck(true);
        }

        if ($user->authorise('core.admin', 'com_lateralline') || $user->authorise('core.options', 'com_lateralline')) {
            $toolbar->preferences('com_lateralline');
        }
    }
}
