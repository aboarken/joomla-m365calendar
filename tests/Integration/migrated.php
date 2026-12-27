<?php

/**
 * Integration test, step "after the migration": pkg_m365integration was
 * installed on a site that ran pkg_m365calendar with data (seed_legacy.php).
 * Checks that everything was taken over and that the old extension is gone.
 *
 * Usage: php migrated.php /path/to/joomla
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects
const _JEXEC = 1;

if (PHP_SAPI !== 'cli' || empty($argv[1]) || !is_file($argv[1] . '/includes/framework.php')) {
    fwrite(STDERR, "Usage: php SCRIPT /path/to/joomla\n");
    exit(2);
}

define('JPATH_BASE', realpath($argv[1]));

$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\Console\Application::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();

/** @var DatabaseInterface $db */
$db = $container->get(DatabaseInterface::class);

$legacy = json_decode((string) file_get_contents(dirname(JPATH_BASE) . '/legacy.json'), true);

$check = static function (bool $ok, string $what): void {
    if (!$ok) {
        fwrite(STDERR, "FAILED: $what\n");
        exit(1);
    }

    echo "  ok  $what\n";
};
$scalar = static fn (string $sql) => $db->setQuery($sql)->loadResult();
$q      = $db->quoteName(...);
$count  = static fn (string $table, string $where = '1 = 1'): int => (int) $scalar('SELECT COUNT(*) FROM ' . $q($table) . ' WHERE ' . $where);

echo "Migration from pkg_m365calendar\n";

// The old extension is gone, the shared library stayed.
$check(
    $count('#__extensions', $q('element') . ' IN (' . implode(', ', array_map($db->quote(...), ['com_m365calendar', 'pkg_m365calendar', 'm365calendarsync'])) . ')') === 0,
    'old package, component and plugin are no longer installed'
);
$packageId = (int) $scalar('SELECT ' . $q('extension_id') . ' FROM ' . $q('#__extensions') . ' WHERE ' . $q('element') . ' = ' . $db->quote('pkg_m365integration'));
$check($packageId > 0, 'new package is installed');
$check(
    $count('#__extensions', $q('element') . ' = ' . $db->quote('m365graph') . ' AND ' . $q('package_id') . ' = ' . $packageId) === 1,
    'library is installed once and belongs to the new package'
);
$check(is_file(JPATH_LIBRARIES . '/m365graph/src/Client.php'), 'library files are still there');

foreach (
    [
        'administrator/components/com_m365calendar', 'components/com_m365calendar', 'media/com_m365calendar', 'plugins/task/m365calendarsync',
        'administrator/manifests/packages/pkg_m365calendar.xml', 'administrator/manifests/packages/m365calendar',
        'administrator/language/en-GB/pkg_m365calendar.sys.ini',
    ] as $path
) {
    $check(!file_exists(JPATH_BASE . '/' . $path), "$path is removed");
}

$tables = array_map('strtolower', $db->getTableList());
$check(array_filter($tables, static fn (string $t): bool => str_contains($t, 'm365calendar_')) === [], 'old tables are removed');
$check($count('#__update_sites', $q('location') . ' LIKE ' . $db->quote('%pkg_m365calendar.xml')) === 0, 'old update site is removed');
$check($count('#__assets', $q('name') . ' = ' . $db->quote('com_m365calendar')) === 0, 'old permissions record is removed');

// Data.
$calendar = $db->setQuery('SELECT * FROM ' . $q('#__m365integration_calendars') . ' WHERE ' . $q('id') . ' = ' . (int) $legacy['calendar'])->loadObject();
$check($calendar && $calendar->title === 'Legacy calendar' && $calendar->color === '#123456', 'calendar taken over with its ID');
$event = $db->setQuery('SELECT * FROM ' . $q('#__m365integration_events') . ' WHERE ' . $q('id') . ' = ' . (int) $legacy['event'])->loadObject();
$check($event && $event->subject === 'Legacy event' && (int) $event->calendar_id === (int) $legacy['calendar'], 'event taken over with its ID');
$check($count('#__m365integration_event_categories', $q('event_id') . ' = ' . (int) $legacy['event'] . ' AND ' . $q('category') . ' = ' . $db->quote('Legacy')) === 1, 'event category taken over');
$check($count('#__m365integration_sync', $q('calendar_id') . ' = ' . (int) $legacy['calendar'] . ' AND ' . $q('message') . ' = ' . $db->quote('legacy sync')) === 1, 'sync state taken over');
$check($count('#__m365integration_sync', $q('calendar_id') . ' = 0') === 1, 'exactly one lock row');
$check($count('#__m365integration_feed_tokens', $q('user_id') . ' = 424242 AND ' . $q('token_hash') . ' = ' . $db->quote(hash('sha256', 'legacy-token'))) === 1, 'personal feed link taken over');

