<?php

/**
 * @copyright   (C) 2026 Smanlaytics Project
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Smanlaytics\Tests\Support;

use Joomla\Http\Response;
use Joomla\Http\TransportInterface;
use Joomla\Uri\UriInterface;

/**
 * Records requests and returns queued responses. Used only by unit tests.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<array{method: string, url: string, data: mixed, headers: array<string, string>}> */
    public array $requests = [];

    /** @var list<array{int, string, array<string, string>}|\Throwable> */
    private array $queue = [];

    /**
     * @param   array<string, string>  $headers
     */
    public function queue(int $status, string $body, array $headers = []): void
    {
        $this->queue[] = [$status, $body, $headers];
    }

    /**
     * @var (callable(string, string): array{int, string})|null
     */
    private $responder = null;

    /**
     * Answers each request with $responder(method, url) => [status, body] instead of the queue.
     *
     * @param   callable(string, string): array{int, string}  $responder
     */
    public function respondWith(callable $responder): void
    {
        $this->responder = $responder;
    }

    public function queueException(\Throwable $e): void
    {
        $this->queue[] = $e;
    }

    public function request($method, UriInterface $uri, $data = null, array $headers = [], $timeout = null, $userAgent = null)
    {
        $this->requests[] = ['method' => $method, 'url' => (string) $uri, 'data' => $data, 'headers' => $headers];
        $next             = $this->responder !== null
            ? [...($this->responder)((string) $method, (string) $uri), []]
            : (array_shift($this->queue) ?? throw new \LogicException('Unexpected request: ' . $method . ' ' . $uri));

        if ($next instanceof \Throwable) {
            throw $next;
        }

        [$status, $body, $responseHeaders] = $next;
        $response = new Response('php://memory', $status, $responseHeaders);
        $response->getBody()->write($body);
        $response->getBody()->rewind();

        return $response;
    }

    public static function isSupported()
    {
        return true;
    }
}
