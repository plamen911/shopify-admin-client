<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

/**
 * A mutation may or may not have been applied, for example after a timeout.
 * Read the current state from Shopify before sending it again.
 */
final class OutcomeUnknownException extends ShopifyException
{
    public function __construct(ShopifyException $previous)
    {
        parent::__construct('The mutation may have been applied: ' . $previous->getMessage(), previous: $previous);
    }
}
