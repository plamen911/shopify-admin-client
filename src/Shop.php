<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use InvalidArgumentException;

/** A validated *.myshopify.com domain, so a token can never be sent to any other host. */
final readonly class Shop
{
    public string $domain;

    public function __construct(string $domain)
    {
        if (preg_match('/\A[a-z0-9][a-z0-9-]*\.myshopify\.com\z/', $domain) !== 1) {
            throw new InvalidArgumentException('Expected a domain like "my-store.myshopify.com".');
        }
        $this->domain = $domain;
    }

    public function url(string $path): string
    {
        return "https://{$this->domain}{$path}";
    }
}