// New rows get fresh IDs (PostgreSQL sequences were moved on).
$now = gmdate('Y-m-d H:i:s');
$row = (object) ['title' => 'After migration', 'created' => $now, 'modified' => $now, 'published' => 0];
$db->insertObject('#__m365integration_calendars', $row);
$newId = (int) $db->insertid();
$check($newId > (int) $legacy['calendar'], 'a new calendar gets an ID after the migrated ones');
$db->setQuery('DELETE FROM ' . $q('#__m365integration_calendars') . ' WHERE ' . $q('id') . ' = ' . $newId)->execute();

// Options and the encrypted secret.
$params = json_decode((string) $scalar('SELECT ' . $q('params') . ' FROM ' . $q('#__extensions') . ' WHERE ' . $q('element') . ' = ' . $db->quote('com_m365integration')), true);
$check(($params['tenant_id'] ?? '') === '11111111-2222-3333-4444-555555555555' && (int) ($params['sync_days_back'] ?? 0) === 77, 'options taken over');

if ($legacy['secret']) {
    $plain = \Joomla\Component\M365integration\Administrator\Helper\SecretCipher::decrypt((string) $params['client_secret'], (string) $app->get('secret', ''));
    $check($plain === 'legacy-secret-value', 'encrypted client secret still decrypts');
}

// Permissions.
$rules = json_decode((string) $scalar('SELECT ' . $q('rules') . ' FROM ' . $q('#__assets') . ' WHERE ' . $q('name') . ' = ' . $db->quote('com_m365integration')), true);
$check(($rules['m365integration.sync']['6'] ?? 0) === 1 && ($rules['core.manage']['6'] ?? 0) === 1 && !isset($rules['m365calendar.sync']), 'permissions taken over, Sync under its new name');

// Menu item, scheduled task, plugin, action log.
$componentId = (int) $scalar('SELECT ' . $q('extension_id') . ' FROM ' . $q('#__extensions') . ' WHERE ' . $q('element') . ' = ' . $db->quote('com_m365integration'));
$menu        = $db->setQuery('SELECT * FROM ' . $q('#__menu') . ' WHERE ' . $q('id') . ' = ' . (int) $legacy['menu'])->loadObject();
$check(
    $menu && $menu->link === 'index.php?option=com_m365integration&view=calendar' && (int) $menu->component_id === $componentId
    && $menu->alias === 'legacy-events' && (int) $menu->published === 1 && str_contains((string) $menu->params, '"events_per_page":7'),
    'menu item points to the new component and kept its alias and settings'
);
$check($count('#__menu', $q('link') . ' LIKE ' . $db->quote('%com_m365calendar%')) === 0, 'no menu item points to the old component');
$check(
    $count('#__scheduler_tasks', $q('type') . ' = ' . $db->quote('m365integration.sync') . ' AND ' . $q('title') . ' = ' . $db->quote('Legacy sync task')) === 1
    && $count('#__scheduler_tasks', $q('type') . ' = ' . $db->quote('m365calendar.sync')) === 0,
    'scheduled task belongs to the new routine'
);
$check($count('#__extensions', $q('element') . ' = ' . $db->quote('m365integrationsync') . ' AND ' . $q('enabled') . ' = 1') === 1, 'new task plugin is enabled');
$log = json_decode((string) $scalar('SELECT ' . $q('params') . ' FROM ' . $q('#__extensions') . ' WHERE ' . $q('element') . ' = ' . $db->quote('com_actionlogs')), true);
$check(
    in_array('com_m365integration', (array) ($log['loggable_extensions'] ?? []), true) && !in_array('com_m365calendar', (array) ($log['loggable_extensions'] ?? []), true),
    'User Actions Log lists the new component only'
);
$check($count('#__action_logs_extensions', $q('extension') . ' = ' . $db->quote('com_m365calendar')) === 0, 'old action log registration is removed');

// The smoke test that follows needs a site without calendars; the menu item and the task stay.
foreach (['event_categories', 'events', 'feed_tokens', 'calendars'] as $name) {
    $db->setQuery('DELETE FROM ' . $q('#__m365integration_' . $name))->execute();
}

$db->setQuery('DELETE FROM ' . $q('#__m365integration_sync') . ' WHERE ' . $q('calendar_id') . ' > 0')->execute();

// ... and options as after a fresh installation.
foreach (['tenant_id', 'client_id', 'client_secret', 'auth_method', 'sync_days_back'] as $key) {
    unset($params[$key]);
}

$db->setQuery(
    'UPDATE ' . $q('#__extensions') . ' SET ' . $q('params') . ' = ' . $db->quote(json_encode($params, JSON_FORCE_OBJECT))
    . ' WHERE ' . $q('element') . ' = ' . $db->quote('com_m365integration')
)->execute();
