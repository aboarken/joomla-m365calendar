<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  pkg_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;
use Joomla\Database\ParameterType;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Install script of pkg_m365integration.
 *
 * @since  0.1.0
 */
return new class () implements ServiceProviderInterface {
    /**
     * Registers the install script.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   0.1.0
     */
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class ($container->get(AdministratorApplication::class), $container->get(DatabaseInterface::class)) implements InstallerScriptInterface {
                /**
                 * Minimum Joomla version.
                 *
                 * @var    string
                 * @since  0.1.0
                 */
                private const MIN_JOOMLA = '5.0.0';

                /**
                 * Minimum PHP version.
                 *
                 * @var    string
                 * @since  0.1.0
                 */
                private const MIN_PHP = '8.1.0';

                /**
                 * Tables of the extension under its former name, parents first.
                 *
                 * @var    string[]
                 * @since  0.3.0
                 */
                private const OLD_TABLES = [
                    '#__m365calendar_calendars',
                    '#__m365calendar_events',
                    '#__m365calendar_event_categories',
                    '#__m365calendar_sync',
                    '#__m365calendar_feed_tokens',
                ];

                /**
                 * Tables of the component.
                 *
                 * @var    string[]
                 * @since  0.1.0
                 */
                private const TABLES = [
                    '#__m365integration_event_categories',
                    '#__m365integration_events',
                    '#__m365integration_sync',
                    '#__m365integration_feed_tokens',
                    '#__m365integration_calendars',
                ];

                /**
                 * Package version found before an update ('' on install).
                 *
                 * @var    string
                 * @since  0.1.2
                 */
                private string $previousVersion = '';

                /**
                 * Constructor.
                 *
                 * @param   AdministratorApplication  $app  The application.
                 * @param   DatabaseInterface         $db   The database.
                 *
                 * @since   0.1.0
                 */
                public function __construct(private AdministratorApplication $app, private DatabaseInterface $db)
                {
                }

                /**
                 * Function called after the extension is installed.
                 *
                 * @param   InstallerAdapter  $adapter  The adapter calling this method.
                 *
                 * @return  boolean
                 *
                 * @since   0.1.0
                 */
                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Function called after the extension is updated.
                 *
                 * @param   InstallerAdapter  $adapter  The adapter calling this method.
                 *
                 * @return  boolean
                 *
                 * @since   0.1.0
                 */
                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                /**
                 * Remove all three extensions' data: tables, scheduled tasks, action log registration.
                 *
                 * The child extensions themselves are removed by the package installer.
                 *
                 * @param   InstallerAdapter  $adapter  The adapter calling this method.
                 *
                 * @return  boolean
                 *
                 * @since   0.1.0
                 */
                public function uninstall(InstallerAdapter $adapter): bool
                {
                    $db = $this->db;

                    foreach (self::TABLES as $table) {
                        try {
                            $db->dropTable($table, true);
                        } catch (\RuntimeException) {
                            // Continue with the other tables.
                        }
                    }

                    $cleanups = [
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__scheduler_tasks'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('m365integration.sync')),
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__action_logs_extensions'))
                            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_m365integration')),
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__action_log_config'))
                            ->where($db->quoteName('type_alias') . ' = ' . $db->quote('com_m365integration.calendar')),
                    ];

                    foreach ($cleanups as $query) {
                        try {
                            $db->setQuery($query)->execute();
                        } catch (\RuntimeException) {
                            // Table may not exist (e.g. scheduler not installed).
                        }
                    }

                    $this->setActionLogging(false);

                    $this->app->enqueueMessage(Text::_('PKG_M365INTEGRATION_UNINSTALLED'));

                    return true;
                }

                /**
                 * Check requirements before install/update.
                 *
                 * @param   string            $type     install, update, discover_install or uninstall.
                 * @param   InstallerAdapter  $adapter  The adapter calling this method.
                 *
                 * @return  boolean
                 *
                 * @since   0.1.0
                 */
                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type === 'uninstall') {
                        return true;
                    }

                    $this->previousVersion = $type === 'update' ? $this->installedVersion() : '';

                    if (version_compare(JVERSION, self::MIN_JOOMLA, '<')) {
                        $this->app->enqueueMessage(Text::sprintf('PKG_M365INTEGRATION_ERROR_JOOMLA', self::MIN_JOOMLA), 'error');

                        return false;
                    }

                    if (version_compare(PHP_VERSION, self::MIN_PHP, '<')) {
                        $this->app->enqueueMessage(Text::sprintf('PKG_M365INTEGRATION_ERROR_PHP', self::MIN_PHP), 'error');

                        return false;
                    }

                    if (!\extension_loaded('openssl')) {
                        $this->app->enqueueMessage(Text::_('PKG_M365INTEGRATION_ERROR_OPENSSL'), 'error');

                        return false;
                    }

                    return true;
                }

                /**
                 * Enable the task plugin after a fresh install.
                 *
                 * @param   string            $type     install, update or discover_install.
                 * @param   InstallerAdapter  $adapter  The adapter calling this method.
                 *
                 * @return  boolean
                 *
                 * @since   0.1.0
                 */
                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    if ($type !== 'install' && $type !== 'update' && $type !== 'discover_install') {
                        return true;
                    }

                    // The extension was called pkg_m365calendar up to 0.2.3: take its data over.
                    $migrated = $this->migrateFromM365calendar();

                    if ($migrated) {
                        // Joomla's updater installs the package on the "update" route, so this is done here for every route.
                        $this->setActionLogging(true);
                        $this->app->enqueueMessage(Text::_('PKG_M365INTEGRATION_MIGRATED'));

                        return true;
                    }

                    if ($type === 'update') {
                        // Versions before 0.1.2 did not switch action logging on at install.
                        if ($this->previousVersion !== '' && version_compare($this->previousVersion, '0.1.2', '<')) {
                            $this->setActionLogging(true);
                        }

                        return true;
                    }

                    $this->enablePlugin('m365integrationsync', true);
                    $this->setActionLogging(true);

                    $this->app->enqueueMessage(Text::_('PKG_M365INTEGRATION_POSTINSTALL'));

                    return true;
                }

                /**
                 * Enables or disables a task plugin of this package.
                 *
                 * @param   string  $element  Plugin element.
                 * @param   bool    $enabled  New state.
                 *
                 * @return  void
                 *
                 * @since   0.3.0
                 */
                private function enablePlugin(string $element, bool $enabled): void
                {
                    $db    = $this->db;
                    $query = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('enabled') . ' = ' . ($enabled ? 1 : 0))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote('task'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote($element));

                    $db->setQuery($query)->execute();
                }

                /**
                 * Row of an installed extension.
                 *
                 * @param   string  $type     Extension type.
                 * @param   string  $element  Element.
                 * @param   string  $folder   Plugin group ('' otherwise).
                 *
                 * @return  ?object  Null when it is not installed.
                 *
                 * @since   0.3.0
                 */
                private function extensionRow(string $type, string $element, string $folder = ''): ?object
                {
                    $db    = $this->db;
                    $query = $db->getQuery(true)
                        ->select($db->quoteName(['extension_id', 'params', 'enabled']))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = ' . $db->quote($type))
                        ->where($db->quoteName('element') . ' = ' . $db->quote($element))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote($folder));

                    return $db->setQuery($query)->loadObject() ?: null;
                }

                /**
                 * Takes over the data of the extension under its former name (pkg_m365calendar,
                 * up to 0.2.3) and removes that one: calendars, events, feed tokens, sync state,
                 * options (the encrypted client secret stays valid), permissions, menu items,
                 * scheduled tasks and the action log.
                 *
                 * The data is copied in one transaction; the old extension is only removed
                 * after everything was taken over. When the new tables already hold calendars,
                 * nothing is touched.
                 *
                 * @return  bool  True when data was migrated.
                 *
                 * @since   0.3.0
                 */
                private function migrateFromM365calendar(): bool
                {
                    $db = $this->db;

                    try {
                        $old = $this->extensionRow('component', 'com_m365calendar');
                        $new = $this->extensionRow('component', 'com_m365integration');

                        if ($old === null || $new === null) {
                            return false;
                        }

                        $tables = array_map($db->replacePrefix(...), self::OLD_TABLES);

                        if (array_diff($tables, $db->getTableList()) !== []) {
                            return false;
                        }

                        $query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__m365integration_calendars'));

                        if ((int) $db->setQuery($query)->loadResult() > 0) {
                            $this->app->enqueueMessage(Text::_('PKG_M365INTEGRATION_MIGRATION_SKIPPED'), 'warning');

                            return false;
                        }
                    } catch (\Throwable) {
                        return false;
                    }

                    $oldId = (int) $old->extension_id;
                    $newId = (int) $new->extension_id;

                    // 1. Everything that is stored in the database, in one transaction.
                    try {
                        $db->transactionStart();

                        foreach (array_reverse(self::OLD_TABLES) as $oldTable) {
                            $db->setQuery($db->getQuery(true)->delete($db->quoteName(self::newTable($oldTable))))->execute();
                        }

                        foreach (self::OLD_TABLES as $oldTable) {
                            $newTable = self::newTable($oldTable);
                            $columns  = array_values(array_intersect(
                                array_keys($db->getTableColumns($oldTable, false)),
                                array_keys($db->getTableColumns($newTable, false))
                            ));
                            $list     = implode(', ', array_map($db->quoteName(...), $columns));

                            $db->setQuery(
                                'INSERT INTO ' . $db->quoteName($newTable) . ' (' . $list . ') SELECT ' . $list . ' FROM ' . $db->quoteName($oldTable)
                            )->execute();
                        }

                        // Options, with the encrypted client secret (its key does not depend on the extension's name).
                        $params = (string) $old->params;
                        $query  = $db->getQuery(true)
                            ->update($db->quoteName('#__extensions'))
                            ->set($db->quoteName('params') . ' = :params')
                            ->where($db->quoteName('extension_id') . ' = :id')
                            ->bind(':params', $params)
                            ->bind(':id', $newId, ParameterType::INTEGER);
                        $db->setQuery($query)->execute();

                        // Permissions; the "Sync" action has a new name.
                        $query = $db->getQuery(true)
                            ->select($db->quoteName('rules'))
                            ->from($db->quoteName('#__assets'))
                            ->where($db->quoteName('name') . ' = ' . $db->quote('com_m365calendar'));
                        $rules = json_decode((string) $db->setQuery($query)->loadResult(), true);

                        if (\is_array($rules) && $rules !== []) {
                            if (\array_key_exists('m365calendar.sync', $rules)) {
                                $rules['m365integration.sync'] = $rules['m365calendar.sync'];
                                unset($rules['m365calendar.sync']);
                            }

                            $json  = json_encode($rules, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
                            $query = $db->getQuery(true)
                                ->update($db->quoteName('#__assets'))
                                ->set($db->quoteName('rules') . ' = :rules')
                                ->where($db->quoteName('name') . ' = ' . $db->quote('com_m365integration'))
                                ->bind(':rules', $json);
                            $db->setQuery($query)->execute();
                        }

                        // Site menu items keep their ID, alias and settings, so the pages keep their addresses.
                        $query = $db->getQuery(true)
                            ->select($db->quoteName(['id', 'link']))
                            ->from($db->quoteName('#__menu'))
                            ->where($db->quoteName('client_id') . ' = 0')
                            ->where($db->quoteName('component_id') . ' = :old')
                            ->bind(':old', $oldId, ParameterType::INTEGER);

                        foreach ($db->setQuery($query)->loadObjectList() as $item) {
                            $itemId = (int) $item->id;
                            $link   = str_replace('option=com_m365calendar', 'option=com_m365integration', (string) $item->link);
                            $query  = $db->getQuery(true)
                                ->update($db->quoteName('#__menu'))
                                ->set($db->quoteName('link') . ' = :link')
                                ->set($db->quoteName('component_id') . ' = :new')
                                ->where($db->quoteName('id') . ' = :id')
                                ->bind(':link', $link)
                                ->bind(':new', $newId, ParameterType::INTEGER)
                                ->bind(':id', $itemId, ParameterType::INTEGER);
                            $db->setQuery($query)->execute();
                        }

                        // Scheduled tasks now belong to the routine of the new plugin.
                        $query = $db->getQuery(true)
                            ->update($db->quoteName('#__scheduler_tasks'))
                            ->set($db->quoteName('type') . ' = ' . $db->quote('m365integration.sync'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('m365calendar.sync'));
                        $db->setQuery($query)->execute();

                        $db->transactionCommit();
                    } catch (\Throwable $e) {
                        try {
                            $db->transactionRollback();
                        } catch (\Throwable) {
                            // Nothing more to undo.
                        }

                        $this->app->enqueueMessage(Text::sprintf('PKG_M365INTEGRATION_MIGRATION_FAILED', $e->getMessage()), 'error');

                        return false;
                    }

                    // 2. Smaller things; a failure here loses no data.
                    try {
                        if ($db->getServerType() === 'postgresql') {
                            foreach (['#__m365integration_calendars', '#__m365integration_events', '#__m365integration_feed_tokens'] as $table) {
                                $name = $db->replacePrefix($table);
                                $db->setQuery(
                                    'SELECT setval(pg_get_serial_sequence(' . $db->quote($name) . ", 'id'), COALESCE(MAX(" . $db->quoteName('id')
                                    . '), 1)) FROM ' . $db->quoteName($table)
                                )->execute();
                            }
                        }

                        $plugin = $this->extensionRow('plugin', 'm365calendarsync', 'task');
                        $this->enablePlugin('m365integrationsync', $plugin === null || (int) $plugin->enabled === 1);

                        // History in the User Actions Log.
                        $query = $db->getQuery(true)
                            ->update($db->quoteName('#__action_logs'))
                            ->set($db->quoteName('extension') . ' = ' . $db->quote('com_m365integration'))
                            ->set(
                                $db->quoteName('message_language_key') . ' = REPLACE(' . $db->quoteName('message_language_key')
                                . ', ' . $db->quote('COM_M365CALENDAR_') . ', ' . $db->quote('COM_M365INTEGRATION_') . ')'
                            )
                            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_m365calendar'));
                        $db->setQuery($query)->execute();
                    } catch (\Throwable) {
                        // Not essential.
                    }

                    $this->setActionLogging(false, 'com_m365calendar');

                    // 3. Remove the old extension. Its library is the one of this package, so the old
                    //    package is not uninstalled as a whole (that would remove the library and run
                    //    the old uninstall script); its parts are removed one by one.
                    // The PostgreSQL driver turns bound integers into strings.
                    $this->removeM365calendar((int) $oldId);

                    return true;
                }

                /**
                 * Removes the extension under its former name after its data was taken over.
                 *
                 * @param   int  $componentId  Extension ID of com_m365calendar.
                 *
                 * @return  void
                 *
                 * @since   0.3.0
                 */
                private function removeM365calendar(int $componentId): void
                {
                    $db  = $this->db;
                    $ids = [$componentId];

                    $plugin = $this->extensionRow('plugin', 'm365calendarsync', 'task');

                    if ($plugin !== null) {
                        $ids[] = (int) $plugin->extension_id;
                    }

                    try {
                        // Parts of a package cannot be uninstalled on their own.
                        $query = $db->getQuery(true)
                            ->update($db->quoteName('#__extensions'))
                            ->set($db->quoteName('package_id') . ' = 0')
                            ->whereIn($db->quoteName('extension_id'), $ids);
                        $db->setQuery($query)->execute();

                        $installer = new Installer();
                        $installer->setDatabase($db);
                        $installer->uninstall('component', $componentId);

                        if ($plugin !== null) {
                            $installer = new Installer();
                            $installer->setDatabase($db);
                            $installer->uninstall('plugin', (int) $plugin->extension_id);
                        }

                        $package = $this->extensionRow('package', 'pkg_m365calendar');

                        if ($package !== null) {
                            $packageId = (int) $package->extension_id;

                            $query = $db->getQuery(true)
                                ->select($db->quoteName('update_site_id'))
                                ->from($db->quoteName('#__update_sites_extensions'))
                                ->where($db->quoteName('extension_id') . ' = :id')
                                ->bind(':id', $packageId, ParameterType::INTEGER);
                            $sites = array_map('intval', $db->setQuery($query)->loadColumn());

                            foreach (['#__update_sites_extensions', '#__updates', '#__extensions'] as $table) {
                                $query = $db->getQuery(true)
                                    ->delete($db->quoteName($table))
                                    ->where($db->quoteName('extension_id') . ' = :id')
                                    ->bind(':id', $packageId, ParameterType::INTEGER);
                                $db->setQuery($query)->execute();
                            }

                            if ($sites !== []) {
                                $query = $db->getQuery(true)
                                    ->delete($db->quoteName('#__update_sites'))
                                    ->whereIn($db->quoteName('update_site_id'), $sites);
                                $db->setQuery($query)->execute();
                            }
                        }

                        foreach (
                            [
                                JPATH_ADMINISTRATOR . '/manifests/packages/pkg_m365calendar.xml',
                                JPATH_ADMINISTRATOR . '/language/en-GB/pkg_m365calendar.sys.ini',
                            ] as $file
                        ) {
                            if (is_file($file)) {
                                @unlink($file);
                            }
                        }

                        $folder = JPATH_ADMINISTRATOR . '/manifests/packages/m365calendar';

                        if (is_dir($folder)) {
                            Folder::delete($folder);
                        }
                    } catch (\Throwable $e) {
                        $this->app->enqueueMessage(Text::sprintf('PKG_M365INTEGRATION_MIGRATION_CLEANUP', $e->getMessage()), 'warning');
                    }
                }

                /**
                 * Name of the table that replaces a table of the former extension.
                 *
                 * @param   string  $oldTable  For example #__m365calendar_events.
                 *
                 * @return  string
                 *
                 * @since   0.3.0
                 */
                private static function newTable(string $oldTable): string
                {
                    return str_replace('#__m365calendar_', '#__m365integration_', $oldTable);
                }

                /**
                 * Version of the package that is installed right now (before an update).
                 *
                 * @return  string  Empty when unknown.
                 *
                 * @since   0.1.2
                 */
                private function installedVersion(): string
                {
                    try {
                        $db    = $this->db;
                        $query = $db->getQuery(true)
                            ->select($db->quoteName('manifest_cache'))
                            ->from($db->quoteName('#__extensions'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('package'))
                            ->where($db->quoteName('element') . ' = ' . $db->quote('pkg_m365integration'));

                        $cache = json_decode((string) $db->setQuery($query)->loadResult(), true);

                        return \is_array($cache) && \is_string($cache['version'] ?? null) ? $cache['version'] : '';
                    } catch (\Throwable) {
                        return '';
                    }
                }

                /**
                 * Add the component to (or remove it from) the extensions whose content
                 * changes the core "Action Log - Joomla" plugin records
                 * (Users > User Actions Log > Options > Events To Log).
                 *
                 * Done once at install so calendar create/edit/delete are logged out of
                 * the box; an administrator can untick it afterwards.
                 *
                 * @param   boolean  $enable     True to add, false to remove.
                 * @param   string   $extension  Component to add or remove.
                 *
                 * @return  void
                 *
                 * @since   0.1.2
                 */
                private function setActionLogging(bool $enable, string $extension = 'com_m365integration'): void
                {
                    try {
                        $db    = $this->db;
                        $query = $db->getQuery(true)
                            ->select($db->quoteName(['extension_id', 'params']))
                            ->from($db->quoteName('#__extensions'))
                            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                            ->where($db->quoteName('element') . ' = ' . $db->quote('com_actionlogs'));

                        $row = $db->setQuery($query)->loadObject();

                        if (!$row) {
                            return;
                        }

                        $params = json_decode((string) $row->params, true);
                        $params = \is_array($params) ? $params : [];
                        $list   = array_values(array_filter((array) ($params['loggable_extensions'] ?? []), '\is_string'));
                        $has    = \in_array($extension, $list, true);

                        if ($enable === $has) {
                            return;
                        }

                        $params['loggable_extensions'] = $enable
                            ? array_merge($list, [$extension])
                            : array_values(array_diff($list, [$extension]));

                        $json  = json_encode($params, JSON_THROW_ON_ERROR);
                        $id    = (int) $row->extension_id;
                        $query = $db->getQuery(true)
                            ->update($db->quoteName('#__extensions'))
                            ->set($db->quoteName('params') . ' = :params')
                            ->where($db->quoteName('extension_id') . ' = :id')
                            ->bind(':params', $json)
                            ->bind(':id', $id, ParameterType::INTEGER);

                        $db->setQuery($query)->execute();
                    } catch (\Throwable) {
                        // Action logging is optional; never fail the install for it.
                    }
                }
            }
        );
    }
};
