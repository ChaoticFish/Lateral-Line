<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Site\Model;

use ChaoticFishDesign\Component\LateralLine\Administrator\Service\Dashboard;
use ChaoticFishDesign\Component\LateralLine\Administrator\Service\Layouts;
use ChaoticFishDesign\Component\LateralLine\Administrator\Service\Streams;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class AquariumModel extends BaseDatabaseModel
{
    /**
     * One Aquarium as the current visitor may see it.
     *
     * @return  object  row, spec (only the fish this visitor may read, with their own changes applied), full (the visible spec before those changes),
     *                  layout (their saved changes), dashboard (the service that answers data requests).
     *
     * @throws  \Exception  with code 404 (not found or not published) or 403 (not allowed).
     */
    public function getItem(?int $id = null): object
    {
        $db   = $this->getDatabase();
        $user = Factory::getApplication()->getIdentity();
        $id   = (int) $id;

        if ($id < 1) {
            throw new \Exception('Not found', 404);
        }

        $row = $db->setQuery(
            $db->getQuery(true)->select('*')->from($db->quoteName('#__lateralline_aquariums'))
                ->where($db->quoteName('id') . ' = :id')->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER)
        )->loadObject();

        if (!$row || (int) $row->published !== 1) {
            throw new \Exception('Not found', 404);
        }

        if (!in_array((int) $row->access, array_map('intval', $user->getAuthorisedViewLevels()), true)) {
            throw new \Exception('Not allowed', 403);
        }

        $spec = json_decode((string) $row->spec, true);

        if (!is_array($spec)) {
            throw new \Exception('Not found', 404);
        }

        $dash = new Dashboard(new Streams($db), $user, $user->authorise('core.edit', 'com_lateralline'));

        $full    = $dash->visible($spec);
        $layouts = new Layouts($db);
        $layout  = $dash->cleanLayout($full, $layouts->load((int) $row->id, (int) $user->id));

        return (object) ['row' => $row, 'spec' => $dash->withLayout($full, $layout), 'full' => $full, 'layout' => $layout, 'dashboard' => $dash, 'layouts' => $layouts];
    }
}
