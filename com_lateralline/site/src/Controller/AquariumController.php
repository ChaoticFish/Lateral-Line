<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Site\Controller;

use Joomla\CMS\MVC\Controller\BaseController;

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

    private function reply(int $code, array $body): never
    {
        http_response_code($code);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $this->app->close();
        exit;
    }
}
