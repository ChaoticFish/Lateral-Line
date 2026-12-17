<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** @var \ChaoticFishDesign\Component\LateralLine\Administrator\View\Aquariums\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('table.columns')->useScript('multiselect');

$user      = $this->getCurrentUser();
$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$canEdit   = $user->authorise('core.edit', 'com_lateralline');
$canChange = $user->authorise('core.edit.state', 'com_lateralline');
?>
<form action="<?php echo Route::_('index.php?option=com_lateralline&view=aquariums'); ?>" method="post" name="adminForm" id="adminForm">
    <div id="j-main-container" class="j-main-container">
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
        <?php if (empty($this->items)) : ?>
            <div class="alert alert-info">
                <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
            </div>
        <?php else : ?>
            <table class="table" id="aquariumList">
                <caption class="visually-hidden">
                    <?php echo Text::_('COM_LATERALLINE_AQUARIUMS_TABLE_CAPTION'); ?>,
                    <span id="orderedBy"><?php echo Text::_('JGLOBAL_SORTED_BY'); ?> </span>,
                    <span id="filteredBy"><?php echo Text::_('JGLOBAL_FILTERED_BY'); ?></span>
                </caption>
                <thead>
                    <tr>
                        <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                        <th scope="col" class="w-1 text-center"><?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.published', $listDirn, $listOrder); ?></th>
                        <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'JGLOBAL_TITLE', 'a.title', $listDirn, $listOrder); ?></th>
                        <th scope="col" class="w-15 d-none d-md-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ACCESS', 'a.access', $listDirn, $listOrder); ?></th>
                        <th scope="col" class="w-15 d-none d-md-table-cell"><?php echo Text::_('COM_LATERALLINE_HEADING_OPEN'); ?></th>
                        <th scope="col" class="w-10 d-none d-lg-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'JGLOBAL_FIELD_MODIFIED_LABEL', 'a.modified', $listDirn, $listOrder); ?></th>
                        <th scope="col" class="w-1 d-none d-md-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($this->items as $i => $item) : ?>
                    <tr class="row<?php echo $i % 2; ?>">
                        <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->title); ?></td>
                        <td class="text-center"><?php echo HTMLHelper::_('jgrid.published', $item->published, $i, 'aquariums.', $canChange); ?></td>
                        <th scope="row">
                            <?php if ($canEdit) : ?>
                                <a href="<?php echo Route::_('index.php?option=com_lateralline&task=aquarium.edit&id=' . (int) $item->id); ?>"><?php echo $this->escape($item->title); ?></a>
                            <?php else : ?>
                                <?php echo $this->escape($item->title); ?>
                            <?php endif; ?>
                            <div class="small text-muted"><?php echo $this->escape($item->alias); ?></div>
                        </th>
                        <td class="d-none d-md-table-cell"><?php echo $this->escape($item->access_level); ?></td>
                        <td class="d-none d-md-table-cell">
                            <a href="<?php echo $this->escape(Uri::root() . 'index.php?option=com_lateralline&view=aquarium&id=' . (int) $item->id); ?>" target="_blank" rel="noopener">
                                <?php echo Text::_('COM_LATERALLINE_OPEN_ON_SITE'); ?><span class="visually-hidden"> <?php echo $this->escape($item->title); ?> <?php echo Text::_('JBROWSERTARGET_NEW'); ?></span>
                            </a>
                        </td>
                        <td class="small d-none d-lg-table-cell"><?php echo $item->modified ? HTMLHelper::_('date', $item->modified, Text::_('DATE_FORMAT_LC4')) : '–'; ?></td>
                        <td class="d-none d-md-table-cell"><?php echo (int) $item->id; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>
        <input type="hidden" name="task" value="">
        <input type="hidden" name="boxchecked" value="0">
        <?php echo HTMLHelper::_('form.token'); ?>
    </div>
</form>
