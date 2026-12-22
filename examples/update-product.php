<?php

declare(strict_types=1);

// Usage: php examples/update-product.php 123 "New title"
//        php examples/update-product.php gid://shopify/Product/123 "New title"
// The app needs the read_products and write_products scopes.

require __DIR__ . '/../vendor/autoload.php';

use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Exception\OutcomeUnknownException;
use Plamen911\ShopifyAdmin\Exception\UserErrorsException;
use Plamen911\ShopifyAdmin\Shop;

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php examples/update-product.php <product id> <new title>\n");
    exit(1);
}
[, $id, $title] = $argv;

if (ctype_digit($id)) {
    $id = "gid://shopify/Product/{$id}";
}

$shop = new Shop((string) getenv('SHOPIFY_SHOP'));
$client = new Client($shop, new ClientCredentials(
    $shop,
    (string) getenv('SHOPIFY_CLIENT_ID'),
    (string) getenv('SHOPIFY_CLIENT_SECRET'),
));

$readTitle = 'query ($id: ID!) { product(id: $id) { title } }';

$updateTitle = <<<'GRAPHQL'
    mutation ($product: ProductUpdateInput!) {
      productUpdate(product: $product) {
        product { id title }
        userErrors { field message }
      }
    }
    GRAPHQL;

try {
    $data = $client->mutate($updateTitle, ['product' => ['id' => $id, 'title' => $title]]);
    echo "Updated: {$data['productUpdate']['product']['title']}\n";
} catch (UserErrorsException $exception) {
    // Shopify understood the request but rejected the values, for example an empty title.
    echo "Rejected: {$exception->userErrors[0]['message']}\n";
} catch (OutcomeUnknownException) {
    // For example a timeout: read the product instead of sending the change again.
    $product = $client->query($readTitle, ['id' => $id])['product'];
    echo ($product['title'] ?? null) === $title ? "Updated after all.\n" : "Not updated, it is safe to try again.\n";
}
