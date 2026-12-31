<?php

/**
 * @package     Smanlaytics
 * @subpackage  com_smanlaytics
 *
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Smanlaytics\Component\Smanlaytics\Administrator\Service\Http;

use Joomla\Http\Http;
use Smanlaytics\Component\Smanlaytics\Administrator\Service\Log\LogSanitizer;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * HTTPS-only HTTP client for one platform's API hosts.
 *
 * - Refuses any URL that is not https:// or whose host is not in the provider's allow list.
 * - TLS verification is left on (Joomla's HTTP transports verify by default).
 * - Classifies failures as ApiException categories; error messages are sanitized.
 *
 * @since  0.3.0
 */
final class ApiClient
{
    /**
     * @param   Http          $http          Joomla HTTP client.
     * @param   list<string>  $allowedHosts  Exact host names this client may call.
     * @param   int           $timeout       Request timeout in seconds.
     */
    public function __construct(
        private readonly Http $http,
        private readonly array $allowedHosts,
        private readonly LogSanitizer $sanitizer,
        private readonly int $timeout = 30
    ) {
    }

    /**
     * @param   array<string, string|int>  $query
     * @param   array<string, string>      $headers
     */
    public function get(#[\SensitiveParameter] string $url, array $query = [], array $headers = []): ApiResponse
    {
        return $this->send('GET', $this->withQuery($url, $query), null, $headers);
    }

    /**
     * @param   array<string, string|int>  $query
     * @param   array<string, string>      $headers
     */
    public function delete(#[\SensitiveParameter] string $url, array $query = [], array $headers = []): ApiResponse
    {
        return $this->send('DELETE', $this->withQuery($url, $query), null, $headers);
    }

    /**
     * POST an application/x-www-form-urlencoded body.
     *
     * @param   array<string, string|int>  $form
     * @param   array<string, string>      $headers
     */
    public function postForm(#[\SensitiveParameter] string $url, array $form, array $headers = []): ApiResponse
    {
        $headers['Content-Type'] = 'application/x-www-form-urlencoded';

        return $this->send('POST', $url, http_build_query($form, '', '&', PHP_QUERY_RFC3986), $headers);
    }

    /**
     * POST a JSON body.
     *
     * @param   array<mixed>           $data
     * @param   array<string, string>  $headers
     */
    public function postJson(#[\SensitiveParameter] string $url, array $data, array $headers = []): ApiResponse
    {
        $headers['Content-Type'] = 'application/json';

        return $this->send('POST', $url, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $headers);
    }

    /**
     * @param   array<string, string|int>  $query
     */
    public function withQuery(string $url, array $query): string
    {
        if (!$query) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Checks that a URL may be called by this client.
     *
     * @throws  ApiException
     */
    public function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);

        if (!\is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new ApiException('Only HTTPS requests to platform APIs are allowed.', ApiException::PERMANENT);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ApiException('URLs with embedded credentials are not allowed.', ApiException::PERMANENT);
        }

        if (!\in_array(strtolower($parts['host']), array_map('strtolower', $this->allowedHosts), true)) {
            throw new ApiException('The host ' . $parts['host'] . ' is not an allowed API host for this platform.', ApiException::PERMANENT);
        }
    }

    /**
     * @param   array<string, string>  $headers
     */
    private function send(string $method, #[\SensitiveParameter] string $url, ?string $body, array $headers): ApiResponse
    {
        $this->assertAllowedUrl($url);

        $headers += ['Accept' => 'application/json', 'User-Agent' => 'Smanlaytics-Joomla/1'];

        try {
            $response = match ($method) {
                'GET'  => $this->http->get($url, $headers, $this->timeout),
                'POST' => $this->http->post($url, (string) $body, $headers, $this->timeout),
                'DELETE' => $this->http->delete($url, $headers, $this->timeout),
                default => throw new \InvalidArgumentException('Unsupported method ' . $method),
            };
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ApiException(
                'The platform API could not be reached: ' . $this->sanitizer->sanitizeText($e->getMessage(), 300),
                ApiException::TEMPORARY,
                0,
                '',
                null,
                $e
            );
        }

        $status   = $response->getStatusCode();
        $content  = (string) $response->getBody();
        $headerMap = [];

        foreach ($response->getHeaders() as $name => $values) {
            $headerMap[strtolower((string) $name)] = implode(', ', $values);
        }

        if ($status >= 200 && $status < 300) {
            return new ApiResponse($status, $headerMap, $content);
        }

        throw $this->toException($status, $headerMap, $content);
    }

    /**
     * @param   array<string, string>  $headers
     */
    private function toException(int $status, array $headers, string $body): ApiException
    {
        [$code, $description] = $this->extractError($body);

        $category = match (true) {
            $status === 401                                          => ApiException::AUTH,
            \in_array($code, ['invalid_grant', 'invalid_token'], true) => ApiException::AUTH,
            $status === 403 && $this->isGoogleQuotaError($body)       => ApiException::QUOTA,
            $status === 403                                          => ApiException::PERMISSION,
            $status === 429                                          => ApiException::QUOTA,
            $status >= 500 || $status === 408                        => ApiException::TEMPORARY,
            default                                                  => ApiException::PERMANENT,
        };

        $message  = 'HTTP ' . $status . ($code !== '' ? ' (' . $code . ')' : '') . ($description !== '' ? ': ' . $description : '');

        return new ApiException($this->sanitizer->sanitizeText($message, 500), $category, $status, $code, $this->retryAfter($status, $headers));
    }

    /**
     * Seconds until the platform accepts requests again, if it says so: Retry-After (seconds or a date,
     * RFC 9110), X's x-rate-limit-reset (Unix time) or Meta's estimated_time_to_regain_access (minutes).
     *
     * @param   array<string, string>  $headers
     */
    private function retryAfter(int $status, array $headers): ?int
    {
        $value = trim($headers['retry-after'] ?? '');

        if ($value !== '') {
            $seconds = ctype_digit($value) ? (int) $value : (strtotime($value) ?: 0) - time();
        } elseif ($status === 429 && ctype_digit(trim($headers['x-rate-limit-reset'] ?? ''))) {
            $seconds = (int) trim($headers['x-rate-limit-reset']) - time();
        } else {
            $usage   = json_decode($headers['x-business-use-case-usage'] ?? '', true);
            $minutes = [0];

            foreach (\is_array($usage) ? $usage : [] as $entries) {
                foreach (\is_array($entries) ? $entries : [] as $entry) {
                    $minutes[] = (int) ($entry['estimated_time_to_regain_access'] ?? 0);
                }
            }

            $seconds = 60 * max($minutes);
        }

        // A wrong clock or header must not stop a platform for longer than a day.
        return $seconds > 0 ? min($seconds, 86400) : null;
    }

    /**
     * Google's APIs report an exhausted quota and a rate limit with HTTP 403, not 429, and name the
     * reason in the body (https://developers.google.com/youtube/v3/docs/errors, checked 2026-12-26).
     * The reason is looked for as a quoted value anywhere in the body, whatever its exact position.
     */
    private function isGoogleQuotaError(string $body): bool
    {
        foreach (['quotaExceeded', 'rateLimitExceeded', 'userRequestsExceedRateLimit'] as $reason) {
            if (str_contains($body, '"' . $reason . '"')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads the error code and description from common OAuth / API error bodies.
     *
     * @return  array{0: string, 1: string}
     */
    private function extractError(string $body): array
    {
        $data = json_decode($body, true);

        if (!\is_array($data)) {
            return ['', ''];
        }

        $error = $data['error'] ?? null;

        if (\is_array($error)) {
            // Google Ads: {"error": {"details": [{"errors": [{"errorCode": {"authorizationError": "USER_PERMISSION_DENIED"},
            // "message": "..."}]}]}}; the detail says what is wrong, the outer status only "PERMISSION_DENIED".
            foreach (\is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
                $first = $detail['errors'][0] ?? null;

                if (\is_array($first) && \is_array($first['errorCode'] ?? null) && $first['errorCode']) {
                    return [(string) reset($first['errorCode']), (string) ($first['message'] ?? $error['message'] ?? '')];
                }
            }

            // Shapes like {"error": {"code": 190, "message": "...", "type": "OAuthException"}} (Graph API)
            // and {"error": {"code": 403, "status": "PERMISSION_DENIED"}} (Google). Numeric codes are kept,
            // because providers map them (e.g. Graph API code 190 = invalid token).
            return [
                (string) ($error['status'] ?? $error['code'] ?? $error['type'] ?? ''),
                (string) ($error['message'] ?? '')
                    // Meta's subcode tells e.g. a missing permission from a timeout under the same code.
                    . (\is_scalar($error['error_subcode'] ?? null) ? ' [subcode ' . $error['error_subcode'] . ']' : ''),
            ];
        }

        // X Ads: {"errors": [{"code": "UNAUTHORIZED_ACCESS", "message": "..."}]}.
        $first = \is_array($data['errors'] ?? null) ? ($data['errors'][0] ?? null) : null;

        if ($error === null && \is_array($first) && (\is_scalar($first['code'] ?? null) || \is_scalar($first['message'] ?? null))) {
            return [(string) ($first['code'] ?? ''), (string) ($first['message'] ?? '')];
        }

        // Shapes like {"error": "invalid_grant", "error_description": "..."} (OAuth) and
        // {"error_type": "OAuthException", "code": 190, "error_message": "..."} (Threads) and
        // {"request_status": "ERROR", "error_code": "E9001", "display_message": "..."} (Snap).
        return [
            \is_scalar($error) ? (string) $error : (string) ($data['code'] ?? $data['error_type'] ?? $data['error_code'] ?? ''),
            // Some platforms (Google) send HTML entities in descriptions; the text is escaped again on output.
            html_entity_decode(
                (string) ($data['error_description'] ?? $data['error_message'] ?? $data['message'] ?? $data['detail']
                    ?? $data['display_message'] ?? $data['debug_message'] ?? ''),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            ),
        ];
    }
}
