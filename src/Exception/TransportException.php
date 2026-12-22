<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

/** No complete HTTP response was received. */
final class TransportException extends ShopifyException
{
    /** @param bool $neverSent True only when the request certainly did not reach Shopify */
    public function __construct(string $message, public readonly bool $neverSent = false)
    {
        parent::__construct($message);
    }
}
