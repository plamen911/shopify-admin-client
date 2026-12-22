<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Shop;

$shop = new Shop((string) getenv('SHOPIFY_SHOP'));
$client = new Client($shop, new ClientCredentials(
    $shop,
    (string) getenv('SHOPIFY_CLIENT_ID'),
    (string) getenv('SHOPIFY_CLIENT_SECRET'),
));

$query = <<<'GRAPHQL'
    query ($cursor: String) {
      products(first: 50, after: $cursor) {
        nodes {
          id
          title
          variants(first: 10) {
            nodes { sku price }
          }
        }
        pageInfo { hasNextPage endCursor }
      }
    }
    GRAPHQL;

foreach ($client->paginate($query, 'products') as $product) {
    echo "{$product['id']}  {$product['title']}\n";

    foreach ($product['variants']['nodes'] as $variant) {
        $sku = ($variant['sku'] ?? '') ?: '(no SKU)';
        echo "  {$sku}  {$variant['price']}\n";
    }
    echo "----\n";
}
