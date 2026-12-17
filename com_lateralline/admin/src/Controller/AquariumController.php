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

class AquariumController extends FormController
{
    protected $text_prefix = 'COM_LATERALLINE';

    /** Joomla would guess the plural of "aquarium" as "aquaria"; the list screen is "aquariums". */
    protected $view_list = 'aquariums';

    protected $view_item = 'aquarium';
}
