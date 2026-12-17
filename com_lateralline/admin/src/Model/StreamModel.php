<?php

/**
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Model;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\DataFolder;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Linker;
use ChaoticFishDesign\Component\LateralLine\Administrator\Data\Reader;
use ChaoticFishDesign\Component\LateralLine\Administrator\Service\Streams;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

class StreamModel extends AdminModel
{
    public $typeAlias = 'com_lateralline.stream';

    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_lateralline.stream', 'stream', ['control' => 'jform', 'load_data' => $loadData]);

        return $form ?: false;
    }

    protected function loadFormData()
    {
        $app  = Factory::getApplication();
        $data = $app->getUserState('com_lateralline.edit.stream.data', []);

        if (!empty($data)) {
            return $data;
        }

        $item = $this->getItem();

        if (empty($item->id)) {
            $item->type     = $app->getUserState('com_lateralline.new.stream.type', 'file') === 'linked' ? 'linked' : 'file';
            $item->settings = ['min_group' => (int) ComponentHelper::getParams('com_lateralline')->get('default_min_group', 5)];
        } else {
            $s              = json_decode((string) $item->settings, true);
            $item->settings = is_array($s) ? $s : [];
        }

        return $item;
    }

    protected function canDelete($record)
    {
        return Factory::getApplication()->getIdentity()->authorise('lateralline.upload', 'com_lateralline');
    }

    protected function canEditState($record)
    {
        return Factory::getApplication()->getIdentity()->authorise('core.edit.state', 'com_lateralline');
    }

    /** Streams cannot be deleted while a linked Stream or an Aquarium uses them. */
    public function delete(&$pks)
    {
        $db    = $this->getDatabase();
        $files = [];

        foreach ((array) $pks as $pk) {
            $svc = new Streams($db);
            $row = $svc->row((int) $pk);

            if (!$row) {
                continue;
            }

            $users = $this->usedBy($row);

            if ($users) {
                $this->setError(Text::sprintf('COM_LATERALLINE_ERROR_STREAM_IN_USE', $row->title, implode(', ', $users)));

                return false;
            }

            if ($row->file !== '') {
                $files[] = $row->file;
            }
        }

        if (!parent::delete($pks)) {
            return false;
        }

        foreach ($files as $f) {
            try {
                @unlink(DataFolder::resolve(Streams::folder(), $f));
            } catch (\InvalidArgumentException $e) {
                // already gone
            }
        }

        return true;
    }

    /** @return list<string> titles of the linked Streams and Aquariums that point at this Stream */
    private function usedBy(object $row): array
    {
        $db   = $this->getDatabase();
        $out  = [];
        $rows = $db->setQuery($db->getQuery(true)->select('id, title, settings')->from($db->quoteName('#__lateralline_streams'))->where($db->quoteName('type') . ' = ' . $db->quote('linked')))->loadObjectList();

        foreach ($rows as $r) {
            $s = json_decode((string) $r->settings, true) ?: [];

            if ((int) ($s['left'] ?? 0) === (int) $row->id || (int) ($s['right'] ?? 0) === (int) $row->id) {
                $out[] = $r->title;
            }
        }

        $aq = $db->setQuery($db->getQuery(true)->select('title, spec')->from($db->quoteName('#__lateralline_aquariums')))->loadObjectList();

        foreach ($aq as $a) {
            $spec = json_decode((string) $a->spec, true) ?: [];

            foreach ((array) ($spec['fish'] ?? []) as $f) {
                if (($f['stream'] ?? null) === $row->alias) {
                    $out[] = $a->title;
                    break;
                }
            }
        }

        return $out;
    }

    public function save($data)
    {
        $app    = Factory::getApplication();
        $user   = $app->getIdentity();
        $params = ComponentHelper::getParams('com_lateralline');
        $raw    = $app->getInput()->post->get('jform', [], 'array');
        $files  = $app->getInput()->files->get('jform', [], 'array');
        $id     = (int) ($data['id'] ?? 0);
        $type   = ($data['type'] ?? 'file') === 'linked' ? 'linked' : 'file';

        if (!$user->authorise('lateralline.upload', 'com_lateralline')) {
            $this->setError(Text::_('COM_LATERALLINE_ERROR_NO_UPLOAD_RIGHT'));

            return false;
        }

        $old = null;

        if ($id) {
            $old = (new Streams($this->getDatabase()))->row($id);

            if (!$old) {
                $this->setError(Text::_('COM_LATERALLINE_ERROR_NOT_FOUND'));

                return false;
            }

            $type = $old->type;
        }

        $s        = (array) ($data['settings'] ?? []);
        $settings = $old ? $old->cfg : [];

        $settings['min_group']    = max(0, min(50, (int) ($s['min_group'] ?? $params->get('default_min_group', 5))));
        $settings['date_order']   = ($s['date_order'] ?? 'mdy') === 'dmy' ? 'dmy' : 'mdy';
        $settings['fiscal_start'] = max(1, min(12, (int) ($s['fiscal_start'] ?? 1)));

        $data['type']     = $type;
        $data['file']     = $old ? $old->file : '';
        $newFile          = '';

        // what the admin set in the columns table: a type per column, and which to hide from every fish
        $types  = [];
        $hidden = [];

        foreach ((array) ($raw['cols'] ?? []) as $c) {
            $name = is_array($c) ? (string) ($c['name'] ?? '') : '';

            if ($name === '' || mb_strlen($name) > 200) {
                continue;
            }

            if (in_array($c['type'] ?? '', Reader::TYPES, true)) {
                $types[$name] = $c['type'];
            }

            if (!empty($c['hide'])) {
                $hidden[] = $name;
            }
        }

        if ($type === 'file') {
            $up = $files['upload'] ?? null;

            if (is_array($up) && ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newFile = $this->takeUpload($up, (int) $params->get('max_upload_mb', 10));

                if ($newFile === null) {
                    return false;
                }

                $data['file']          = $newFile;
                $data['original_name'] = mb_substr(preg_replace('/[\x00-\x1f\x7f]/', '', basename(str_replace('\\', '/', (string) $up['name']))), 0, 255);
                $data['file_size']     = (int) filesize(DataFolder::resolve(Streams::folder(), $newFile));
            } elseif (!$old) {
                $this->setError(Text::_('COM_LATERALLINE_ERROR_CHOOSE_FILE'));

                return false;
            }

            $settings['column_types'] = $types;
            $settings['hidden']       = $hidden;

            // read the file now: a file that cannot be read is refused before anything is saved
            try {
                $path = DataFolder::resolve(Streams::folder(), (string) $data['file']);
                $t    = Reader::load($path, str_ends_with((string) $data['file'], '.json') ? 'json' : 'csv', $settings);
            } catch (\InvalidArgumentException $e) {
                $this->discard($newFile);
                $this->setError(Text::sprintf('COM_LATERALLINE_ERROR_UNREADABLE', $e->getMessage()));

                return false;
            }

            if (!$t['columns'] || !$t['rows']) {
                $this->discard($newFile);
                $this->setError(Text::_('COM_LATERALLINE_ERROR_EMPTY'));

                return false;
            }

            $settings['column_types'] = array_intersect_key($settings['column_types'], $t['columns']);
            $settings['hidden']       = array_values(array_intersect($settings['hidden'], array_keys($t['columns'])));
        } else {
            $settings['left']      = (int) ($s['left'] ?? 0);
            $settings['right']     = (int) ($s['right'] ?? 0);
            $settings['prefix']    = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($s['prefix'] ?? 'actual_'));
            $settings['aggregate'] = !isset($s['aggregate']) || (bool) (int) $s['aggregate'];
            $settings['mode']      = ($s['mode'] ?? 'left') === 'full' ? 'full' : 'left';
            $settings['hidden']    = $hidden;
            $settings['keys']      = [];

            foreach ((array) ($raw['keys'] ?? []) as $k) {
                $l = is_array($k) ? trim((string) ($k['left'] ?? '')) : '';
                $r = is_array($k) ? trim((string) ($k['right'] ?? '')) : '';

                if ($l !== '' && $r !== '') {
                    $settings['keys'][] = [$l, $r];
                }
            }

            $probe = (object) ['id' => -1, 'type' => 'linked', 'access' => 1, 'published' => 1, 'file' => '', 'cfg' => $settings];

            try {
                if ($settings['left'] === $settings['right']) {
                    throw new \InvalidArgumentException(Text::_('COM_LATERALLINE_ERROR_SAME_STREAM'));
                }

                (new Streams($this->getDatabase()))->table($probe);
            } catch (\InvalidArgumentException $e) {
                $this->setError(Text::sprintf('COM_LATERALLINE_ERROR_LINK', $e->getMessage()));

                return false;
            }
        }

        $data['settings'] = json_encode($settings, JSON_UNESCAPED_UNICODE);

        if (!parent::save($data)) {
            $this->discard($newFile);

            return false;
        }

        if ($newFile !== '' && $old && $old->file !== '' && $old->file !== $newFile) {
            $this->discard($old->file);
        }

        return true;
    }

    /** Check an uploaded file and move it into the data folder under a name we make up. Null on failure. */
    private function takeUpload(array $up, int $maxMb): ?string
    {
        $err = (int) ($up['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($err !== UPLOAD_ERR_OK) {
            $this->setError(Text::sprintf('COM_LATERALLINE_ERROR_UPLOAD', $err));

            return null;
        }

        $ext = strtolower(pathinfo((string) $up['name'], PATHINFO_EXTENSION));

        if (!in_array($ext, ['csv', 'json'], true)) {
            $this->setError(Text::_('COM_LATERALLINE_ERROR_EXTENSION'));

            return null;
        }

        $limit = min(max(1, $maxMb) * 1048576, Reader::MAX_BYTES);

        if ((int) $up['size'] > $limit || !is_uploaded_file((string) $up['tmp_name'])) {
            $this->setError(Text::sprintf('COM_LATERALLINE_ERROR_TOO_BIG', $limit / 1048576));

            return null;
        }

        $dir = Streams::folder();

        if (DataFolder::ensure($dir)) {
            $this->setError(Text::_('COM_LATERALLINE_ERROR_FOLDER'));

            return null;
        }

        $name = DataFolder::newName($ext);

        if (!move_uploaded_file((string) $up['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
            $this->setError(Text::_('COM_LATERALLINE_ERROR_FOLDER'));

            return null;
        }

        @chmod($dir . DIRECTORY_SEPARATOR . $name, 0644);

        return $name;
    }

    private function discard(string $stored): void
    {
        if ($stored === '') {
            return;
        }

        try {
            @unlink(DataFolder::resolve(Streams::folder(), $stored));
        } catch (\InvalidArgumentException $e) {
            // nothing to remove
        }
    }

    /**
     * What an admin sees under a saved Stream: columns with their types, the first rows, and for a link,
     * how well the two files match.
     *
     * @return array<string,mixed>
     */
    public function preview(int $id): array
    {
        $svc = new Streams($this->getDatabase());
        $row = $svc->row($id);

        if (!$row) {
            return ['error' => Text::_('COM_LATERALLINE_ERROR_NOT_FOUND')];
        }

        try {
            if ($row->type === 'linked') {
                $raw      = clone $row;
                $raw->id  = -$id;
                $raw->cfg = array_merge($row->cfg, ['hidden' => []]);
                $table    = $svc->table($raw);
                $report   = $svc->report($raw);
            } else {
                $path   = DataFolder::resolve(Streams::folder(), (string) $row->file);
                $table  = Reader::load($path, str_ends_with((string) $row->file, '.json') ? 'json' : 'csv', $row->cfg);
                $report = null;
            }
        } catch (\InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }

        return [
            'columns'   => $table['columns'],
            'bad'       => $table['bad'],
            'rows'      => array_slice($table['rows'], 0, 10),
            'total'     => count($table['rows']),
            'truncated' => !empty($table['truncated']),
            'hidden'    => (array) ($row->cfg['hidden'] ?? []),
            'forced'    => (array) ($row->cfg['column_types'] ?? []),
            'report'    => $report,
        ];
    }
}
