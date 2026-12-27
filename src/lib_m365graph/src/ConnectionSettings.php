<?php

/**
 * @package     M365Graph
 * @subpackage  lib_m365graph
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace M365Graph;

use M365Graph\Exception\ConfigurationException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Immutable connection settings passed in by the caller.
 *
 * The library never reads configuration on its own: callers build this
 * value object from their own (validated) settings.
 *
 * @since  0.1.0
 */
final class ConnectionSettings
{
    /**
     * Regular expression for a GUID.
     *
     * @var    string
     * @since  0.1.0
     */
    public const GUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * Authenticate with a certificate (signed client assertion).
     *
     * @var    string
     * @since  0.2.0
     */
    public const AUTH_CERTIFICATE = 'certificate';

    /**
     * Authenticate with a client secret.
     *
     * @var    string
     * @since  0.2.0
     */
    public const AUTH_SECRET = 'secret';

    /**
     * Regular expression for a tenant domain such as contoso.onmicrosoft.com.
     *
     * @var    string
     * @since  0.1.0
     */
    public const DOMAIN_PATTERN = '/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i';

    /**
     * Constructor.
     *
     * @param   string  $tenantId         Directory (tenant) ID or verified domain.
     * @param   string  $clientId         Application (client) ID.
     * @param   string  $certificatePath  Absolute path of the public certificate (PEM or DER).
     * @param   string  $privateKeyPath   Absolute path of the PEM private key.
     * @param   string  $authMethod       AUTH_CERTIFICATE (default) or AUTH_SECRET.
     * @param   string  $clientSecret     Client secret value (AUTH_SECRET only). Kept in memory only.
     *
     * @since   0.1.0
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $clientId,
        public readonly string $certificatePath,
        public readonly string $privateKeyPath,
        public readonly string $authMethod = self::AUTH_CERTIFICATE,
        #[\SensitiveParameter]
        public readonly string $clientSecret = ''
    ) {
    }

    /**
     * Never show the client secret in dumps or debug output.
     *
     * @return  array<string, string>
     *
     * @since   0.2.0
     */
    public function __debugInfo(): array
    {
        return [
            'tenantId'        => $this->tenantId,
            'clientId'        => $this->clientId,
            'certificatePath' => $this->certificatePath,
            'privateKeyPath'  => $this->privateKeyPath,
            'authMethod'      => $this->authMethod,
            'clientSecret'    => $this->clientSecret === '' ? '' : '***',
        ];
    }

    /**
     * Whether the app authenticates with a client secret instead of a certificate.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public function usesSecret(): bool
    {
        return $this->authMethod === self::AUTH_SECRET;
    }

    /**
     * Whether all settings are present.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public function isComplete(): bool
    {
        if ($this->tenantId === '' || $this->clientId === '') {
            return false;
        }

        return $this->usesSecret()
            ? $this->clientSecret !== ''
            : $this->certificatePath !== '' && $this->privateKeyPath !== '';
    }

    /**
     * Validate the settings.
     *
     * @param   string  $webRoot  Absolute web root (JPATH_ROOT); key files must be outside of it.
     *
     * @return  void
     *
     * @throws  ConfigurationException
     *
     * @since   0.1.0
     */
    public function validate(string $webRoot): void
    {
        if (!$this->isComplete()) {
            throw new ConfigurationException('Connection settings are incomplete.', 'incomplete');
        }

        if (!self::isValidTenantId($this->tenantId)) {
            throw new ConfigurationException('Tenant ID is invalid.', 'tenant');
        }

        if (!preg_match(self::GUID_PATTERN, $this->clientId)) {
            throw new ConfigurationException('Client ID is invalid.', 'client');
        }

        if ($this->usesSecret()) {
            if (!self::isValidSecret($this->clientSecret)) {
                throw new ConfigurationException('Client secret is invalid.', 'secret');
            }

            return;
        }

        if ($this->authMethod !== self::AUTH_CERTIFICATE) {
            throw new ConfigurationException('Unknown authentication method.', 'incomplete');
        }

        self::assertSafeFile($this->certificatePath, $webRoot);
        self::assertSafeFile($this->privateKeyPath, $webRoot);
    }

    /**
     * Whether a value can be a client secret: printable ASCII without spaces,
     * 8 to 512 characters, and not a GUID (the "Secret ID" is often pasted by mistake).
     *
     * @param   string  $secret  Value.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function isValidSecret(#[\SensitiveParameter] string $secret): bool
    {
        return (bool) preg_match('/^[\x21-\x7E]{8,512}$/', $secret) && !preg_match(self::GUID_PATTERN, $secret);
    }

    /**
     * Check a tenant identifier (GUID or verified domain).
     *
     * @param   string  $tenantId  The value.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public static function isValidTenantId(string $tenantId): bool
    {
        return (bool) preg_match(self::GUID_PATTERN, $tenantId) || (bool) preg_match(self::DOMAIN_PATTERN, $tenantId);
    }

    /**
     * Ensure a key/certificate file exists, is readable and is not inside the web root.
     *
     * @param   string  $path     The file path.
     * @param   string  $webRoot  The web root.
     *
     * @return  void
     *
     * @throws  ConfigurationException
     *
     * @since   0.1.0
     */
    public static function assertSafeFile(string $path, string $webRoot): void
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new ConfigurationException('File path is empty or invalid.', 'path_invalid');
        }

        $real = realpath($path);

        if ($real === false || !is_file($real)) {
            throw new ConfigurationException('File does not exist.', 'path_missing');
        }

        if (!is_readable($real)) {
            throw new ConfigurationException('File is not readable.', 'path_unreadable');
        }

        if (self::isInside($real, $webRoot)) {
            throw new ConfigurationException('File is inside the web root.', 'path_in_webroot');
        }
    }

    /**
     * Whether a resolved path lies inside a directory.
     *
     * @param   string  $realPath   Resolved file path.
     * @param   string  $directory  Directory.
     *
     * @return  boolean
     *
     * @since   0.1.0
     */
    public static function isInside(string $realPath, string $directory): bool
    {
        $root = realpath($directory);

        if ($root === false) {
            return false;
        }

        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $file = str_replace('\\', '/', $realPath);

        if (DIRECTORY_SEPARATOR === '\\') {
            $root = strtolower($root);
            $file = strtolower($file);
        }

        return str_starts_with($file, $root);
    }
}
