<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

/** Time is a dependency, so tests can check exact waits without sleeping. */
interface Clock
{
    /** Seconds on a clock that never goes backwards. */
    public function now(): float;

    public function sleep(float $seconds): void;
}
