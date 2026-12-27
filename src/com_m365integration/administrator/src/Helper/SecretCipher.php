<?php

/**
 * @package     Joomla.Administrator
 * @subpackage  com_m365integration
 *
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Joomla\Component\M365integration\Administrator\Helper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Encrypts the client secret before it is stored in the component options.
 *
 * AES-256-GCM with a key derived from the site's secret (configuration.php),
 * so a copy of the database alone (a backup, an SQL injection in another
 * extension) does not reveal it. Whoever has the database AND
 * configuration.php can decrypt it; that is unavoidable for a value the
 * server must be able to use on its own.
 *
 * @since  0.2.0
 */
final class SecretCipher
{
    /**
     * Prefix of stored values (format version 1).
     *
     * @var    string
     * @since  0.2.0
     */
    public const PREFIX = 'enc1:';

    private const CIPHER = 'aes-256-gcm';

    private const IV_LENGTH = 12;

    private const TAG_LENGTH = 16;

    /**
     * Encrypt a value.
     *
     * @param   string  $plain       Value.
     * @param   string  $siteSecret  The site's secret.
     *
     * @return  string  PREFIX + base64(iv + tag + ciphertext).
     *
     * @throws  \RuntimeException
     *
     * @since   0.2.0
     */
    public static function encrypt(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] string $siteSecret): string
    {
        if ($siteSecret === '') {
            throw new \RuntimeException('The site has no secret to derive a key from.');
        }

        $iv     = random_bytes(self::IV_LENGTH);
        $tag    = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key($siteSecret), OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_LENGTH);

        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    /**
     * Decrypt a stored value.
     *
     * @param   string  $stored      Stored value.
     * @param   string  $siteSecret  The site's secret.
     *
     * @return  string|null  The value, or null when it cannot be decrypted (changed
     *                       site secret, damaged or foreign data).
     *
     * @since   0.2.0
     */
    public static function decrypt(string $stored, #[\SensitiveParameter] string $siteSecret): ?string
    {
        if ($siteSecret === '' || !self::isEncrypted($stored)) {
            return null;
        }

        $raw = base64_decode(substr($stored, \strlen(self::PREFIX)), true);

        if ($raw === false || \strlen($raw) <= self::IV_LENGTH + self::TAG_LENGTH) {
            return null;
        }

        $plain = openssl_decrypt(
            substr($raw, self::IV_LENGTH + self::TAG_LENGTH),
            self::CIPHER,
            self::key($siteSecret),
            OPENSSL_RAW_DATA,
            substr($raw, 0, self::IV_LENGTH),
            substr($raw, self::IV_LENGTH, self::TAG_LENGTH)
        );

        return $plain === false ? null : $plain;
    }

    /**
     * Whether a value has the stored (encrypted) format.
     *
     * @param   string  $value  Value.
     *
     * @return  boolean
     *
     * @since   0.2.0
     */
    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    /**
     * Derive the encryption key.
     *
     * @param   string  $siteSecret  The site's secret.
     *
     * @return  string  32 bytes.
     *
     * @since   0.2.0
     */
    private static function key(#[\SensitiveParameter] string $siteSecret): string
    {
        return hash_hkdf('sha256', $siteSecret, 32, 'com_m365calendar.client_secret.v1');
    }
}
