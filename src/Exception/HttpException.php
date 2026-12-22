<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

use Plamen911\ShopifyAdmin\HttpResponse;

/** Shopify answered with an unexpected status or a body that is not a GraphQL response. */
final class HttpException extends ShopifyException
{
    public function __construct(string $message, public readonly HttpResponse $response)
    {
        parent::__construct("{$message} (HTTP {$response->status})");
    }
}
