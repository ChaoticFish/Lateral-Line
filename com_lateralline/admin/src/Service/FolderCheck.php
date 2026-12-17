<?php

/**
 * Lateral Line: FolderCheck. The "Check folder" button: is the data folder there, writable and closed to the web?
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Service;

use ChaoticFishDesign\Component\LateralLine\Administrator\Data\DataFolder;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class FolderCheck
{
    /**
     * @return list<array{0: string, 1: string}>  [level 'success'|'warning'|'error', text]
     */
    public static function run(): array
    {
        $out = [];
        $dir = Streams::folder();

        foreach (DataFolder::ensure($dir) as $p) {
            $out[] = ['error', Text::sprintf('COM_LATERALLINE_CHECK_PROBLEM', $p)];
        }

        $real = realpath($dir);

        if ($real === false) {
            $out[] = ['error', Text::_('COM_LATERALLINE_CHECK_MISSING')];

            return $out;
        }

        $out[] = ['success', Text::sprintf('COM_LATERALLINE_CHECK_FOLDER', $real)];

        if (is_writable($real)) {
            $out[] = ['success', Text::_('COM_LATERALLINE_CHECK_WRITABLE')];
        }

        $root = realpath(JPATH_ROOT);

        if ($root !== false && strncmp($real, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) === 0) {
            $out[] = self::webTest($real, $root);
        } else {
            $out[] = ['success', Text::_('COM_LATERALLINE_CHECK_OUTSIDE')];
        }

        $n    = 0;
        $size = 0;

        foreach (glob($real . '/s*.{csv,json}', GLOB_BRACE) ?: [] as $f) {
            $n++;
            $size += (int) filesize($f);
        }

        $out[] = ['success', Text::sprintf('COM_LATERALLINE_CHECK_FILES', $n, round($size / 1048576, 2))];

        $up   = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));
        $want = (int) ComponentHelper::getParams('com_lateralline')->get('max_upload_mb', 10) * 1048576;

        if (min($up, $post) < $want) {
            $out[] = ['warning', Text::sprintf('COM_LATERALLINE_CHECK_UPLOAD', ini_get('upload_max_filesize'), ini_get('post_max_size'), (int) ($want / 1048576))];
        }

        $mem = self::bytes((string) ini_get('memory_limit'));

        if ($mem > 0 && $mem < 134217728) {
            $out[] = ['warning', Text::sprintf('COM_LATERALLINE_CHECK_MEMORY', ini_get('memory_limit'))];
        }

        return $out;
    }

    /** Try to fetch a probe file over HTTP; if it can be fetched, the folder is not protected. */
    private static function webTest(string $real, string $root): array
    {
        $token = bin2hex(random_bytes(8));
        $name  = 'll-check-' . $token . '.txt';
        $file  = $real . DIRECTORY_SEPARATOR . $name;

        if (@file_put_contents($file, $token) === false) {
            return ['warning', Text::_('COM_LATERALLINE_CHECK_NOTEST')];
        }

        try {
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root) + 1));
            $url = Uri::root() . $rel . '/' . $name;
            $res = HttpFactory::getHttp()->get($url, [], 5);

            if ((int) $res->getStatusCode() === 200 && str_contains((string) $res->getBody(), $token)) {
                return ['error', Text::_('COM_LATERALLINE_CHECK_OPEN')];
            }

            return ['success', Text::sprintf('COM_LATERALLINE_CHECK_CLOSED', (int) $res->getStatusCode())];
        } catch (\Throwable $e) {
            // Joomla's HTTP client throws on a 403 or 404 on some transports: that also means "not served"
            if (preg_match('/\b(40[134])\b/', $e->getMessage(), $m)) {
                return ['success', Text::sprintf('COM_LATERALLINE_CHECK_CLOSED', (int) $m[1])];
            }

            return ['warning', Text::_('COM_LATERALLINE_CHECK_NOTEST')];
        } finally {
            @unlink($file);
        }
    }

    private static function bytes(string $v): int
    {
        $v = trim($v);

        if ($v === '' || $v === '-1') {
            return 0;
        }

        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g'     => $n * 1073741824,
            'm'     => $n * 1048576,
            'k'     => $n * 1024,
            default => $n,
        };
    }
}
