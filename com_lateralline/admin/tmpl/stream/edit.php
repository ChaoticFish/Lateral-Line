<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \ChaoticFishDesign\Component\LateralLine\Administrator\View\Stream\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')->useScript('form.validate')->useStyle('com_lateralline.admin');

$linked  = $this->kind === 'linked';
$p       = $this->preview;
$hasData = is_array($p) && empty($p['error']) && !empty($p['columns']);
$saved   = json_decode((string) ($this->item->settings ?? ''), true) ?: [];
$keys    = (array) ($saved['keys'] ?? []);

while (count($keys) < 3) {
    $keys[] = ['', ''];
}

$typeLabel = [
    ''       => Text::_('COM_LATERALLINE_TYPE_AUTO'),
    'number' => Text::_('COM_LATERALLINE_COLTYPE_NUMBER'),
    'date'   => Text::_('COM_LATERALLINE_COLTYPE_DATE'),
    'string' => Text::_('COM_LATERALLINE_COLTYPE_TEXT'),
];
?>
<form action="<?php echo Route::_('index.php?option=com_lateralline&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="stream-form" aria-label="<?php echo Text::_('COM_LATERALLINE_STREAM_FORM'); ?>" class="form-validate" enctype="multipart/form-data">
    <div class="main-card mt-3 p-3">
        <div class="row">
            <div class="col-lg-6">
                <h2 class="h5"><?php echo Text::_('COM_LATERALLINE_SECTION_DETAILS'); ?></h2>
                <?php echo $this->form->renderField('title'); ?>
                <?php echo $this->form->renderField('alias'); ?>
                <?php echo $this->form->renderField('published'); ?>
                <?php echo $this->form->renderField('access'); ?>
                <?php echo $this->form->renderField('type'); ?>
                <?php echo $this->form->renderField('id'); ?>

                <?php if (!$linked) : ?>
                    <h2 class="h5 mt-4"><?php echo Text::_('COM_LATERALLINE_SECTION_FILE'); ?></h2>
                    <?php if ((int) $this->item->id && $this->item->original_name) : ?>
                        <p><?php echo Text::sprintf('COM_LATERALLINE_CURRENT_FILE', $this->escape($this->item->original_name), round($this->item->file_size / 1024)); ?></p>
                    <?php endif; ?>
                    <?php echo $this->form->renderField('upload'); ?>
                <?php else : ?>
                    <h2 class="h5 mt-4"><?php echo Text::_('COM_LATERALLINE_SECTION_LINK'); ?></h2>
                    <p class="small"><?php echo Text::_('COM_LATERALLINE_LINK_HELP'); ?></p>
                    <?php echo $this->form->renderFieldset('linked'); ?>

                    <fieldset class="mb-3">
                        <legend class="h6"><?php echo Text::_('COM_LATERALLINE_KEYS'); ?></legend>
                        <p class="small"><?php echo Text::_('COM_LATERALLINE_KEYS_HELP'); ?></p>
                        <?php foreach ($keys as $n => $k) : ?>
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="ll-key-l-<?php echo $n; ?>"><?php echo Text::sprintf('COM_LATERALLINE_KEY_LEFT', $n + 1); ?></label>
                                    <input type="text" class="form-control" id="ll-key-l-<?php echo $n; ?>" name="jform[keys][<?php echo $n; ?>][left]" value="<?php echo $this->escape($k[0] ?? ''); ?>" maxlength="200">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-0" for="ll-key-r-<?php echo $n; ?>"><?php echo Text::sprintf('COM_LATERALLINE_KEY_RIGHT', $n + 1); ?></label>
                                    <input type="text" class="form-control" id="ll-key-r-<?php echo $n; ?>" name="jform[keys][<?php echo $n; ?>][right]" value="<?php echo $this->escape($k[1] ?? ''); ?>" maxlength="200">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>

                <h2 class="h5 mt-4"><?php echo Text::_('COM_LATERALLINE_SECTION_PRIVACY'); ?></h2>
                <?php echo $this->form->renderFieldset('privacy'); ?>

                <?php if (!$linked) : ?>
                    <h2 class="h5 mt-4"><?php echo Text::_('COM_LATERALLINE_SECTION_READING'); ?></h2>
                    <?php echo $this->form->renderFieldset('reading'); ?>
                <?php else : ?>
                    <?php /* a linked Stream keeps the fiscal-year setting; dates are read from the two files */ ?>
                    <div hidden><?php echo $this->form->renderField('fiscal_start', 'settings'); ?></div>
                <?php endif; ?>
            </div>

            <div class="col-lg-6">
                <h2 class="h5"><?php echo Text::_('COM_LATERALLINE_SECTION_PREVIEW'); ?></h2>
                <?php if (!$p) : ?>
                    <p class="text-muted"><?php echo Text::_($linked ? 'COM_LATERALLINE_PREVIEW_AFTER_SAVE_LINK' : 'COM_LATERALLINE_PREVIEW_AFTER_SAVE'); ?></p>
                <?php elseif (!empty($p['error'])) : ?>
                    <div class="alert alert-danger"><?php echo $this->escape($p['error']); ?></div>
                <?php else : ?>
                    <p>
                        <?php echo Text::sprintf('COM_LATERALLINE_PREVIEW_COUNTS', number_format((int) $p['total']), count($p['columns'])); ?>
                        <?php if ($p['truncated']) : ?>
                            <span class="badge bg-warning text-dark"><?php echo Text::sprintf('COM_LATERALLINE_PREVIEW_TRUNCATED', number_format(\ChaoticFishDesign\Component\LateralLine\Administrator\Data\Reader::MAX_ROWS)); ?></span>
                        <?php endif; ?>
                    </p>

                    <?php if ($linked && !empty($p['report'])) :
                        $r = $p['report']; ?>
                        <div class="alert alert-info">
                            <h3 class="h6"><?php echo Text::_('COM_LATERALLINE_REPORT'); ?></h3>
                            <ul class="mb-0">
                                <li><?php echo Text::sprintf('COM_LATERALLINE_REPORT_ROWS', number_format($r['leftRows']), number_format($r['rightRows']), number_format($r['rightKeys'])); ?></li>
                                <li><?php echo Text::sprintf('COM_LATERALLINE_REPORT_LEFT', number_format($r['leftMatched']), number_format($r['leftUnmatched'])); ?>
                                    <?php if ($r['leftExamples']) : ?><br><small><?php echo Text::_('COM_LATERALLINE_REPORT_E_G'); ?> <?php echo $this->escape(implode('; ', array_map(static fn($x) => str_replace("\x1f", ' / ', $x), array_slice($r['leftExamples'], 0, 5)))); ?></small><?php endif; ?></li>
                                <li><?php echo Text::sprintf($r['mode'] === 'full' ? 'COM_LATERALLINE_REPORT_RIGHT_FULL' : 'COM_LATERALLINE_REPORT_RIGHT', number_format($r['rightUnmatched'])); ?>
                                    <?php if ($r['rightExamples']) : ?><br><small><?php echo Text::_('COM_LATERALLINE_REPORT_E_G'); ?> <?php echo $this->escape(implode('; ', array_map(static fn($x) => str_replace("\x1f", ' / ', $x), array_slice($r['rightExamples'], 0, 5)))); ?></small><?php endif; ?></li>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($hasData) : ?>
                        <h3 class="h6"><?php echo Text::_('COM_LATERALLINE_COLUMNS'); ?></h3>
                        <p class="small"><?php echo Text::_('COM_LATERALLINE_COLUMNS_HELP'); ?></p>
                        <table class="table table-sm">
                            <caption class="visually-hidden"><?php echo Text::_('COM_LATERALLINE_COLUMNS'); ?></caption>
                            <thead>
                                <tr>
                                    <th scope="col"><?php echo Text::_('COM_LATERALLINE_COL_NAME'); ?></th>
                                    <th scope="col"><?php echo Text::_('COM_LATERALLINE_COL_READ_AS'); ?></th>
                                    <?php if (!$linked) : ?><th scope="col"><?php echo Text::_('COM_LATERALLINE_COL_FORCE'); ?></th><?php endif; ?>
                                    <th scope="col"><?php echo Text::_('COM_LATERALLINE_COL_HIDE'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php $i = 0; foreach ($p['columns'] as $name => $type) :
                                $forced = $p['forced'][$name] ?? '';
                                $isHid  = in_array($name, $p['hidden'], true); ?>
                                <tr>
                                    <th scope="row">
                                        <?php echo $this->escape($name); ?>
                                        <input type="hidden" name="jform[cols][<?php echo $i; ?>][name]" value="<?php echo $this->escape($name); ?>">
                                    </th>
                                    <td>
                                        <?php echo $typeLabel[$type] ?? $this->escape($type); ?>
                                        <?php if (!empty($p['bad'][$name])) : ?>
                                            <span class="badge bg-warning text-dark"><?php echo Text::sprintf('COM_LATERALLINE_COL_BAD', (int) $p['bad'][$name]); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (!$linked) : ?>
                                        <td>
                                            <label class="visually-hidden" for="ll-col-type-<?php echo $i; ?>"><?php echo Text::sprintf('COM_LATERALLINE_COL_FORCE_FOR', $this->escape($name)); ?></label>
                                            <select class="form-select form-select-sm" id="ll-col-type-<?php echo $i; ?>" name="jform[cols][<?php echo $i; ?>][type]">
                                                <?php foreach ($typeLabel as $v => $l) : ?>
                                                    <option value="<?php echo $v; ?>"<?php echo $forced === $v ? ' selected' : ''; ?>><?php echo $l; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <input type="checkbox" class="form-check-input" id="ll-col-hide-<?php echo $i; ?>" name="jform[cols][<?php echo $i; ?>][hide]" value="1"<?php echo $isHid ? ' checked' : ''; ?>>
                                        <label class="visually-hidden" for="ll-col-hide-<?php echo $i; ?>"><?php echo Text::sprintf('COM_LATERALLINE_COL_HIDE_FOR', $this->escape($name)); ?></label>
                                    </td>
                                </tr>
                            <?php $i++; endforeach; ?>
                            </tbody>
                        </table>

                        <h3 class="h6"><?php echo Text::_('COM_LATERALLINE_FIRST_ROWS'); ?></h3>
                        <div class="ll-preview-scroll" role="region" tabindex="0" aria-label="<?php echo Text::_('COM_LATERALLINE_FIRST_ROWS'); ?>">
                            <table class="table table-sm table-striped">
                                <thead>
                                    <tr>
                                    <?php foreach (array_keys($p['columns']) as $name) : ?>
                                        <th scope="col"><?php echo $this->escape($name); ?><?php echo in_array($name, $p['hidden'], true) ? ' <span class="badge bg-secondary">' . Text::_('COM_LATERALLINE_HIDDEN') . '</span>' : ''; ?></th>
                                    <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($p['rows'] as $row) : ?>
                                    <tr>
                                    <?php foreach ($row as $v) : ?>
                                        <td><?php echo $v === null ? '–' : $this->escape((string) $v); ?></td>
                                    <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
