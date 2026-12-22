<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Shop;

// Usage:   php examples/fields.php Product
//          php examples/fields.php ProductVariant
$shop = new Shop((string) getenv('SHOPIFY_SHOP'));
$client = new Client($shop, new ClientCredentials(
    $shop,
    (string) getenv('SHOPIFY_CLIENT_ID'),
    (string) getenv('SHOPIFY_CLIENT_SECRET'),
));

$query = <<<'GRAPHQL'
    query ($type: String!) {
      __type(name: $type) {
        fields { name description }
      }
    }
    GRAPHQL;

$type = $argv[1] ?? 'Product';
$data = $client->query($query, ['type' => $type]);

// Shopify returns null, not an error, for an unknown type. Some types, such as enums, have no fields.
if ($data['__type'] === null) {
    fwrite(STDERR, "Type not found: {$type}\n");
    exit(1);
}

foreach ($data['__type']['fields'] ?? [] as $field) {
    echo $field['name'], ' - ', strtok((string) $field['description'], "\n"), "\n";
}
