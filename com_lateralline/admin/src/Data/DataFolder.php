<?php

/**
 * Lateral Line: DataFolder. Safe file names and the protected folder the data files live in.
 * Joomla-free so the unit tests can run it.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Component\LateralLine\Administrator\Data;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

final class DataFolder
{
    public const NAME = '/^[a-z0-9][a-z0-9._-]{0,80}\.(csv|json)$/';

    private const HTACCESS = "# Lateral Line: data files are never served directly.\nOptions -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n";

    /** A name Lateral Line generated itself (never the uploaded name). */
    public static function newName(string $ext): string
    {
        return 's' . bin2hex(random_bytes(6)) . '.' . ($ext === 'json' ? 'json' : 'csv');
    }

    /**
     * Full path of a stored file, only if it is a plain file directly inside $dir.
     *
     * @throws \InvalidArgumentException
     */
    public static function resolve(string $dir, string $stored): string
    {
        if (!preg_match(self::NAME, $stored)) {
            throw new \InvalidArgumentException('Bad stream file name.');
        }

        $base = realpath($dir);
        $path = $base === false ? false : realpath($base . DIRECTORY_SEPARATOR . $stored);

        if ($path === false || strncmp($path, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0 || !is_file($path)) {
            throw new \InvalidArgumentException('Stream file not found.');
        }

        return $path;
    }

    /**
     * Make sure the folder exists and holds the deny rule and an empty index file.
     *
     * @return  list<string>  Problems found (empty when all is well).
     */
    public static function ensure(string $dir): array
    {
        $problems = [];

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['The folder could not be created.'];
        }

        if (!is_writable($dir)) {
            $problems[] = 'The folder is not writable by the web server.';
        }

        $ht = $dir . DIRECTORY_SEPARATOR . '.htaccess';

        if (!is_file($ht) && @file_put_contents($ht, self::HTACCESS) === false) {
            $problems[] = 'The .htaccess deny rule could not be written.';
        }

        $ix = $dir . DIRECTORY_SEPARATOR . 'index.html';

        if (!is_file($ix) && @file_put_contents($ix, '<!DOCTYPE html><title></title>') === false) {
            $problems[] = 'index.html could not be written.';
        }

        return $problems;
    }

    /** Is a (possibly relative) folder setting an absolute path? */
    public static function isAbsolute(string $p): bool
    {
        return $p !== '' && ($p[0] === '/' || $p[0] === '\\' || (bool) preg_match('/^[A-Za-z]:[\\\\\/]/', $p));
    }
}
