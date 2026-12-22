<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

/**
 * Local model of Shopify's leaky bucket.
 *
 * Shopify runs a query only when the bucket holds its *requested* cost, and refunds the
 * difference to the actual cost afterwards. So the wait is based on the requested cost,
 * which is remembered per document from earlier responses. A document that has not been
 * seen yet is sent at once; if it is throttled, the response tells us its cost.
 */
final class CostBudget
{
    private ?float $available = null;
    private float $maximum = 0.0;
    private float $restoreRate = 0.0;
    private float $measuredAt = 0.0;

    /** @var array<string, float> */
    private array $requestedCosts = [];

    public function __construct(private readonly Clock $clock)
    {
    }

    /** Seconds to wait until the bucket should hold enough points for this document. */
    public function delayFor(string $document): float
    {
        $cost = $this->requestedCosts[$this->key($document)] ?? null;
        if ($cost === null || $this->available === null || $this->restoreRate <= 0) {
            return 0.0;
        }

        $restored = ($this->clock->now() - $this->measuredAt) * $this->restoreRate;
        $availableNow = min($this->maximum, $this->available + $restored);

        // A cost above the bucket size can never be covered, so do not wait beyond a full bucket.
        return max(0.0, (min($cost, $this->maximum) - $availableNow) / $this->restoreRate);
    }

    /** @param array<mixed>|null $json Decoded GraphQL response */
    public function record(string $document, ?array $json): void
    {
        $cost = $json['extensions']['cost'] ?? null;
        if (!is_array($cost)) {
            return;
        }

        if (is_numeric($cost['requestedQueryCost'] ?? null)) {
            // Variables such as $first change the cost, so the latest value wins.
            $this->requestedCosts[$this->key($document)] = (float) $cost['requestedQueryCost'];
        }

        $status = $cost['throttleStatus'] ?? null;
        if (is_array($status) && isset($status['currentlyAvailable'], $status['maximumAvailable'], $status['restoreRate'])) {
            $this->available = (float) $status['currentlyAvailable'];
            $this->maximum = (float) $status['maximumAvailable'];
            $this->restoreRate = (float) $status['restoreRate'];
            $this->measuredAt = $this->clock->now();
        }
    }

    private function key(string $document): string
    {
        return hash('xxh128', $document);
    }
}
