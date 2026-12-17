<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\View\Streams;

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

        ToolbarHelper::title(Text::_('COM_LATERALLINE_STREAMS'), 'database');

        if ($user->authorise('lateralline.upload', 'com_lateralline')) {
            $toolbar->standardButton('uploadstream', 'COM_LATERALLINE_UPLOAD_STREAM', 'stream.add')->icon('icon-upload')->listCheck(false);
            $toolbar->linkButton('linkstream', 'COM_LATERALLINE_LINK_STREAMS')->url('index.php?option=com_lateralline&task=stream.add&type=linked')->icon('icon-link');
            $toolbar->standardButton('checkfolder', 'COM_LATERALLINE_CHECK_FOLDER_BTN', 'streams.checkFolder')->icon('icon-shield')->listCheck(false);
        }

        if ($user->authorise('core.edit.state', 'com_lateralline')) {
            $toolbar->publish('streams.publish')->listCheck(true);
            $toolbar->unpublish('streams.unpublish')->listCheck(true);
        }

        if ($user->authorise('lateralline.upload', 'com_lateralline')) {
            $toolbar->delete('streams.delete', 'JTOOLBAR_DELETE')->message('COM_LATERALLINE_CONFIRM_DELETE_STREAM')->listCheck(true);
        }

        if ($user->authorise('core.admin', 'com_lateralline') || $user->authorise('core.options', 'com_lateralline')) {
            $toolbar->preferences('com_lateralline');
        }
    }
}
