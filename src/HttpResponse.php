<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

final readonly class HttpResponse
{
    /** @param array<string, string> $headers Header names in lower case */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }

    /** Decoded JSON object or list, or null when the body is something else, such as an HTML error page. */
    public function json(): ?array
    {
        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** Only the "seconds" form is supported; anything else is ignored. */
    public function retryAfter(): ?float
    {
        $value = $this->headers['retry-after'] ?? null;

        return is_numeric($value) && (float) $value >= 0 ? (float) $value : null;
    }
}
