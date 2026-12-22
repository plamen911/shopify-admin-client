<?php

declare(strict_types=1);

// Usage: php examples/find-product.php 123
//        php examples/find-product.php gid://shopify/Product/123
// The app needs the read_products scope.

require __DIR__ . '/../vendor/autoload.php';

use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Shop;

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php examples/find-product.php <product id>\n");
    exit(1);
}
[, $id] = $argv;

if (ctype_digit($id)) {
    $id = "gid://shopify/Product/{$id}";
}

$shop = new Shop((string) getenv('SHOPIFY_SHOP'));
$client = new Client($shop, new ClientCredentials(
    $shop,
    (string) getenv('SHOPIFY_CLIENT_ID'),
    (string) getenv('SHOPIFY_CLIENT_SECRET'),
));

$query = <<<'GRAPHQL'
    query ($id: ID!) {
      product(id: $id) {
        id
        title
        status
        variants(first: 10) {
          nodes { sku price }
        }
      }
    }
    GRAPHQL;

// Shopify returns null, not an error, when the product does not exist.
$product = $client->query($query, ['id' => $id])['product'] ?? null;
if ($product === null) {
    fwrite(STDERR, "Product not found: {$id}\n");
    exit(1);
}

echo "{$product['id']}  {$product['title']}  {$product['status']}\n";

// Shows up to 10 variants.
foreach ($product['variants']['nodes'] as $variant) {
    $sku = ($variant['sku'] ?? '') ?: '(no SKU)';
    echo "  {$sku}  {$variant['price']}\n";
}
