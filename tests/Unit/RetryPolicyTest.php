<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\RetryPolicy;

final class RetryPolicyTest extends TestCase
{
    public function testDoublesUpToTheMaximum(): void
    {
        $policy = new RetryPolicy(random: static fn (): float => 1.0);

        self::assertSame([1.0, 2.0, 4.0, 8.0, 16.0, 30.0, 30.0], array_map($policy->backoff(...), range(1, 7)));
    }

    public function testJitterNeverGoesBelowHalf(): void
    {
        $policy = new RetryPolicy(random: static fn (): float => 0.0);

        self::assertSame(4.0, $policy->backoff(4));
    }
}
