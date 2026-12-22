# Shopify Admin client

[![CI](https://github.com/plamen911/shopify-admin-client/actions/workflows/ci.yml/badge.svg)](https://github.com/plamen911/shopify-admin-client/actions/workflows/ci.yml)

A small client for Shopify's GraphQL Admin API in plain PHP 8.2+. It has no runtime dependencies beyond the cURL, JSON and ctype extensions.

It does three things carefully: it waits before a request would be throttled, it retries only when that is safe, and it walks through paginated results.

## Usage

```php
use Plamen911\ShopifyAdmin\{Client, ClientCredentials, Shop};

$shop = new Shop('my-store.myshopify.com');
$client = new Client($shop, new ClientCredentials($shop, $clientId, $clientSecret));

$data = $client->query('{ shop { name } }');

$client->mutate($mutation, ['id' => $productId]);

foreach ($client->paginate($productsQuery, 'products') as $product) {
    // ...
}
```

If you already have an access token, pass `new StaticToken($token)` instead of `ClientCredentials`. `examples/list-products.php` is a complete script.

## Rate limiting

Shopify runs a query only when the app's bucket holds the query's requested cost, and refunds the unused part afterwards. The client remembers the requested cost of each query and the last known state of the bucket, then waits exactly as long as needed before sending.

The first time a query is used its cost is unknown, so it is sent at once. If it is throttled, the response contains the cost and the client waits for that amount.

The bucket is tracked per `Client` object. Several workers on one store share Shopify's bucket but not this estimate, so they rely on the throttled response and on random delays between retries.

## Retries

| What happened | Query | Mutation |
|---|---|---|
| Throttled (`THROTTLED` or HTTP 429) | retry | retry, because Shopify did not run it |
| Connection was never made | retry | retry |
| Timeout, HTTP 5xx, internal error, unreadable response | retry | `OutcomeUnknownException` |
| Part of the response failed, for example a field without permission | exception | `OutcomeUnknownException`, because the change may have been applied |
| Invalid query, no access to the operation, cost too high | exception | exception |

After a timeout, a mutation may already have been applied. Sending it again could create a second order or refund, so the client stops and lets the caller check. If running it twice is harmless, for example because it carries an `@idempotent` key, pass `repeatable: true`.

A failed token request is retried too, because the operation itself has not been sent yet. If Shopify asks for a wait of more than 60 seconds, the client throws instead of blocking the process. `RetryPolicy` can change that limit.

When Shopify sends `userErrors`, `mutate()` throws `UserErrorsException`, so a rejected change cannot pass as a success.

## Tests

```
composer install
composer test    # fast, offline, no real waiting
composer stan    # PHPStan, level 8
```

The offline tests check the exact URL, headers and body, and `CurlTransportTest` checks what cURL really sends to a local web server.

Fakes only prove that the code matches my reading of the documentation, so there is also a small read-only suite for a real development store. It needs an app with the `read_products` scope and a store with at least three products:

```
cp .env.example .env    # fill in the values
set -a; . ./.env; set +a
composer test:live
```

## Not included

Webhooks, the OAuth install flow, bulk operations and the REST API.
