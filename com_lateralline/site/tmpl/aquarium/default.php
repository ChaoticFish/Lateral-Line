<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Spec;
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
    // the layout tools (Arrange, Hatchery panel) are on for an Aquarium whose JSON has a "hatchery" list, even an empty one
    'tools'    => array_key_exists('hatchery', $spec),
    'editor'   => !Factory::getApplication()->getIdentity()->guest && Factory::getApplication()->getIdentity()->authorise('core.edit', 'com_lateralline'),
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
        'min'      => Spec::MIN_SIZE[$f['type']] ?? [1, 1],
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

// Look: the menu item's choice, else the Aquarium's own "look", else Standard. Old names chaos and chaotic read as Clean Chaos.
$looks = ['standard', 'cleanchaos', 'appropriatechaos'];
$alias = ['chaos' => 'cleanchaos', 'chaotic' => 'cleanchaos'];
$look  = strtolower((string) ($this->params->get('look') ?: ($spec['look'] ?? 'standard')));
$look  = $alias[$look] ?? $look;
$look  = in_array($look, $looks, true) ? $look : 'standard';
$showLooks = (int) $this->params->get('show_looks', 1) === 1;
$wide      = (int) $this->params->get('full_width', 0) === 1;
$pageClass = trim(htmlspecialchars((string) $this->params->get('pageclass_sfx', ''), ENT_QUOTES, 'UTF-8'));
$rootClass = 'll-root' . ($wide ? ' ll-wide' : '') . ($pageClass !== '' ? ' ' . $pageClass : '');
?>
<div class="<?php echo $rootClass; ?>" data-ll-look="<?php echo $look; ?>"<?php echo $showLooks ? ' data-ll-looks="1"' : ''; ?> data-ll-aquarium data-ll-api="<?php echo $this->escape($api); ?>" data-ll-id="<?php echo $id; ?>" data-ll-theme="auto" data-ll-save="<?php echo $this->escape($save); ?>" data-ll-token="<?php echo $this->escape(Session::getFormToken()); ?>" data-ll-member="<?php echo $user->guest ? '0' : '1'; ?>">
    <header class="ll-top">
        <div>
            <h1 class="ll-h1"><?php echo $this->escape((string) ($spec['title'] ?? $this->row->title)); ?></h1>
            <?php if (!empty($spec['subtitle'])) : ?>
                <p class="ll-sub"><?php echo $this->escape((string) $spec['subtitle']); ?></p>
            <?php endif; ?>
        </div>
        <div class="ll-tools">
            <?php if ($client['tools']) : ?>
                <button type="button" class="ll-btn ll-arrange-btn" data-ll-arrange-btn aria-pressed="false"><?php echo Text::_('COM_LATERALLINE_JS_ARRANGE'); ?></button>
                <button type="button" class="ll-btn" data-ll-hatchery-btn aria-expanded="false" aria-controls="ll-hatchery"><?php echo Text::_('COM_LATERALLINE_JS_HATCHERY'); ?></button>
            <?php endif; ?>
            <?php if ($showLooks) : ?>
                <span class="ll-lookpick"><label for="ll-look"><?php echo Text::_('COM_LATERALLINE_LOOK'); ?></label>
                <select id="ll-look" data-ll-look-select>
                    <option value="standard"><?php echo Text::_('COM_LATERALLINE_LOOK_STANDARD'); ?></option>
                    <option value="cleanchaos"><?php echo Text::_('COM_LATERALLINE_LOOK_CLEAN'); ?></option>
                    <option value="appropriatechaos"><?php echo Text::_('COM_LATERALLINE_LOOK_APPROPRIATE'); ?></option>
                </select></span>
            <?php endif; ?>
            <button type="button" class="ll-btn" data-ll-theme-btn></button>
        </div>
    </header>

    <?php if ($hasControls) : ?>
        <form class="ll-controls" data-ll-controls role="search" aria-label="<?php echo Text::_('COM_LATERALLINE_JS_FILTERS_APPLIED'); ?>"></form>
    <?php endif; ?>

    <p class="ll-live" role="status" aria-live="polite" data-ll-live></p>

    <noscript><p class="ll-msg"><?php echo $this->escape(Text::_('JGLOBAL_WARNJAVASCRIPT')); ?></p></noscript>

    <?php if ($client['tools']) : ?>
        <div class="ll-arrangebar" data-ll-arrangebar hidden>
            <p class="ll-note" id="ll-arrange-help"><?php echo Text::_('COM_LATERALLINE_JS_ARRANGE_HELP'); ?></p>
            <p class="ll-arrange-actions">
                <button type="button" class="ll-btn ll-btn-s" data-ll-arrange-done><?php echo Text::_('COM_LATERALLINE_JS_ARRANGE_DONE'); ?></button>
                <?php if ($client['editor']) : ?>
                    <button type="button" class="ll-btn ll-btn-s" data-ll-arrange-default><?php echo Text::_('COM_LATERALLINE_JS_ARRANGE_DEFAULT'); ?></button>
                <?php endif; ?>
                <span class="ll-note" data-ll-arrange-status></span>
            </p>
        </div>
    <?php endif; ?>

    <div class="ll-grid" data-ll-grid></div>

    <?php if ($client['tools']) : ?>
        <aside class="ll-hatchery" id="ll-hatchery" role="region" aria-labelledby="ll-hatchery-t" popover="manual" data-ll-hatchery hidden></aside>
    <?php endif; ?>

    <script type="application/json" data-ll-spec><?php echo $json; ?></script>
</div>
