<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Support;

use Plamen911\ShopifyAdmin\Clock;

/** Records every wait and moves its own time forward instead of sleeping. */
final class FakeClock implements Clock
{
    /** @var list<float> */
    public array $sleeps = [];
    private float $time = 1000.0;

    public function now(): float
    {
        return $this->time;
    }

    public function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            $this->sleeps[] = $seconds;
            $this->time += $seconds;
        }
    }

    public function advance(float $seconds): void
    {
        $this->time += $seconds;
    }
}
