<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Site\View\Aquarium;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class HtmlView extends BaseHtmlView
{
    public $row;

    public $spec;

    public $params;

    public function display($tpl = null)
    {
        $app = Factory::getApplication();

        $id = $app->getInput()->getInt('id');

        if (!$id) {
            $id = (int) $app->getParams()->get('aquarium_id', 0);
        }

        try {
            $item = $this->getModel()->getItem($id);
        } catch (\Exception $e) {
            if ($e->getCode() === 403 && $app->getIdentity()->guest) {
                $app->enqueueMessage(Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'), 'notice');
                $app->redirect(Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false));
            }

            throw new \Exception(Text::_($e->getCode() === 403 ? 'JERROR_ALERTNOAUTHOR' : 'COM_LATERALLINE_ERROR_NOT_FOUND_SITE'), $e->getCode() === 403 ? 403 : 404);
        }

        $this->row    = $item->row;
        $this->spec   = $item->spec;
        $this->params = $app->getParams();

        $this->getDocument()->setTitle((string) ($this->spec['title'] ?? $this->row->title));

        Text::script('COM_LATERALLINE_JS_LOADING');
        Text::script('COM_LATERALLINE_JS_ERROR');
        Text::script('COM_LATERALLINE_JS_RETRY');
        Text::script('COM_LATERALLINE_JS_NO_DATA');
        Text::script('COM_LATERALLINE_JS_TABLE_VIEW');
        Text::script('COM_LATERALLINE_JS_CHART_VIEW');
        Text::script('COM_LATERALLINE_JS_ALL');
        Text::script('COM_LATERALLINE_JS_CLEAR');
        Text::script('COM_LATERALLINE_JS_FEWER');
        Text::script('COM_LATERALLINE_JS_HIDDEN_NOTE');
        Text::script('COM_LATERALLINE_JS_TOTAL');
        Text::script('COM_LATERALLINE_JS_TABLE_LABEL');
        Text::script('COM_LATERALLINE_JS_TOTAL_ALL');
        Text::script('COM_LATERALLINE_JS_TOTAL_NOTE');
        Text::script('COM_LATERALLINE_JS_ROWS_OF');
        Text::script('COM_LATERALLINE_JS_PREV');
        Text::script('COM_LATERALLINE_JS_NEXT');
        Text::script('COM_LATERALLINE_JS_THEME');
        Text::script('COM_LATERALLINE_JS_THEME_AUTO');
        Text::script('COM_LATERALLINE_JS_THEME_LIGHT');
        Text::script('COM_LATERALLINE_JS_THEME_DARK');
        Text::script('COM_LATERALLINE_JS_FILTERS_APPLIED');
        Text::script('COM_LATERALLINE_JS_FILTERS_CLEARED');
        Text::script('COM_LATERALLINE_JS_OF_TARGET');
        Text::script('COM_LATERALLINE_JS_CHART_SUMMARY');
        Text::script('COM_LATERALLINE_JS_PIE_SUMMARY');
        Text::script('COM_LATERALLINE_JS_TRUNCATED');
        Text::script('COM_LATERALLINE_JS_OTHER');
        Text::script('COM_LATERALLINE_JS_SORT_BY');
        Text::script('COM_LATERALLINE_JS_MORE_VALUES');

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->useStyle('com_lateralline.css')->useScript('com_lateralline.app');

        parent::display($tpl);
    }
}
