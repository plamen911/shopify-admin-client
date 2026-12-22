<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

/** How many times to try, and how long to wait in between. */
final class RetryPolicy
{
    /** @var \Closure(): float */
    private readonly \Closure $random;

    /** @param (\Closure(): float)|null $random Returns a number from 0 to 1 */
    public function __construct(
        public readonly int $maxAttempts = 5,
        private readonly float $baseDelay = 1.0,
        private readonly float $maxDelay = 30.0,
        ?\Closure $random = null,
    ) {
        if ($maxAttempts < 1) {
            throw new \InvalidArgumentException('maxAttempts must be at least 1.');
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
