<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Site\Controller;

use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class AquariumController extends BaseController
{
    /**
     * The data task: one request answers every fish the visitor may see (or one fish, for paging and sorting).
     * The browser names a fish and its filter choices; the query always comes from the saved Aquarium.
     */
    public function data(): void
    {
        $app = $this->app;

        // The response is written and the app closed here, so send the headers directly.
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');

        if ($this->input->getMethod() !== 'GET') {
            $this->reply(405, ['error' => 'Method not allowed.']);
        }

        try {
            $item = $this->getModel('Aquarium')->getItem($this->input->getInt('id'));
        } catch (\Exception $e) {
            $code = in_array($e->getCode(), [403, 404], true) ? $e->getCode() : 400;
            $this->reply($code, ['error' => $code === 403 ? 'Not allowed.' : 'Not found.']);
        }

        $dir = $this->input->getCmd('dir', 'asc');

        $out = $item->dashboard->data($item->spec, [
            'controls' => $this->input->get('c', [], 'array'),
            'fish'     => $this->input->getString('f', ''),
            'page'     => max(1, $this->input->getInt('page', 1)),
            'sortBy'   => $this->input->getString('sort', '') ?: null,
            'sortDir'  => $dir === 'desc' ? 'desc' : 'asc',
        ]);

        $this->reply(200, $out);
    }

    /**
     * The layout task: save (or reset) the signed-in visitor's own changes to this Aquarium.
     * POST only, needs the form token. Only Hatchery ids and fish ids that exist and that this visitor may read are kept.
     */
    public function layout(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');

        if ($this->input->getMethod() !== 'POST') {
            $this->reply(405, ['error' => 'Method not allowed.']);
        }

        if (!Session::checkToken('post')) {
            $this->reply(403, ['error' => 'Your session has expired. Reload the page.']);
        }

        $user = $this->app->getIdentity();

        if ($user->guest) {
            $this->reply(403, ['error' => 'Sign in to keep your changes.']);
        }

        try {
            $item = $this->getModel('Aquarium')->getItem($this->input->getInt('id'));
        } catch (\Exception $e) {
            $code = in_array($e->getCode(), [403, 404], true) ? $e->getCode() : 400;
            $this->reply($code, ['error' => $code === 403 ? 'Not allowed.' : 'Not found.']);
        }

        if ($this->input->getInt('reset', 0) === 1) {
            $item->layouts->forget((int) $item->row->id, (int) $user->id);
            $this->reply(200, ['saved' => true, 'layout' => ['add' => [], 'remove' => [], 'pos' => []]]);
        }

        $layout = $item->dashboard->cleanLayout($item->full, [
            'add'    => $this->input->get('add', [], 'array'),
            'remove' => $this->input->get('remove', [], 'array'),
            'pos'    => $this->input->getString('pos', ''),
        ]);

        $item->layouts->save((int) $item->row->id, (int) $user->id, $layout);
        $this->reply(200, ['saved' => true, 'layout' => $layout]);
    }

    /**
     * The defaultlayout task: an editor makes the positions they chose the default for everyone.
     * Only the Aquarium's own fish are changed (their "grid"); the whole Aquarium is checked again before it is saved.
     */
    public function defaultlayout(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');

        if ($this->input->getMethod() !== 'POST') {
            $this->reply(405, ['error' => 'Method not allowed.']);
        }

        if (!Session::checkToken('post')) {
            $this->reply(403, ['error' => 'Your session has expired. Reload the page.']);
        }

        $user = $this->app->getIdentity();

        if ($user->guest || !$user->authorise('core.edit', 'com_lateralline')) {
            $this->reply(403, ['error' => 'Not allowed.']);
        }

        $id = $this->input->getInt('id');
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $q  = $db->getQuery(true)->select(['id', 'spec'])->from($db->quoteName('#__lateralline_aquariums'))
            ->where($db->quoteName('id') . ' = :id')->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
        $row  = $db->setQuery($q)->loadObject();
        $spec = $row ? json_decode((string) $row->spec, true) : null;

        if (!is_array($spec)) {
            $this->reply(404, ['error' => 'Not found.']);
        }

        $types = [];

        foreach ((array) ($spec['fish'] ?? []) as $f) {
            $types[$f['id']] = $f['type'];
        }

        $pos = \ChaoticFishDesign\Component\LateralLine\Administrator\Service\Dashboard::cleanPositions(json_decode($this->input->getString('pos', ''), true, 6), $types);

        if (!$pos) {
            $this->reply(400, ['error' => 'Nothing to save.']);
        }

        foreach ($spec['fish'] as $i => $f) {
            if (isset($pos[$f['id']])) {
                $spec['fish'][$i]['grid'] = $pos[$f['id']];
            }
        }

        $streams = new \ChaoticFishDesign\Component\LateralLine\Administrator\Service\Streams($db);
        $errors  = \ChaoticFishDesign\Component\LateralLine\Administrator\Data\Spec::check($spec, $streams->aliases());

        if ($errors) {
            $this->reply(400, ['error' => 'The new layout is not valid.']);
        }

        $upd = (object) [
            'id'          => $id,
            'spec'        => json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'modified'    => \Joomla\CMS\Factory::getDate()->toSql(),
            'modified_by' => (int) $user->id,
        ];
        $db->updateObject('#__lateralline_aquariums', $upd, 'id');
        $this->reply(200, ['saved' => true, 'fish' => count($pos)]);
    }

    private function reply(int $code, array $body): never
    {
        http_response_code($code);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->app->close();
        exit;
    }
}
