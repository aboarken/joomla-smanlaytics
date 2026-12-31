<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Unit;

use Joomla\Http\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiClient;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Http\ApiException;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;
use Smanlaytics\Tests\Support\FakeTransport;

final class ApiClientTest extends TestCase
{
    private FakeTransport $transport;

    private function client(): ApiClient
    {
        $this->transport = new FakeTransport();

        return new ApiClient(new Http([], $this->transport), ['api.example.test'], new LogSanitizer(), 10);
    }

    /**
     * @return  array<string, array{string}>
     */
    public static function forbiddenUrls(): array
    {
        return [
            'plain http'       => ['http://api.example.test/v1/me'],
            'other host'       => ['https://evil.test/v1/me'],
            'subdomain'        => ['https://x.api.example.test/v1/me'],
            'userinfo'         => ['https://user:pass@api.example.test/v1/me'],
            'not a url'        => ['api.example.test/v1/me'],
            'file scheme'      => ['file:///etc/passwd'],
        ];
    }

    #[DataProvider('forbiddenUrls')]
    public function testForbiddenUrlsAreRefusedBeforeAnyRequest(string $url): void
    {
        $client = $this->client();

        try {
            $client->get($url);
            $this->fail('The request must be refused.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::PERMANENT, $e->category);
        }

        $this->assertSame([], $this->transport->requests);
    }

    public function testSuccessfulJsonResponse(): void
    {
        $client = $this->client();
        $this->transport->queue(200, '{"id":"123","name":"Test"}', ['Content-Type' => 'application/json']);

        $response = $client->get('https://api.example.test/v1/me', ['fields' => 'id,name']);

        $this->assertSame(['id' => '123', 'name' => 'Test'], $response->json());
        $this->assertSame('https://api.example.test/v1/me?fields=id%2Cname', $this->transport->requests[0]['url']);
        $this->assertSame('application/json', $response->header('content-type'));
    }

    public function testFormPostEncodesBody(): void
    {
        $client = $this->client();
        $this->transport->respondWith(static fn (): array => [200, '{"success":true}']);
        $client->postForm('https://api.example.test/token', ['grant_type' => 'authorization_code', 'code' => 'a b']);

        $this->assertSame('grant_type=authorization_code&code=a%20b', $this->transport->requests[0]['data']);
        $this->assertSame('application/x-www-form-urlencoded', $this->transport->requests[0]['headers']['Content-Type']);
    }

    /**
     * @return  array<string, array{int, string, string}>
     */
    public static function failures(): array
    {
        return [
            '401'                => [401, '{"error":"invalid_token"}', ApiException::AUTH],
            'invalid_grant 400'  => [400, '{"error":"invalid_grant","error_description":"Token has been expired or revoked."}', ApiException::AUTH],
            // The position of "reason" is an example; only the quoted reason itself is documented by Google.
            '403 Google quota'   => [403, '{"error":{"code":403,"message":"Quota","errors":[{"reason":"quotaExceeded"}]}}', ApiException::QUOTA],
            '403 Google rate'    => [403, '{"error":{"code":403,"message":"Slow down","errors":[{"reason":"rateLimitExceeded"}]}}', ApiException::QUOTA],
            '403'                => [403, '{"error":{"code":403,"message":"Insufficient permission","status":"PERMISSION_DENIED"}}', ApiException::PERMISSION],
            '429'                => [429, '{"error":"rate_limited"}', ApiException::QUOTA],
            '500'                => [500, 'Internal error', ApiException::TEMPORARY],
            '503'                => [503, '', ApiException::TEMPORARY],
            '404'                => [404, '{"message":"Not found"}', ApiException::PERMANENT],
            '302 not followed'   => [302, '', ApiException::PERMANENT],
        ];
    }

    #[DataProvider('failures')]
    public function testFailuresAreClassified(int $status, string $body, string $category): void
    {
        $client = $this->client();
        $this->transport->queue($status, $body, ['Retry-After' => '30']);

        try {
            $client->get('https://api.example.test/v1/me');
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame($category, $e->category);
            $this->assertSame($status, $e->httpStatus);
            $this->assertSame(30, $e->retryAfterSeconds);
        }
    }

    public function testTransportFailureIsTemporaryAndSanitized(): void
    {
        $client = $this->client();
        $this->transport->queueException(new \RuntimeException('cURL error 28 for https://api.example.test/?access_token=SECRET123'));

        try {
            $client->get('https://api.example.test/v1/me');
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertSame(ApiException::TEMPORARY, $e->category);
            $this->assertTrue($e->isRetryable());
            $this->assertStringNotContainsString('SECRET123', $e->getMessage());
        }
    }

    public function testErrorMessagesAreSanitized(): void
    {
        $client = $this->client();
        $this->transport->queue(400, '{"error":"invalid_request","error_description":"bad code=abc123 for client_secret=xyz"}');

        try {
            $client->get('https://api.example.test/v1/me');
            $this->fail('An exception was expected.');
        } catch (ApiException $e) {
            $this->assertStringNotContainsString('abc123', $e->getMessage());
            $this->assertStringNotContainsString('xyz', $e->getMessage());
            $this->assertStringContainsString('invalid_request', $e->getMessage());
        }
    }

    public function testHtmlEntitiesInErrorDescriptionsAreDecoded(): void
    {
        // Google's token endpoint sends descriptions with HTML entities (2026-12-18).
        $client = $this->client();
        $this->transport->queue(400, '{"error":"invalid_request","error_description":"You can&#39;t sign in to this app"}');

        try {
            $client->get('https://api.example.test/x');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString("You can't sign in", $e->getMessage());
        }
    }

    /**
     * @param   array<string, string>  $headers
     */
    #[DataProvider('resetHeaders')]
    public function testTheResetTimeOfARateLimitIsRead(int $status, array $headers, ?int $expected): void
    {
        $client = $this->client();
        $this->transport->queue($status, '{}', $headers);

        try {
            $client->get('https://api.example.test/x');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $expected === null
                ? $this->assertNull($e->retryAfterSeconds)
                : $this->assertEqualsWithDelta($expected, $e->retryAfterSeconds, 3);
        }
    }

    /**
     * @return  array<string, array{0: int, 1: array<string, string>, 2: int|null}>
     */
    public static function resetHeaders(): array
    {
        return [
            'seconds'         => [429, ['Retry-After' => '42'], 42],
            'date'            => [503, ['Retry-After' => gmdate('D, d M Y H:i:s', time() + 120) . ' GMT'], 120],
            'date in past'    => [429, ['Retry-After' => 'Wed, 01 Jan 2020 00:00:00 GMT'], null],
            'X reset time'    => [429, ['x-rate-limit-reset' => (string) (time() + 300)], 300],
            'X, other error'  => [400, ['x-rate-limit-reset' => (string) (time() + 300)], null],
            'Meta, minutes'   => [400, ['x-business-use-case-usage' => '{"1":[{"type":"pages","estimated_time_to_regain_access":19}]}'], 1140],
            'at most one day' => [429, ['Retry-After' => '99999999'], 86400],
            'nothing'         => [429, [], null],
        ];
    }

    public function testXAdsErrorsKeepTheirCode(): void
    {
        $client = $this->client();
        $this->transport->queue(400, '{"errors":[{"code":"INVALID_PARAMETER","message":"Bad entity"}],"request":{}}');

        try {
            $client->get('https://api.example.test/x');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('INVALID_PARAMETER', $e->providerErrorCode);
            $this->assertStringContainsString('Bad entity', $e->getMessage());
        }
    }
}
