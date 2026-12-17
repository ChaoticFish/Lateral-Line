<?php
/**
 * Lateral Line spike: demo page. Reads one saved Aquarium file and writes the grid.
 * Plain PHP so it can be tested without Joomla; the Joomla package comes after the spike is approved.
 *
 * @package    Lateral Line
 * @license    GNU General Public License version 2 or later
 */

declare(strict_types=1);

require __DIR__ . '/src/Stream.php';
require __DIR__ . '/src/Query.php';
require __DIR__ . '/src/Aquarium.php';

use LateralLine\Aquarium;

const LL_VERSION = '0.0.1';

$id = (string) ($_GET['a'] ?? 'demo');

try {
    $aq = Aquarium::load(__DIR__, $id);
} catch (InvalidArgumentException $e) {
    http_response_code(404);
    echo 'No such Aquarium.';
    exit;
}

$spec = $aq->spec;
$h    = static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$min  = ['kpi' => [2, 2], 'bar' => [3, 3], 'line' => [3, 3], 'table' => [3, 3]];
$v    = '?v=' . LL_VERSION;
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($spec['title'] ?? 'Aquarium') ?> | Lateral Line</title>
<style>body{margin:0}</style>
<link rel="stylesheet" href="media/vendor/gridstack/gridstack.min.css<?= $v ?>">
<link rel="stylesheet" href="media/css/ll.min.css<?= $v ?>">
</head>
<body>
<div class="ll" data-ll-aquarium data-ll-id="<?= $h($id) ?>" data-ll-api="api.php" data-ll-theme="auto">
  <a class="ll-btn ll-skip" href="#ll-grid">Skip to the dashboard</a>
  <header class="ll-top">
    <div>
      <h1 class="ll-title"><?= $h($spec['title'] ?? 'Aquarium') ?></h1>
      <?php if (!empty($spec['subtitle'])) : ?><p class="ll-sub"><?= $h($spec['subtitle']) ?></p><?php endif; ?>
    </div>
    <div class="ll-bar">
      <button type="button" class="ll-btn" data-ll-edit aria-pressed="false">Edit layout</button>
      <button type="button" class="ll-btn" data-ll-reset hidden>Reset layout</button>
      <button type="button" class="ll-btn" data-ll-theme-btn>Theme: Auto</button>
    </div>
  </header>
  <div class="ll-vh" role="status" aria-live="polite" data-ll-live></div>
  <main id="ll-grid" tabindex="-1">
    <p class="ll-vh" id="ll-help">When pressed, the arrow keys move this fish, Shift with the arrow keys resizes it, and Enter or Escape finishes.</p>
    <div class="grid-stack" data-ll-cell="64">
<?php foreach ($spec['fish'] as $f) :
    $g  = $f['grid'];
    [$mw, $mh] = $min[$f['type']];
    $tid = 'll-t-' . $f['id'];
?>
      <div class="grid-stack-item" gs-id="<?= $h($f['id']) ?>" gs-x="<?= $g['x'] ?>" gs-y="<?= $g['y'] ?>" gs-w="<?= $g['w'] ?>" gs-h="<?= $g['h'] ?>" gs-min-w="<?= $mw ?>" gs-min-h="<?= $mh ?>">
        <div class="grid-stack-item-content ll-fish" role="group" data-ll-type="<?= $h($f['type']) ?>" data-ll-title="<?= $h($f['title']) ?>" data-ll-caption="<?= $h($f['caption'] ?? '') ?>" aria-labelledby="<?= $h($tid) ?>">
          <div class="ll-head">
            <h2 class="ll-name" id="<?= $h($tid) ?>"><?= $h($f['title']) ?></h2>
            <div class="ll-acts">
<?php if ($f['type'] === 'bar' || $f['type'] === 'line') : ?>
              <button type="button" class="ll-btn" data-ll-table aria-pressed="false">Table view</button>
<?php endif; ?>
              <button type="button" class="ll-btn" data-ll-move hidden aria-pressed="false" aria-describedby="ll-help" aria-label="Move or resize <?= $h($f['title']) ?>">Move or resize</button>
            </div>
          </div>
          <div class="ll-body"><p class="ll-msg">Loading&hellip;</p></div>
        </div>
      </div>
<?php endforeach; ?>
    </div>
  </main>
</div>
<script src="media/vendor/echarts/echarts.common.min.js<?= $v ?>"></script>
<script src="media/vendor/gridstack/gridstack-all.js<?= $v ?>"></script>
<script src="media/js/ll.js<?= $v ?>"></script>
</body>
</html>
