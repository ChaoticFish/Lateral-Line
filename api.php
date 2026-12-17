<?php
/**
 * Lateral Line spike: data endpoint. GET api.php?a=<aquarium>&f=<fish>[&filters=<json>]
 * Returns JSON for one fish. Which file and query to use always comes from the saved Aquarium file.
 *
 * @package    Lateral Line
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

require __DIR__ . '/src/Stream.php';
require __DIR__ . '/src/Query.php';
require __DIR__ . '/src/Aquarium.php';

use LateralLine\Aquarium;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function ll_fail(int $code, string $msg): never
{
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    ll_fail(405, 'GET only.');
}

$a = (string) ($_GET['a'] ?? '');
$f = (string) ($_GET['f'] ?? '');
$filters = [];

if (isset($_GET['filters'])) {
    $raw = (string) $_GET['filters'];

    if (strlen($raw) > 2000) {
        ll_fail(400, 'Filters too long.');
    }

    $filters = json_decode($raw, true, 4);

    if (!is_array($filters) || !array_is_list($filters) || count($filters) > 10) {
        ll_fail(400, 'Bad filters.');
    }
}

try {
    $aq = Aquarium::load(__DIR__, $a);
    echo json_encode($aq->data($f, $filters), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (OutOfBoundsException $e) {
    ll_fail(404, 'No such fish.');
} catch (InvalidArgumentException $e) {
    // Short, generic messages only: nothing about paths or the server.
    ll_fail(400, $e->getMessage());
}
