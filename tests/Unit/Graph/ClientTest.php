<?php

/**
 * @copyright   (C) 2026 M365 Integration contributors
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace M365Integration\Tests\Unit\Graph;

use M365Integration\Tests\Support\FakeTransport;
use M365Integration\Tests\Support\KeyPair;
use M365Graph\Auth\TokenProvider;
use M365Graph\Certificate\CertificateLoader;
use M365Graph\Client;
use M365Graph\ConnectionSettings;
use M365Graph\Exception\AccessDeniedException;
use M365Graph\Exception\AuthenticationException;
use M365Graph\Exception\GraphException;
use M365Graph\Exception\ThrottledException;
use M365Graph\Http\HttpResponse;
use M365Graph\Jwt\ClientAssertionBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Graph client: token request, paging, Retry-After and error mapping.
 */
final class ClientTest extends TestCase
{
    private FakeTransport $transport;

    /** @var int[] */
    private array $sleeps = [];

    private function client(int $maxRetries = 3): Client
    {
        $keys     = KeyPair::create();
        $settings = new ConnectionSettings('11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $keys['cert'], $keys['key']);

        $this->transport = new FakeTransport();
        $this->transport->queue(FakeTransport::json(200, ['access_token' => 'secret-token', 'expires_in' => 3599]));

        $tokens = new TokenProvider($settings, new ClientAssertionBuilder(new CertificateLoader(JPATH_ROOT)), $this->transport);

        return new Client($tokens, $this->transport, $maxRetries, function (int $s): void {
            $this->sleeps[] = $s;
        });
    }

    public function testTokenRequestUsesCertificateAssertion(): void
    {
        $client = $this->client();
        $client->authenticate();

        $request = $this->transport->requests[0];
        parse_str((string) $request['body'], $body);

        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://login.microsoftonline.com/11111111-2222-3333-4444-555555555555/oauth2/v2.0/token', $request['url']);
        $this->assertSame('client_credentials', $body['grant_type']);
        $this->assertSame('urn:ietf:params:oauth:client-assertion-type:jwt-bearer', $body['client_assertion_type']);
        $this->assertSame('https://graph.microsoft.com/.default', $body['scope']);
        $this->assertNotEmpty($body['client_assertion']);
        $this->assertArrayNotHasKey('client_secret', $body);
    }

    public function testTokenRequestWithClientSecret(): void
    {
        $secret   = 'abc8Q~dEf+Gh/Ij=Kl&Mn Op'; // characters that must be URL-encoded
        $settings = new ConnectionSettings('11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', '', '', ConnectionSettings::AUTH_SECRET, $secret);

        $transport = new FakeTransport();
        $transport->queue(FakeTransport::json(200, ['access_token' => 'secret-token', 'expires_in' => 3599]));

        // No certificate or key file is read for this method.
        $tokens = new TokenProvider($settings, new ClientAssertionBuilder(new CertificateLoader(JPATH_ROOT)), $transport);

        $this->assertSame('secret-token', $tokens->getAccessToken());

        $request = $transport->requests[0];
        parse_str((string) $request['body'], $body);

        $this->assertSame('https://login.microsoftonline.com/11111111-2222-3333-4444-555555555555/oauth2/v2.0/token', $request['url']);
        $this->assertSame('client_credentials', $body['grant_type']);
        $this->assertSame('https://graph.microsoft.com/.default', $body['scope']);
        $this->assertSame($secret, $body['client_secret'], 'Sent exactly, URL-encoded.');
        $this->assertArrayNotHasKey('client_assertion', $body);
        $this->assertArrayNotHasKey('client_assertion_type', $body);
        $this->assertStringNotContainsString($secret, $request['url']);
        $this->assertStringNotContainsString($secret, json_encode($request['headers']) ?: '');
    }

    public function testClientSecretErrorDoesNotLeakTheSecret(): void
    {
        $secret    = 'abc8Q~wrongwrongwrongwrongwrong';
        $settings  = new ConnectionSettings('11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', '', '', ConnectionSettings::AUTH_SECRET, $secret);
        $transport = new FakeTransport();
        $transport->queue(FakeTransport::json(401, ['error' => 'invalid_client', 'error_codes' => [7000215], 'error_description' => 'Invalid client secret provided: ' . $secret]));

        try {
            (new TokenProvider($settings, new ClientAssertionBuilder(new CertificateLoader(JPATH_ROOT)), $transport))->getAccessToken();
            $this->fail('Expected an AuthenticationException.');
        } catch (\M365Graph\Exception\AuthenticationException $e) {
            $this->assertSame('invalid_client AADSTS7000215', $e->getErrorCode());
            $this->assertStringNotContainsString($secret, $e->getMessage() . $e->getErrorCode() . $e->getTraceAsString());
        }
    }

    public function testSettingsForClientSecret(): void
    {
        $base = ['11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', '', ''];

        $this->assertFalse((new ConnectionSettings(...$base))->isComplete(), 'Certificate method without paths.');
        $this->assertFalse((new ConnectionSettings(...[...$base, ConnectionSettings::AUTH_SECRET, '']))->isComplete());

        $ok = new ConnectionSettings(...[...$base, ConnectionSettings::AUTH_SECRET, 'abc8Q~dEfGhIjKlMnOpQrStUvWxYz']);
        $this->assertTrue($ok->isComplete());
        $ok->validate(JPATH_ROOT);

        // Dumps never show the secret.
        $this->assertStringNotContainsString('abc8Q~', print_r($ok, true));
        $this->assertStringNotContainsString('abc8Q~', var_export($ok->__debugInfo(), true));

        $this->assertFalse(ConnectionSettings::isValidSecret('short'));
        $this->assertFalse(ConnectionSettings::isValidSecret('has a space in it'));
        $this->assertFalse(ConnectionSettings::isValidSecret("line\nbreak-secret"));
        $this->assertFalse(ConnectionSettings::isValidSecret('3f2504e0-4f89-41d3-9a0c-0305e82c3301'), 'A GUID is the Secret ID, not the value.');

        $this->expectException(\M365Graph\Exception\ConfigurationException::class);
        (new ConnectionSettings(...[...$base, ConnectionSettings::AUTH_SECRET, '3f2504e0-4f89-41d3-9a0c-0305e82c3301']))->validate(JPATH_ROOT);
    }

    public function testTokenIsReusedInMemory(): void
    {
        $client = $this->client();
        $this->transport->queue(
            FakeTransport::json(200, ['value' => []]),
            FakeTransport::json(200, ['value' => []])
        );

        iterator_to_array($client->getCollection('/users/a%40b.c/calendarView'));
        iterator_to_array($client->getCollection('/users/a%40b.c/calendarView'));

        $this->assertCount(3, $this->transport->requests, 'One token request, two Graph requests.');
        $this->assertSame('Bearer secret-token', $this->transport->requests[1]['headers']['Authorization']);
    }

    public function testFollowsNextLink(): void
    {
        $client = $this->client();
        $next   = 'https://graph.microsoft.com/v1.0/users/x/calendarView?$skiptoken=abc';
        $this->transport->queue(
            FakeTransport::json(200, ['value' => [['id' => '1'], ['id' => '2']], '@odata.nextLink' => $next]),
            FakeTransport::json(200, ['value' => [['id' => '3']]])
        );

        $ids = array_map(static fn (array $i): string => $i['id'], iterator_to_array($client->getCollection('/users/x/calendarView', ['$top' => 2]), false));

        $this->assertSame(['1', '2', '3'], $ids);
        $this->assertSame($next, $this->transport->requests[2]['url']);
    }

    public function testRejectsNextLinkToOtherHost(): void
    {
        $client = $this->client();
        $this->transport->queue(FakeTransport::json(200, ['value' => [], '@odata.nextLink' => 'https://evil.example/steal']));

        $this->expectException(GraphException::class);
        iterator_to_array($client->getCollection('/users/x/calendarView'));
    }

    public function testHonoursRetryAfterThenSucceeds(): void
    {
        $client = $this->client();
        $this->transport->queue(
            new HttpResponse(429, ['Retry-After' => '7'], ''),
            new HttpResponse(503, ['Retry-After' => '2'], ''),
            FakeTransport::json(200, ['value' => [['id' => '1']]])
        );

        $items = iterator_to_array($client->getCollection('/users/x/calendarView'), false);

        $this->assertCount(1, $items);
        $this->assertSame([7, 2], $this->sleeps);
    }

    public function testRetriesAreBounded(): void
    {
        $client = $this->client(2);
        $this->transport->queue(
            new HttpResponse(429, ['Retry-After' => '1'], ''),
            new HttpResponse(429, ['Retry-After' => '1'], ''),
            new HttpResponse(429, ['Retry-After' => '1', 'request-id' => 'req-123'], '')
        );

        try {
            iterator_to_array($client->getCollection('/users/x/calendarView'));
            $this->fail('Expected ThrottledException');
        } catch (ThrottledException $e) {
            $this->assertSame(429, $e->getStatusCode());
            $this->assertSame('req-123', $e->getRequestId());
            $this->assertCount(2, $this->sleeps);
        }
    }

    public function testRetryAfterIsCapped(): void
    {
        $this->assertSame(Client::MAX_RETRY_AFTER, Client::retryDelay('100000', 1));
        $this->assertSame(1, Client::retryDelay('0', 1));
        $this->assertSame(4, Client::retryDelay('', 2));
    }

    public function testForbiddenIsMappedWithoutBody(): void
    {
        $client = $this->client();
        $this->transport->queue(FakeTransport::json(403, ['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Mailbox secret@x']], ['request-id' => 'rid-1']));

        try {
            $client->get('/users/x/calendar');
            $this->fail('Expected AccessDeniedException');
        } catch (AccessDeniedException $e) {
            $this->assertSame('rid-1', $e->getRequestId());
            $this->assertSame('ErrorAccessDenied', $e->getErrorCode());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    public function testTokenErrorDoesNotLeakDescription(): void
    {
        $client          = $this->client();
        $this->transport = new FakeTransport();
        $keys            = KeyPair::create();
        $settings        = new ConnectionSettings('11111111-2222-3333-4444-555555555555', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $keys['cert'], $keys['key']);
        $tokens          = new TokenProvider($settings, new ClientAssertionBuilder(new CertificateLoader(JPATH_ROOT)), $this->transport);
        $client          = new Client($tokens, $this->transport);

        $this->transport->queue(FakeTransport::json(401, ['error' => 'invalid_client', 'error_description' => 'AADSTS700027: details', 'error_codes' => [700027]]));

        try {
            $client->authenticate();
            $this->fail('Expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertSame(401, $e->getStatusCode());
            $this->assertSame('invalid_client AADSTS700027', $e->getErrorCode());
            $this->assertStringNotContainsString('details', $e->getMessage());
        }
    }

    public function testBuildUrlEncodesQuery(): void
    {
        $url = Client::buildUrl('/users/' . rawurlencode('a+b@example.com') . '/calendarView', ['$select' => 'id,subject', 'startDateTime' => '2026-01-01T00:00:00Z']);

        $this->assertSame(
            'https://graph.microsoft.com/v1.0/users/a%2Bb%40example.com/calendarView?%24select=id%2Csubject&startDateTime=2026-01-01T00%3A00%3A00Z',
            $url
        );
    }

    /**
     * @return array<string, array{HttpResponse}>
     */
    public static function unusableBodies(): array
    {
        return [
            'HTML page from a proxy' => [new HttpResponse(200, ['content-type' => 'text/html'], '<html><body>Blocked</body></html>')],
            'empty body'             => [new HttpResponse(200, [], '')],
            'cut-off JSON'           => [new HttpResponse(200, [], '{"value":[{"id":"1"}')],
            'JSON list'              => [new HttpResponse(200, [], '[{"id":"1"}]')],
            'object without value'   => [FakeTransport::json(200, ['error' => 'maintenance'])],
            'value is not a list'    => [FakeTransport::json(200, ['value' => 'none'])],
        ];
    }

    /**
     * A 2xx answer that is not a Graph collection must never read as "no events":
     * the sync would delete the calendar's local events.
     *
     * @dataProvider unusableBodies
     */
    public function testUnusableCollectionResponseIsAnError(HttpResponse $response): void
    {
        $client = $this->client();
        $this->transport->queue($response);

        try {
            iterator_to_array($client->getCollection('/users/a@example.com/calendarView'), false);
            $this->fail('Expected a GraphException.');
        } catch (GraphException $e) {
            $this->assertSame('invalid_response', $e->getErrorCode());
        }
    }

    public function testUnusableSecondPageIsAnError(): void
    {
        $client = $this->client();
        $this->transport->queue(
            FakeTransport::json(200, ['value' => [['id' => '1']], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/next']),
            new HttpResponse(200, [], '<html>gateway</html>')
        );

        $this->expectException(GraphException::class);
        iterator_to_array($client->getCollection('/users/a@example.com/calendarView'), false);
    }

    public function testEmptyCollectionIsStillValid(): void
    {
        $client = $this->client();
        $this->transport->queue(FakeTransport::json(200, ['value' => []]));

        $this->assertSame([], iterator_to_array($client->getCollection('/users/a@example.com/calendarView'), false));
    }

    public function testUnusableSingleResponseIsAnError(): void
    {
        $client = $this->client();
        $this->transport->queue(new HttpResponse(200, [], '<html>login</html>'));

        $this->expectException(GraphException::class);
        $client->get('/users/a@example.com/calendar');
    }
}
