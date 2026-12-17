<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var \ChaoticFishDesign\Component\LateralLine\Site\View\Aquarium\HtmlView $this */

$spec = $this->spec;
$id   = (int) $this->row->id;

// What the browser needs to lay out the page. The saved queries stay on the server.
// "fish" holds every fish this visitor may read (the Aquarium's own and the Hatchery's); "layout" says which are on the page.
$client = [
    'controls' => [],
    'fish'     => [],
    'layout'   => $this->layout,
    'hatchery' => !empty($spec['hatchery']),
];

foreach ((array) ($spec['controls'] ?? []) as $c) {
    $client['controls'][] = [
        'id'    => (string) $c['id'],
        'type'  => (string) $c['type'],
        'label' => (string) ($c['label'] ?? $c['id']),
    ];
}

$hatchIds = array_column((array) ($spec['hatchery'] ?? []), 'id');

foreach ((array) ($spec['pool'] ?? $spec['fish'] ?? []) as $f) {
    $q     = (array) ($f['query'] ?? []);
    $hatch = in_array($f['id'], $hatchIds, true);

    $client['fish'][] = [
        'id'       => (string) $f['id'],
        'type'     => (string) $f['type'],
        'title'    => (string) ($f['title'] ?? ''),
        'subtitle' => (string) ($f['subtitle'] ?? ''),
        'grid'     => $f['grid'],
        'kpi'      => $f['kpi'] ?? null,
        'stack'    => !empty($f['stack']),
        'area'     => !empty($f['area']),
        'donut'    => !empty($f['donut']),
        'paged'    => $f['type'] === 'table',
        'sortable' => $f['type'] === 'table' && isset($q['select']),
        'searchable' => $f['type'] === 'table' && isset($q['select']),
        'hatch'    => $hatch,
        'label'    => (string) ($f['label'] ?? $f['title'] ?? ''),
        'group'    => (string) ($f['group'] ?? ''),
        'about'    => (string) ($f['description'] ?? ''),
    ];
}

$api  = Route::_('index.php?option=com_lateralline&task=aquarium.data&id=' . $id, false);
$save = Route::_('index.php?option=com_lateralline&task=aquarium.layout&id=' . $id, false);
$user = Factory::getApplication()->getIdentity();
$json = json_encode($client, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
$hasControls = !empty($client['controls']);
?>
<div class="ll-root" data-ll-aquarium data-ll-api="<?php echo $this->escape($api); ?>" data-ll-id="<?php echo $id; ?>" data-ll-theme="auto" data-ll-save="<?php echo $this->escape($save); ?>" data-ll-token="<?php echo $this->escape(Session::getFormToken()); ?>" data-ll-member="<?php echo $user->guest ? '0' : '1'; ?>">
    <header class="ll-top">
        <div>
            <h1 class="ll-h1"><?php echo $this->escape((string) ($spec['title'] ?? $this->row->title)); ?></h1>
            <?php if (!empty($spec['subtitle'])) : ?>
                <p class="ll-sub"><?php echo $this->escape((string) $spec['subtitle']); ?></p>
            <?php endif; ?>
        </div>
        <div class="ll-tools">
            <?php if ($client['hatchery']) : ?>
                <button type="button" class="ll-btn" data-ll-hatchery-btn aria-expanded="false" aria-controls="ll-hatchery"><?php echo Text::_('COM_LATERALLINE_JS_HATCHERY'); ?></button>
            <?php endif; ?>
            <button type="button" class="ll-btn" data-ll-theme-btn></button>
        </div>
    </header>

    <?php if ($hasControls) : ?>
        <form class="ll-controls" data-ll-controls role="search" aria-label="<?php echo Text::_('COM_LATERALLINE_JS_FILTERS_APPLIED'); ?>"></form>
    <?php endif; ?>

    <p class="ll-live" role="status" aria-live="polite" data-ll-live></p>

    <noscript><p class="ll-msg"><?php echo $this->escape(Text::_('JGLOBAL_WARNJAVASCRIPT')); ?></p></noscript>

    <div class="ll-grid" data-ll-grid></div>

    <?php if ($client['hatchery']) : ?>
        <aside class="ll-hatchery" id="ll-hatchery" role="region" aria-labelledby="ll-hatchery-t" data-ll-hatchery hidden></aside>
    <?php endif; ?>

    <script type="application/json" data-ll-spec><?php echo $json; ?></script>
</div>
