<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\CurlTransport;
use Plamen911\ShopifyAdmin\Exception\TransportException;
use Plamen911\ShopifyAdmin\HttpRequest;

/** Checks what cURL really sends, against a local web server. */
final class CurlTransportTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port;

    public static function setUpBeforeClass(): void
    {
        self::$port = self::freePort();
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/../Support/echo-server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($server);
        self::$server = $server;

        for ($try = 0; $try < 100; $try++) {
            $socket = @fsockopen('127.0.0.1', self::$port);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        self::fail('The local web server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    public function testSendsMethodHeadersAndBodyOverHttp(): void
    {
        $response = (new CurlTransport())->send($this->request('/'));

        self::assertSame(200, $response->status);
        self::assertSame(2.0, $response->retryAfter());
        self::assertSame([
            'method' => 'POST',
            'contentType' => 'application/json',
            'token' => 'secret',
            'body' => '{"query":"{ shop { name } }"}',
        ], $response->json());
    }

    public function testDoesNotFollowRedirects(): void
    {
        self::assertSame(302, (new CurlTransport())->send($this->request('/redirect'))->status);
    }

    public function testATimeoutIsNotReportedAsNeverSent(): void
    {
        try {
            (new CurlTransport(timeout: 1))->send($this->request('/slow'));
            self::fail('Expected an exception.');
        } catch (TransportException $exception) {
            self::assertFalse($exception->neverSent);
        }
    }

    public function testARefusedConnectionIsReportedAsNeverSent(): void
    {
        try {
            (new CurlTransport())->send(new HttpRequest('http://127.0.0.1:' . self::freePort(), [], ''));
            self::fail('Expected an exception.');
        } catch (TransportException $exception) {
            self::assertTrue($exception->neverSent);
        }
    }

    private function request(string $path): HttpRequest
    {
        return new HttpRequest(
            'http://127.0.0.1:' . self::$port . $path,
            ['Content-Type' => 'application/json', 'X-Shopify-Access-Token' => 'secret'],
            '{"query":"{ shop { name } }"}',
        );
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }
}
