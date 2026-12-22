<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use Generator;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Plamen911\ShopifyAdmin\Exception\GraphQLException;
use Plamen911\ShopifyAdmin\Exception\HttpException;
use Plamen911\ShopifyAdmin\Exception\OutcomeUnknownException;
use Plamen911\ShopifyAdmin\Exception\ShopifyException;
use Plamen911\ShopifyAdmin\Exception\TransportException;
use Plamen911\ShopifyAdmin\Exception\UserErrorsException;

final class Client
{
    public const API_VERSION = '2026-10';

    private readonly string $endpoint;
    private readonly CostBudget $budget;

    public function __construct(
        Shop $shop,
        private readonly TokenProvider $tokens,
        private readonly Transport $transport = new CurlTransport(),
        private readonly RetryPolicy $retries = new RetryPolicy(),
        private readonly Clock $clock = new SystemClock(),
        string $apiVersion = self::API_VERSION,
    ) {
        $this->endpoint = $shop->url("/admin/api/{$apiVersion}/graphql.json");
        $this->budget = new CostBudget($clock);
    }

    /**
     * Reads data. Any temporary failure is retried.
     *
     * @param array<string, mixed> $variables
     * @return array The "data" of the response
     * @throws JsonException when the variables cannot be encoded
     */
    public function query(string $document, array $variables = []): array
    {
        if (self::containsMutation($document)) {
            // Sent as a query, a mutation could be repeated after a timeout.
            throw new InvalidArgumentException('Use mutate() for mutations.');
        }

        return $this->execute($document, $variables, repeatable: true);
    }

    /**
     * Changes data. Retried only when Shopify certainly did not run it, unless $repeatable is true.
     *
     * @param array<string, mixed> $variables
     * @param bool $repeatable Set it only when running the mutation twice does no harm, for example
     *                         because it carries an @idempotent key or sets a fixed value
     * @return array The "data" of the response
     * @throws UserErrorsException     when Shopify rejects the input
     * @throws OutcomeUnknownException when it is not known whether the mutation was applied
     * @throws JsonException           when the variables cannot be encoded
     */
    public function mutate(string $document, array $variables = [], bool $repeatable = false): array
    {
        $data = $this->execute($document, $variables, $repeatable);

        foreach ($data as $field => $payload) {
            foreach (is_array($payload) ? $payload : [] as $key => $errors) {
                // Most payloads call it "userErrors"; some have their own, such as "mediaUserErrors".
                if (is_array($errors) && $errors !== [] && str_ends_with(strtolower((string) $key), 'usererrors')) {
                    throw new UserErrorsException((string) $field, $errors, $data);
                }
            }
        }

        return $data;
    }

    /**
     * Yields every node of a connection, one page at a time.
     *
     * The query must declare $cursor, pass it as "after", and select "nodes" and
     * "pageInfo { hasNextPage endCursor }".
     *
     * @param string $path Where the connection is in "data", for example "products" or "order.lineItems"
     * @param array<string, mixed> $variables
     * @return Generator<int, array>
     * @throws JsonException when the variables cannot be encoded
     */
    public function paginate(string $document, string $path, array $variables = []): Generator
    {
        $cursor = null;
        do {
            $connection = $this->query($document, ['cursor' => $cursor] + $variables);
            foreach (explode('.', $path) as $key) {
                $connection = $connection[$key] ?? null;
            }
            if (!isset($connection['nodes'], $connection['pageInfo']['hasNextPage'])) {
                throw new LogicException("No connection with nodes and pageInfo at \"{$path}\".");
            }

            foreach ($connection['nodes'] as $node) {
                yield $node;
            }

            $previous = $cursor;
            $cursor = $connection['pageInfo']['endCursor'] ?? null;
            $hasNext = $connection['pageInfo']['hasNextPage'];
            if ($hasNext && ($cursor === null || $cursor === $previous)) {
                // Otherwise a query that ignores $cursor would load the first page forever.
                throw new LogicException('The cursor did not move. Does the query use "after: $cursor" and select endCursor?');
            }
        } while ($hasNext);
    }

