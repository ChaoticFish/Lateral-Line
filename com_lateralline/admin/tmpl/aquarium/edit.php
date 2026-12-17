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

/** @var \ChaoticFishDesign\Component\LateralLine\Administrator\View\Aquarium\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')->useScript('form.validate')->useStyle('com_lateralline.admin');

$examples = [
    'kpi'   => '{ "id": "people", "type": "kpi", "title": "Headcount", "stream": "hr_people", "grid": {"x":0,"y":0,"w":3,"h":2},
  "query": { "filters": [{"field":"status","op":"=","value":"Active"}],
             "measures": [{"agg":"count","as":"n","label":"People","format":"number"}] } }',
    'bar'   => '{ "id": "by-dept", "type": "bar", "title": "People by department", "stream": "hr_people", "grid": {"x":0,"y":2,"w":6,"h":5},
  "query": { "groupBy": "department", "groupLabel": "Department",
             "measures": [{"agg":"count","as":"n","label":"People","format":"number"}] } }',
    'stack' => '"stack": true,  "query": { "groupBy": "department", "seriesBy": "status", "measures": [...one measure...] }',
    'line'  => '{ "id": "hires", "type": "line", "title": "Hires by year", "stream": "hr_people", "grid": {"x":6,"y":2,"w":6,"h":5},
  "query": { "groupBy": "hire_date:year", "measures": [{"agg":"count","as":"n","label":"Hires"}] } }',
    'pie'   => '{ "id": "mix", "type": "pie", "title": "By location", "donut": true, "stream": "hr_people", "grid": {"x":0,"y":7,"w":4,"h":5},
  "query": { "groupBy": "location", "top": 5, "measures": [{"agg":"count","as":"n","label":"People"}] } }',
    'text'  => '{ "id": "campaign", "type": "text", "title": "Campaign Summary", "stream": "campaign_summary", "grid": {"x":0,"y":0,"w":6,"h":5},
  "query": { "select": ["heading", "body", {"field":"updated","format":"date"}], "pageSize": 5 } }
(Columns named heading, body and updated. Replace the file in the Stream to change the text.)',
    'hatch' => '"hatchery": [
  { "id": "h-bar", "label": "Bar Chart", "group": "Charts", "description": "Active people by grade",
    "type": "bar", "title": "Bar Chart", "stream": "hr_people", "grid": {"w":6,"h":5},
    "query": { "groupBy": "grade", "measures": [{"agg":"count","as":"n","label":"People"}] } }
]  (Fish people can add or remove from the Hatchery panel. No "hatchery" list means no panel.)',
    'table' => '{ "id": "rows", "type": "table", "title": "People", "access": 3, "stream": "hr_people", "grid": {"x":4,"y":7,"w":8,"h":6},
  "query": { "select": ["employee_id","department","title","hire_date"], "pageSize": 25, "sort": {"by":"hire_date","dir":"desc"} } }',
    'calc'  => '"measures": [ {"agg":"sum","field":"budget_amount","as":"budget","format":"currency"},
  {"agg":"sum","field":"actual_amount","as":"actual","format":"currency"},
  {"calc":["sub","budget","actual"],"as":"left","label":"Remaining","format":"currency"},
  {"calc":["div","actual","budget"],"as":"used","label":"Used","format":"percent"} ]',
    'ctl'   => '"controls": [ {"id":"dept","type":"select","label":"Department","column":"department"}, {"id":"find","type":"search","label":"Find"} ]',
];
?>
<form action="<?php echo Route::_('index.php?option=com_lateralline&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="aquarium-form" aria-label="<?php echo Text::_('COM_LATERALLINE_AQUARIUM_FORM'); ?>" class="form-validate">
    <div class="main-card mt-3 p-3">
        <div class="row">
            <div class="col-lg-8">
                <?php echo $this->form->renderField('title'); ?>
                <?php echo $this->form->renderField('alias'); ?>
                <?php echo $this->form->renderField('published'); ?>
                <?php echo $this->form->renderField('access'); ?>
                <?php echo $this->form->renderField('description'); ?>
                <?php echo $this->form->renderField('spec'); ?>
                <?php echo $this->form->renderField('id'); ?>
            </div>
            <div class="col-lg-4">
                <h2 class="h5"><?php echo Text::_('COM_LATERALLINE_HELP_STREAMS'); ?></h2>
                <?php if (!$this->streams) : ?>
                    <p class="text-muted"><?php echo Text::_('COM_LATERALLINE_HELP_NO_STREAMS'); ?></p>
                <?php else : ?>
                    <table class="table table-sm">
                        <caption class="visually-hidden"><?php echo Text::_('COM_LATERALLINE_HELP_STREAMS'); ?></caption>
                        <thead><tr><th scope="col"><?php echo Text::_('COM_LATERALLINE_HELP_ALIAS'); ?></th><th scope="col"><?php echo Text::_('JGLOBAL_TITLE'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($this->streams as $s) : ?>
                            <tr><td><code><?php echo $this->escape($s->alias); ?></code></td><td><?php echo $this->escape($s->title); ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
                <h2 class="h5"><?php echo Text::_('COM_LATERALLINE_HELP_LEVELS'); ?></h2>
                <p class="small"><?php echo Text::_('COM_LATERALLINE_HELP_LEVELS_DESC'); ?></p>
                <ul class="small">
                    <?php foreach ($this->levels as $l) : ?>
                        <li><code><?php echo (int) $l->id; ?></code> <?php echo $this->escape($l->title); ?></li>
                    <?php endforeach; ?>
                </ul>
                <h2 class="h5"><?php echo Text::_('COM_LATERALLINE_HELP_EXAMPLES'); ?></h2>
                <?php foreach ($examples as $k => $code) : ?>
                    <details class="mb-2">
                        <summary><?php echo Text::_('COM_LATERALLINE_EXAMPLE_' . strtoupper($k)); ?></summary>
                        <pre class="ll-example"><code><?php echo $this->escape($code); ?></code></pre>
                    </details>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
