<?php

/**
 * Lateral Line package installer.
 * Checks PHP and Joomla, checks that the child zips are the ones that were built, and on a first install
 * creates the data folder and the made-up sample Streams and Aquariums.
 *
 * @package    Lateral Line
 * @copyright  (C) Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Version;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface {
                private const MIN_PHP    = '8.2.0';
                private const MIN_JOOMLA = '5.0.0';

                /** @var array<string,string> child zip => SHA-256, stamped in by build.py */
                private array $expected = /*EXPECTED*/ [];

                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    $app = Factory::getApplication();

                    if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
                        $app->enqueueMessage('Lateral Line needs PHP ' . self::MIN_PHP . ' or newer. This server runs ' . PHP_VERSION . '.', 'error');

                        return false;
                    }

                    if (version_compare(JVERSION, self::MIN_JOOMLA, '<')) {
                        $app->enqueueMessage('Lateral Line needs Joomla 5 or newer.', 'error');

                        return false;
                    }

                    if ($type === 'uninstall') {
                        return true;
                    }

                    $dir = dirname((string) $adapter->getParent()->getPath('manifest')) . '/packages';

                    foreach ($this->expected as $zip => $hash) {
                        $path = $dir . '/' . $zip;

                        if (!is_file($path) || !hash_equals($hash, (string) hash_file('sha256', $path))) {
                            $app->enqueueMessage('The installer file ' . $zip . ' is damaged or incomplete. Download the package again.', 'error');

                            return false;
                        }
                    }

                    return true;
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    $app = Factory::getApplication();

                    if ($type === 'update') {
                        try {
                            $this->upgradeSamples();
                        } catch (\Throwable $e) {
                            $app->enqueueMessage('Lateral Line was updated, but the new sample data could not be added: ' . get_class($e) . ' ' . $e->getMessage() . ' (line ' . $e->getLine() . ')', 'warning');
                        }

                        return true;
                    }

                    if ($type !== 'install') {
                        return true;
                    }

                    try {
                        $this->samples();
                        $app->enqueueMessage('Lateral Line is installed with made-up sample data. Open Components, Lateral Line, then Streams and use Check folder.', 'message');
                    } catch (\Throwable $e) {
                        $app->enqueueMessage('Lateral Line is installed, but the sample data could not be added: ' . $e->getMessage(), 'warning');
                    }

                    return true;
                }

                private function samples(): void
                {
                    $db = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);

                    foreach (['#__lateralline_streams', '#__lateralline_aquariums'] as $t) {
                        $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($t));

                        if ((int) $db->loadResult() > 0) {
                            return; // never touch what someone already made
                        }
                    }

                    $src = JPATH_ROOT . '/media/com_lateralline/samples';
                    $dir = JPATH_ROOT . '/lateralline-data';

                    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                        throw new \RuntimeException('Could not create ' . $dir);
                    }

                    @file_put_contents($dir . '/.htaccess', "# Lateral Line data: never served directly\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n");
                    @file_put_contents($dir . '/index.html', '<!DOCTYPE html><title></title>');

                    $now  = Factory::getDate()->toSql();
                    $user = (int) (Factory::getApplication()->getIdentity()->id ?? 0);
                    $ids  = [];

                    // alias => [title, file, source, access, settings]
                    $streams = [
                        'hr_people' => ['People (HR sample)', 'hr_people.csv', 1, ['min_group' => 5, 'hidden' => ['name'], 'date_order' => 'mdy', 'fiscal_start' => 1]],
                        'budget'    => ['Budget (sample)', 'budget.csv', 3, ['min_group' => 0, 'fiscal_start' => 1]],
                        'actual'    => ['Actual spending (sample)', 'actual.csv', 3, ['min_group' => 0, 'fiscal_start' => 1]],
                        'locations' => ['Locations (JSON sample)', 'locations.json', 1, ['min_group' => 0]],
                        'campaign_summary' => ['Campaign summary (text sample)', 'campaign_summary.json', 1, ['min_group' => 0]],
                    ];

                    foreach ($streams as $alias => [$title, $file, $access, $cfg]) {
                        $ext  = pathinfo($file, PATHINFO_EXTENSION);
                        $name = 's' . bin2hex(random_bytes(6)) . '.' . $ext;

                        if (!@copy($src . '/' . $file, $dir . '/' . $name)) {
                            throw new \RuntimeException('Could not copy ' . $file);
                        }

                        $ids[$alias] = $this->insert($db, '#__lateralline_streams', [
                            'title' => $title, 'alias' => $alias, 'type' => 'file', 'file' => $name, 'original_name' => $file,
                            'file_size' => filesize($src . '/' . $file), 'settings' => json_encode($cfg), 'published' => 1,
                            'access' => $access, 'created' => $now, 'created_by' => $user, 'modified' => $now, 'modified_by' => $user,
                        ]);
                    }

                    $this->insert($db, '#__lateralline_streams', [
                        'title' => 'Budget against actual (sample)', 'alias' => 'budget_vs_actual', 'type' => 'linked', 'file' => '', 'original_name' => '',
                        'file_size' => 0,
                        'settings' => json_encode([
                            'left' => $ids['budget'], 'right' => $ids['actual'], 'prefix' => 'actual_', 'aggregate' => 1, 'mode' => 'left',
                            'min_group' => 0, 'fiscal_start' => 1,
                            'keys' => [['department', 'department'], ['month', 'month'], ['category', 'category']],
                        ]),
                        'published' => 1, 'access' => 3, 'created' => $now, 'created_by' => $user, 'modified' => $now, 'modified_by' => $user,
                    ]);

                    // Joomla's standard view levels: 1 Public, 2 Registered, 3 Special. Remap them to your own levels in each Aquarium.
                    $aq = [
                        ['workforce', 'Workforce overview (sample)', 'aquarium_workforce.json', 1],
                        ['team', 'Team dashboard (sample)', 'aquarium_team.json', 2],
                        ['management', 'Management detail (sample)', 'aquarium_management.json', 3],
                    ];

                    foreach ($aq as [$alias, $title, $file, $access]) {
                        $this->insert($db, '#__lateralline_aquariums', [
                            'title' => $title, 'alias' => $alias, 'description' => 'Made-up sample data from Lateral Line.',
                            'spec' => (string) file_get_contents($src . '/' . $file), 'published' => 1, 'access' => $access,
                            'created' => $now, 'created_by' => $user, 'modified' => $now, 'modified_by' => $user,
                        ]);
                    }
                }

                /**
                 * 0.2.0: the Hatchery and the Campaign Summary text. Adds the sample text Stream if the sample data is there
                 * and it is not, and gives the three sample Aquariums their Hatchery if (and only if) they have none.
                 * Anything else you changed is left alone.
                 */
                private function upgradeSamples(): void
                {
                    $db  = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
                    $src = JPATH_ROOT . '/media/com_lateralline/samples';
                    $dir = JPATH_ROOT . '/lateralline-data';
                    $q   = $db->getQuery(true);

                    $db->setQuery('SELECT ' . $db->quoteName('alias') . ' FROM ' . $db->quoteName('#__lateralline_streams'));
                    $have = $db->loadColumn() ?: [];

                    if (in_array('hr_people', $have, true) && !in_array('campaign_summary', $have, true) && is_dir($dir) && is_file($src . '/campaign_summary.json')) {
                        $name = 's' . bin2hex(random_bytes(6)) . '.json';

                        if (@copy($src . '/campaign_summary.json', $dir . '/' . $name)) {
                            $now  = Factory::getDate()->toSql();
                            $user = (int) (Factory::getApplication()->getIdentity()->id ?? 0);

                            $this->insert($db, '#__lateralline_streams', [
                                'title' => 'Campaign summary (text sample)', 'alias' => 'campaign_summary', 'type' => 'file', 'file' => $name,
                                'original_name' => 'campaign_summary.json', 'file_size' => filesize($src . '/campaign_summary.json'),
                                'settings' => json_encode(['min_group' => 0]), 'published' => 1, 'access' => 1,
                                'created' => $now, 'created_by' => $user, 'modified' => $now, 'modified_by' => $user,
                            ]);
                            $have[] = 'campaign_summary';
                        }
                    }

                    if (!in_array('campaign_summary', $have, true)) {
                        return; // no sample text Stream, so the sample Hatchery would point at nothing
                    }

                    foreach (['workforce', 'team', 'management'] as $alias) {
                        $db->setQuery(
                            $db->getQuery(true)->select(['id', 'spec'])->from($db->quoteName('#__lateralline_aquariums'))
                                ->where($db->quoteName('alias') . ' = :a')->bind(':a', $alias)
                        );
                        $row  = $db->loadObject();
                        $spec = $row ? json_decode((string) $row->spec, true) : null;
                        $new  = is_file($src . '/aquarium_' . $alias . '.json') ? json_decode((string) file_get_contents($src . '/aquarium_' . $alias . '.json'), true) : null;

                        if (!is_array($spec) || !is_array($new) || isset($spec['hatchery']) || empty($new['hatchery'])) {
                            continue;
                        }

                        $spec['hatchery'] = $new['hatchery'];
                        $upd = (object) ['id' => $row->id, 'spec' => json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
                        $db->updateObject('#__lateralline_aquariums', $upd, 'id');
                    }
                }

                private function insert($db, string $table, array $row): int
                {
                    $o = (object) $row;
                    $db->insertObject($table, $o);

                    return (int) $db->insertid();
                }
            }
        );
    }
};
