--
-- com_m365integration uninstall (MySQL / MariaDB): removes all data of the extension.
--

DROP TABLE IF EXISTS `#__m365integration_event_categories`;
DROP TABLE IF EXISTS `#__m365integration_events`;
DROP TABLE IF EXISTS `#__m365integration_sync`;
DROP TABLE IF EXISTS `#__m365integration_feed_tokens`;
DROP TABLE IF EXISTS `#__m365integration_calendars`;

DELETE FROM `#__action_logs_extensions` WHERE `extension` = 'com_m365integration';
DELETE FROM `#__action_log_config` WHERE `type_alias` = 'com_m365integration.calendar';
