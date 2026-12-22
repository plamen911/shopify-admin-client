<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

interface TokenProvider
{
    public function token(): string;

    /** Called after a 401. Returns true when the next token() call will fetch a new token. */
    public function invalidate(): bool;
}
