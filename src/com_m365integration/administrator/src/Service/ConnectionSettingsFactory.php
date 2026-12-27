<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Service;

use Joomla\Component\M365integration\Administrator\Helper\SecretCipher;
use Joomla\Registry\Registry;
use M365Graph\ConnectionSettings;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Builds the library's ConnectionSettings from the component options.
 *
 * @since  0.1.0
 */
final class ConnectionSettingsFactory
{
    /**
     * Create settings from the component parameters.
     *
     * The client secret is stored encrypted; it is decrypted here, into memory only.
     * A stored secret that cannot be decrypted (the site's secret changed) leaves the
     * settings incomplete, so the administrator is asked to enter it again.
     *
     * @param   Registry  $params      Component parameters.
     * @param   string    $siteSecret  The site's secret (configuration.php), needed for client secret authentication.
     *
     * @return  ConnectionSettings
     *
     * @since   0.1.0
     */
    public static function fromParams(Registry $params, #[\SensitiveParameter] string $siteSecret = ''): ConnectionSettings
    {
        $method = (string) $params->get('auth_method', ConnectionSettings::AUTH_CERTIFICATE) === ConnectionSettings::AUTH_SECRET
            ? ConnectionSettings::AUTH_SECRET
            : ConnectionSettings::AUTH_CERTIFICATE;
        $secret = '';

        if ($method === ConnectionSettings::AUTH_SECRET) {
            $secret = SecretCipher::decrypt((string) $params->get('client_secret', ''), $siteSecret) ?? '';
        }

        return new ConnectionSettings(
            trim((string) $params->get('tenant_id', '')),
            trim((string) $params->get('client_id', '')),
            trim((string) $params->get('certificate_path', '')),
            trim((string) $params->get('private_key_path', '')),
            $method,
            $secret
        );
    }
}
