<?php

/**
 * Integration test, step "before the migration": fills a site that runs the
 * extension under its former name (pkg_m365calendar, up to 0.2.3) with data,
 * so that installing pkg_m365integration has something to take over.
 *
 * Usage: php seed_legacy.php /path/to/joomla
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

$now = gmdate('Y-m-d H:i:s');

// Only columns the installed (older) version has.
$insert = static function (string $table, array $row) use ($db): int {
    $row = (object) array_intersect_key($row, $db->getTableColumns($table, false));
    $db->insertObject($table, $row);

    return (int) $db->insertid();
};

$componentId = (int) $db->setQuery(
    'SELECT ' . $db->quoteName('extension_id') . ' FROM ' . $db->quoteName('#__extensions')
    . ' WHERE ' . $db->quoteName('element') . ' = ' . $db->quote('com_m365calendar')
)->loadResult();

if ($componentId === 0) {
    fwrite(STDERR, "com_m365calendar is not installed\n");
    exit(1);
}

$calendarId = $insert('#__m365calendar_calendars', [
    'title' => 'Legacy calendar', 'mailbox' => 'legacy@example.org', 'graph_calendar_id' => '', 'color' => '#123456', 'allow_feeds' => 1,
    'published' => 0, 'access' => 1, 'ordering' => 1, 'created' => $now, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0,
]);
$eventId = $insert('#__m365calendar_events', [
    'calendar_id' => $calendarId, 'graph_id' => 'legacy-graph-id', 'uid_hash' => hash('sha256', 'legacy'), 'subject' => 'Legacy event',
    'location' => 'Old hall', 'start_utc' => '2031-03-01 09:00:00', 'end_utc' => '2031-03-01 10:00:00', 'all_day' => 0, 'show_as' => 'busy',
    'categories' => 'Legacy', 'web_link' => '', 'synced_utc' => $now,
]);
$insert('#__m365calendar_event_categories', ['event_id' => $eventId, 'category' => 'Legacy']);
$insert('#__m365calendar_sync', ['calendar_id' => $calendarId, 'status' => 'ok', 'message' => 'legacy sync', 'last_success' => $now, 'event_count' => 1]);
$insert('#__m365calendar_feed_tokens', ['user_id' => 424242, 'token_hash' => hash('sha256', 'legacy-token'), 'created' => $now]);

// Options, with an encrypted client secret where the old version supports one (0.2.0+).
$params = json_decode((string) $db->setQuery(
    'SELECT ' . $db->quoteName('params') . ' FROM ' . $db->quoteName('#__extensions') . ' WHERE ' . $db->quoteName('extension_id') . ' = ' . $componentId
)->loadResult(), true) ?: [];
$params['tenant_id']      = '11111111-2222-3333-4444-555555555555';
$params['client_id']      = '66666666-7777-8888-9999-000000000000';
$params['sync_days_back'] = 77;
$cipher                   = '\Joomla\Component\M365calendar\Administrator\Helper\SecretCipher';
$hasSecret                = class_exists($cipher);

if ($hasSecret) {
    $params['auth_method']   = 'secret';
    $params['client_secret'] = $cipher::encrypt('legacy-secret-value', (string) $app->get('secret', ''));
}

$db->setQuery(
    'UPDATE ' . $db->quoteName('#__extensions') . ' SET ' . $db->quoteName('params') . ' = ' . $db->quote(json_encode($params))
    . ' WHERE ' . $db->quoteName('extension_id') . ' = ' . $componentId
)->execute();

// Permissions with the Sync action under its old name.
$db->setQuery(
    'UPDATE ' . $db->quoteName('#__assets') . ' SET ' . $db->quoteName('rules') . ' = ' . $db->quote('{"core.manage":{"6":1},"m365calendar.sync":{"6":1}}')
    . ' WHERE ' . $db->quoteName('name') . ' = ' . $db->quote('com_m365calendar')
)->execute();

// A Calendar menu item.
$menu = new \Joomla\CMS\Table\Menu($db);
$menu->setLocation(1, 'last-child');
$menu->bind([
    'menutype' => 'mainmenu', 'title' => 'Legacy events', 'alias' => 'legacy-events', 'link' => 'index.php?option=com_m365calendar&view=calendar',
    'type' => 'component', 'published' => 1, 'component_id' => $componentId, 'access' => 1, 'language' => '*', 'client_id' => 0,
    'params' => json_encode(['feed_mode' => 'public', 'events_per_page' => 7]),
]);

if (!$menu->check() || !$menu->store() || !$menu->rebuildPath($menu->id)) {
    fwrite(STDERR, "menu item could not be created\n");
    exit(1);
}

// A scheduled task of the old routine.
$task = (object) [
    'title' => 'Legacy sync task', 'type' => 'm365calendar.sync', 'execution_rules' => '{"rule-type":"interval-hours","interval-hours":"1"}',
    'cron_rules' => '{"type":"interval","exp":"PT1H"}', 'state' => 1, 'params' => '{}', 'note' => '', 'created' => $now, 'created_by' => 0,
    'priority' => 0, 'ordering' => 0, 'cli_exclusive' => 0, 'times_executed' => 0, 'times_failed' => 0, 'last_exit_code' => 0,
];
$insert('#__scheduler_tasks', (array) $task);

file_put_contents(
    dirname(JPATH_BASE) . '/legacy.json',
    json_encode(['calendar' => $calendarId, 'event' => $eventId, 'menu' => (int) $menu->id, 'secret' => $hasSecret])
);

echo "  ok  site with the old extension (com_m365calendar) filled with data\n";
