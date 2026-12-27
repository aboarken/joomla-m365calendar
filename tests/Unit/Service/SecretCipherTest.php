<?php

/**
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace M365Integration\Tests\Unit\Service;

use Joomla\Component\M365integration\Administrator\Helper\SecretCipher;
use Joomla\Component\M365integration\Administrator\Service\ConnectionSettingsFactory;
use Joomla\Registry\Registry;
use M365Graph\ConnectionSettings;
use PHPUnit\Framework\TestCase;

/**
 * Encryption of the stored client secret and how the settings are built from it.
 */
final class SecretCipherTest extends TestCase
{
    private const SITE = 'site-secret-from-configuration-php';

    private const SECRET = 'abc8Q~dEfGhIjKlMnOpQrStUvWxYz0123456789_';

    public function testRoundTrip(): void
    {
        $stored = SecretCipher::encrypt(self::SECRET, self::SITE);

        $this->assertStringStartsWith(SecretCipher::PREFIX, $stored);
        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->assertStringNotContainsString(self::SECRET, (string) base64_decode(substr($stored, 5), true));
        $this->assertSame(self::SECRET, SecretCipher::decrypt($stored, self::SITE));
    }

    public function testEveryEncryptionIsDifferent(): void
    {
        $this->assertNotSame(SecretCipher::encrypt(self::SECRET, self::SITE), SecretCipher::encrypt(self::SECRET, self::SITE));
    }

    public function testAnotherSiteSecretCannotDecrypt(): void
    {
        $this->assertNull(SecretCipher::decrypt(SecretCipher::encrypt(self::SECRET, self::SITE), 'another-site'));
    }

    public function testTamperedOrForeignDataIsRejected(): void
    {
        $stored = SecretCipher::encrypt(self::SECRET, self::SITE);
        $raw    = (string) base64_decode(substr($stored, 5), true);
        $raw[\strlen($raw) - 1] = $raw[\strlen($raw) - 1] === 'x' ? 'y' : 'x';

        $this->assertNull(SecretCipher::decrypt(SecretCipher::PREFIX . base64_encode($raw), self::SITE));
        $this->assertNull(SecretCipher::decrypt(self::SECRET, self::SITE), 'A plain value is not accepted as stored data.');
        $this->assertNull(SecretCipher::decrypt(SecretCipher::PREFIX . '!!!', self::SITE));
        $this->assertNull(SecretCipher::decrypt('', self::SITE));
        $this->assertNull(SecretCipher::decrypt($stored, ''));
    }

    public function testEncryptionNeedsASiteSecret(): void
    {
        $this->expectException(\RuntimeException::class);
        SecretCipher::encrypt(self::SECRET, '');
    }

    public function testFactoryDecryptsTheSecretForSecretAuthentication(): void
    {
        $params = new Registry([
            'tenant_id'     => 'contoso.onmicrosoft.com',
            'client_id'     => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'auth_method'   => 'secret',
            'client_secret' => SecretCipher::encrypt(self::SECRET, self::SITE),
        ]);

        $settings = ConnectionSettingsFactory::fromParams($params, self::SITE);

        $this->assertTrue($settings->usesSecret());
        $this->assertSame(self::SECRET, $settings->clientSecret);
        $this->assertTrue($settings->isComplete());

        // The site's secret changed: the stored value is unreadable, so the settings are incomplete.
        $this->assertFalse(ConnectionSettingsFactory::fromParams($params, 'changed')->isComplete());
    }

    public function testFactoryIgnoresAStoredSecretWithCertificateAuthentication(): void
    {
        $params = new Registry([
            'tenant_id'        => 'contoso.onmicrosoft.com',
            'client_id'        => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'certificate_path' => '/x.pem',
            'private_key_path' => '/x.key',
            'client_secret'    => SecretCipher::encrypt(self::SECRET, self::SITE),
        ]);

        $settings = ConnectionSettingsFactory::fromParams($params, self::SITE);

        $this->assertSame(ConnectionSettings::AUTH_CERTIFICATE, $settings->authMethod);
        $this->assertSame('', $settings->clientSecret);
        $this->assertTrue($settings->isComplete());
    }
}
