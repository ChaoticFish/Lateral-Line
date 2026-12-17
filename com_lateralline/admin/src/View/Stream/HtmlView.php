<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\View\Stream;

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

    /** @var array|null What the saved Stream looks like when read (columns, rows, link report). */
    public $preview;

    /** @var string 'file' or 'linked' */
    public $kind = 'file';

    public function display($tpl = null)
    {
        $model       = $this->getModel();
        $this->form  = $model->getForm();
        $this->item  = $model->getItem();
        $this->state = $model->getState();

        if (count($errors = $model->getErrors())) {
            throw new GenericDataException(implode("\n", $errors), 500);
        }

        $data       = $this->form->getData();
        $this->kind = (string) $data->get('type', 'file') === 'linked' ? 'linked' : 'file';

        $this->preview = (int) $this->item->id ? $model->preview((int) $this->item->id) : null;

        $this->addToolbar();

        parent::display($tpl);
    }

    protected function addToolbar(): void
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $isNew   = (int) $this->item->id === 0;
        $toolbar = $this->getDocument()->getToolbar();

        ToolbarHelper::title(Text::_($isNew ? 'COM_LATERALLINE_STREAM_NEW' : 'COM_LATERALLINE_STREAM_EDIT'), 'database');

        $toolbar->apply('stream.apply');
        $toolbar->save('stream.save');
        $toolbar->cancel('stream.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
    }
}
