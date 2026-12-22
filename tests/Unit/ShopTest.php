<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\Shop;

final class ShopTest extends TestCase
{
    /** @return iterable<array{string}> */
    public static function wrongDomains(): iterable
    {
        yield ['my-store'];
        yield ['https://my-store.myshopify.com'];
        yield ['evil.com/.myshopify.com'];
        yield ['my-store.myshopify.com.evil.com'];
        yield ["my-store.myshopify.com\n"];
    }

    #[DataProvider('wrongDomains')]
    public function testRefusesAnythingButAShopDomain(string $domain): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Shop($domain);
    }
}
