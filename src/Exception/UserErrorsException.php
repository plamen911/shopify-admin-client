<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

/** The mutation was understood but rejected, for example because of an invalid price. */
final class UserErrorsException extends ShopifyException
{
    /**
     * @param array<mixed> $userErrors
     * @param array<mixed> $data       The full "data" of the response
     */
    public function __construct(
        public readonly string $field,
        public readonly array $userErrors,
        public readonly array $data,
    ) {
        parent::__construct("{$field} was rejected: " . json_encode($userErrors, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
}
