<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use Closure;
use InvalidArgumentException;

/** How many times to try, and how long to wait in between. */
final readonly class RetryPolicy
{
    /** @var Closure(): float */
    private Closure $random;

    /**
     * @param (Closure(): float)|null $random Returns a number from 0 to 1
     * @param float $maxRetryAfter Give up when Shopify asks to wait longer than this many seconds
     */
    public function __construct(
        public int $maxAttempts = 5,
        private float $baseDelay = 1.0,
        private float $maxDelay = 30.0,
        ?Closure $random = null,
        public float $maxRetryAfter = 60.0,
    ) {
        if ($maxAttempts < 1) {
            throw new InvalidArgumentException('maxAttempts must be at least 1.');
        }
        $this->random = $random ?? static fn (): float => random_int(0, 1_000_000) / 1_000_000;
    }

    /**
     * Exponential backoff with equal jitter: half of the delay is fixed and half is random,
     * so parallel workers spread out but never retry at once.
     *
     * @param int $attempt The attempt that has just failed, starting at 1
     */
    public function backoff(int $attempt): float
    {
        $ceiling = min($this->maxDelay, $this->baseDelay * 2 ** ($attempt - 1));

        return $ceiling / 2 + $ceiling / 2 * ($this->random)();
    }
}
