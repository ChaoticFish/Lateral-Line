<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Controller;

use Joomla\CMS\MVC\Controller\FormController;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class StreamController extends FormController
{
    protected $text_prefix = 'COM_LATERALLINE';

    protected $view_list = 'streams';

    protected $view_item = 'stream';

    /** The toolbar has two Add buttons: one for a file, one for a link between two Streams. */
    public function add()
    {
        $type = $this->input->get('type', 'file', 'cmd') === 'linked' ? 'linked' : 'file';

        $this->app->setUserState('com_lateralline.new.stream.type', $type);
        $this->app->setUserState('com_lateralline.edit.stream.data', null);

        return parent::add();
    }

    protected function allowAdd($data = [])
    {
        return $this->app->getIdentity()->authorise('lateralline.upload', 'com_lateralline');
    }

    protected function allowEdit($data = [], $key = 'id')
    {
        return $this->app->getIdentity()->authorise('lateralline.upload', 'com_lateralline');
    }
}
