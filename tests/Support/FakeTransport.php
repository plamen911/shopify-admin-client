<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Support;

use Plamen911\ShopifyAdmin\Exception\TransportException;
use Plamen911\ShopifyAdmin\HttpRequest;
use Plamen911\ShopifyAdmin\HttpResponse;
use Plamen911\ShopifyAdmin\Transport;

/** Returns prepared responses in order and keeps the requests. */
final class FakeTransport implements Transport
{
    /** @var list<HttpRequest> */
    public array $requests = [];
    /** @var list<HttpResponse|TransportException> */
    private array $replies;

    public function __construct(HttpResponse|TransportException ...$replies)
    {
        $this->replies = array_values($replies);
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $reply = array_shift($this->replies) ?? throw new \LogicException('Unexpected extra request.');

        return $reply instanceof HttpResponse ? $reply : throw $reply;
    }
}
