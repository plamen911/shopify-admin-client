<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Support;

use Plamen911\ShopifyAdmin\HttpResponse;

final class Reply
{
    /** @param array<mixed> $data */
    public static function data(array $data, int $requested = 10, float $available = 1990, float $restoreRate = 100): HttpResponse
    {
        return self::json(['data' => $data, 'extensions' => self::cost($requested, $available, $restoreRate)]);
    }

    public static function throttled(int $requested = 500, float $available = 100, float $restoreRate = 100): HttpResponse
    {
        return self::json([
            'errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]],
            'extensions' => self::cost($requested, $available, $restoreRate),
        ]);
    }

    public static function error(string $code): HttpResponse
    {
        return self::json(['errors' => [['message' => 'Failed', 'extensions' => ['code' => $code]]]]);
    }

    /**
     * @param array<mixed> $body
     * @param array<string, string> $headers
     */
    public static function json(array $body, int $status = 200, array $headers = []): HttpResponse
    {
        return new HttpResponse($status, $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array<mixed> */
    private static function cost(int $requested, float $available, float $restoreRate): array
    {
        return ['cost' => [
            'requestedQueryCost' => $requested,
            'throttleStatus' => [
                'maximumAvailable' => 2000,
                'currentlyAvailable' => $available,
                'restoreRate' => $restoreRate,
            ],
        ]];
    }
}