    /**
     * @param array<string, mixed> $variables
     * @throws JsonException when the variables cannot be encoded
     */
    private function execute(string $document, array $variables, bool $repeatable): array
    {
        $body = json_encode(
            ['query' => $document, 'variables' => (object) $variables],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
        $tokenRenewed = false;

        for ($attempt = 1; ; $attempt++) {
            $this->clock->sleep($this->budget->delayFor($document));
            $retryAfter = null;

            try {
                $token = $this->tokens->token();
            } catch (TransportException|HttpException $exception) {
                // The operation itself was not sent yet, so even a mutation can be tried again.
                $temporary = $exception instanceof TransportException || self::isTemporary($exception->response->status);
                $this->retryOrThrow($exception, $attempt, notRun: $temporary, unclear: false, repeatable: $repeatable);
                $this->clock->sleep($this->retries->backoff($attempt));
                continue;
            }

            $request = new HttpRequest($this->endpoint, [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'X-Shopify-Access-Token' => $token,
            ], $body);

            try {
                $response = $this->transport->send($request);

                if ($response->status === 401 && !$tokenRenewed && $this->tokens->invalidate()) {
                    $tokenRenewed = true;
                    $attempt--;
                    continue;
                }

                $json = $response->json();
                $this->budget->record($document, $json);
                $errors = $json['errors'] ?? null;

                if ($response->status === 200 && empty($errors) && is_array($json['data'] ?? null)) {
                    return $json['data'];
                }

                $throttled = $response->status === 429 || GraphQLException::hasCode($errors, 'THROTTLED');
                // Shopify reports most internal errors with HTTP 200. An unreadable 200 is equally unclear.
                $serverFailed = $response->status >= 500
                    || GraphQLException::hasCode($errors, 'INTERNAL_SERVER_ERROR')
                    || ($response->status === 200 && empty($errors));
                $retryAfter = $response->retryAfter();
                $failure = is_array($errors) && $errors !== []
                    ? new GraphQLException($errors, is_array($json['data'] ?? null) ? $json['data'] : [])
                    : new HttpException('Unexpected response from Shopify', $response);

                if (!$repeatable && self::mutationRan($json)) {
                    throw new OutcomeUnknownException($failure);
                }
            } catch (TransportException $exception) {
                $throttled = false;
                $serverFailed = !$exception->neverSent;
                $failure = $exception;
            }

            $this->retryOrThrow($failure, $attempt, $throttled, $serverFailed, $repeatable);

            if ($retryAfter !== null && $retryAfter > $this->retries->maxRetryAfter) {
                // Let the caller decide, instead of blocking the process for hours.
                throw $failure;
            }

            // After a throttled query the budget knows the exact wait, and delayFor() adds it above.
            $this->clock->sleep($retryAfter ?? $this->retries->backoff($attempt));
        }
    }

    /**
     * @param bool $notRun     Shopify refused to run the operation (throttled)
     * @param bool $unclear    Shopify may have run the operation before it failed
     */
    private function retryOrThrow(
        ShopifyException $failure,
        int $attempt,
        bool $notRun,
        bool $unclear,
        bool $repeatable,
    ): void {
        if ($unclear && !$notRun && !$repeatable) {
            throw new OutcomeUnknownException($failure);
        }

        $temporary = $notRun || $unclear || ($failure instanceof TransportException && $failure->neverSent);
        if (!$temporary || $attempt >= $this->retries->maxAttempts) {
            throw $failure;
        }
    }

    private static function isTemporary(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    /**
     * A mutation can be applied while a field of its response fails, for example because of a missing permission.
     * It ran if it returned a payload, or if the error is somewhere inside its payload.
     */
    private static function mutationRan(?array $json): bool
    {
        $data = $json['data'] ?? null;
        if (!is_array($data)) {
            return false; // The document was refused before anything ran.
        }

        foreach ($data as $payload) {
            if ($payload !== null) {
                return true;
            }
        }

        foreach (is_array($json['errors'] ?? null) ? $json['errors'] : [] as $error) {
            if (is_array($error['path'] ?? null) && count($error['path']) > 1) {
                return true;
            }
        }

        return false;
    }

    private static function containsMutation(string $document): bool
    {
        // Remove block strings, strings and comments, which may contain any text.
        $code = preg_replace('/"""(?:\\\\"""|.)*?"""|"(?:\\\\.|[^"\\\\\n])*"|#[^\n]*/s', ' ', $document) ?? $document;

        return preg_match('/(?:\A|\})[\s,\x{FEFF}]*mutation\b/u', $code) === 1;
    }
}
