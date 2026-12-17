<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Controller;

use ChaoticFishDesign\Component\LateralLine\Administrator\Service\FolderCheck;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class StreamsController extends AdminController
{
    protected $text_prefix = 'COM_LATERALLINE';

    public function getModel($name = 'Stream', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /** The "Check folder" button. */
    public function checkFolder(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('lateralline.upload', 'com_lateralline')) {
            $this->app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
        } else {
            foreach (FolderCheck::run() as [$level, $text]) {
                $this->app->enqueueMessage($text, $level === 'success' ? 'message' : $level);
            }
        }

        $this->setRedirect(Route::_('index.php?option=com_lateralline&view=streams', false));
    }
}
