<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Live;

use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Exception\GraphQLException;
use Plamen911\ShopifyAdmin\Shop;

/**
 * Read-only checks against a real development store. They catch what fakes cannot:
 * a wrong Content-Type, a retired API version, or a changed response format.
 */
final class LiveStoreTest extends TestCase
{
    private Client $client;
    private string $domain;

    protected function setUp(): void
    {
        $this->domain = (string) getenv('SHOPIFY_SHOP');
        $id = (string) getenv('SHOPIFY_CLIENT_ID');
        $secret = (string) getenv('SHOPIFY_CLIENT_SECRET');
        if ($this->domain === '' || $id === '' || $secret === '') {
            self::markTestSkipped('Set SHOPIFY_SHOP, SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET to run the live tests.');
        }

        $shop = new Shop($this->domain);
        $this->client = new Client($shop, new ClientCredentials($shop, $id, $secret));
    }

    public function testReadsTheShop(): void
    {
        $data = $this->client->query('{ shop { myshopifyDomain } }');

        self::assertSame($this->domain, $data['shop']['myshopifyDomain']);
    }

    public function testPaginatesProducts(): void
    {
        $products = $this->client->paginate(
            'query($cursor: String) { products(first: 2, after: $cursor) { nodes { id } pageInfo { hasNextPage endCursor } } }',
            'products',
        );

        $ids = [];
        foreach ($products as $product) {
            $ids[] = $product['id'];
            if (count($ids) === 6) {
                break;
            }
        }

        self::assertGreaterThan(2, count($ids), 'The store needs at least 3 products and the read_products scope.');
        self::assertSame($ids, array_values(array_unique($ids)));
    }

    public function testReportsAnInvalidQuery(): void
    {
        $this->expectException(GraphQLException::class);
        $this->client->query('{ thisFieldDoesNotExist }');
    }
}
