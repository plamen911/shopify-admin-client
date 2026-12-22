<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

/** A POST request, ready to be sent. */
final readonly class HttpRequest
{
    /** @param array<string, string> $headers */
    public function __construct(
        public string $url,
        public array $headers,
        #[\SensitiveParameter] public string $body,
    ) {
    }
}
