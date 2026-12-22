<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

/** The response has top-level "errors", which Shopify usually sends with HTTP 200. */
final class GraphQLException extends ShopifyException
{
    /**
     * @param array<mixed> $errors
     * @param array<mixed> $data   What Shopify returned next to the errors, often nothing
     */
    public function __construct(public readonly array $errors, public readonly array $data = [])
    {
        parent::__construct('Shopify GraphQL error: ' . json_encode($errors, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    public static function hasCode(mixed $errors, string $code): bool
    {
        foreach (is_array($errors) ? $errors : [] as $error) {
            if (is_array($error) && ($error['extensions']['code'] ?? null) === $code) {
                return true;
            }
        }

        return false;
    }
}
