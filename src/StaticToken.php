<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

final class StaticToken implements TokenProvider
{
    public function __construct(#[\SensitiveParameter] private readonly string $token)
    {
    }

    public function token(): string
    {
        return $this->token;
    }

    public function invalidate(): bool
    {
        return false;
    }
}
