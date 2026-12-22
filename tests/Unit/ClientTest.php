<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\Client;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Exception\GraphQLException;
use Plamen911\ShopifyAdmin\Exception\HttpException;
use Plamen911\ShopifyAdmin\Exception\OutcomeUnknownException;
use Plamen911\ShopifyAdmin\Exception\TransportException;
use Plamen911\ShopifyAdmin\Exception\UserErrorsException;
use Plamen911\ShopifyAdmin\HttpResponse;
use Plamen911\ShopifyAdmin\RetryPolicy;
use Plamen911\ShopifyAdmin\Shop;
use Plamen911\ShopifyAdmin\StaticToken;
use Plamen911\ShopifyAdmin\Tests\Support\FakeClock;
use Plamen911\ShopifyAdmin\Tests\Support\FakeTransport;
use Plamen911\ShopifyAdmin\Tests\Support\Reply;
use Plamen911\ShopifyAdmin\TokenProvider;

final class ClientTest extends TestCase
{
    private const QUERY = '{ shop { name } }';
    private const MUTATION = 'mutation { productDelete(input: {id: "1"}) { deletedProductId } }';

    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
    }

    private function client(FakeTransport $transport, int $attempts = 5, ?TokenProvider $tokens = null): Client
    {
        return new Client(
            new Shop('test-store.myshopify.com'),
            $tokens ?? new StaticToken('secret-token'),
            $transport,
            new RetryPolicy($attempts, random: static fn (): float => 1.0),
            $this->clock,
        );
    }

    private function credentials(FakeTransport $transport): ClientCredentials
    {
        return new ClientCredentials(new Shop('test-store.myshopify.com'), 'id', 'secret', $transport, $this->clock);
    }

    public function testSendsTheExactRequestShopifyExpects(): void
    {
        $transport = new FakeTransport(Reply::data(['shop' => ['name' => 'Lab']]));

        $data = $this->client($transport)->query('query($id: ID!) { product(id: $id) { id } }', ['id' => 'gid://shopify/Product/1']);

        self::assertSame(['shop' => ['name' => 'Lab']], $data);
        $request = $transport->requests[0];
        self::assertSame('https://test-store.myshopify.com/admin/api/2026-10/graphql.json', $request->url);
        self::assertSame('application/json', $request->headers['Content-Type']);
        self::assertSame('secret-token', $request->headers['X-Shopify-Access-Token']);
        self::assertSame(
            '{"query":"query($id: ID!) { product(id: $id) { id } }","variables":{"id":"gid://shopify/Product/1"}}',
            $request->body,
        );
    }

    public function testEmptyVariablesAreSentAsAnObject(): void
    {
        $transport = new FakeTransport(Reply::data([]));
        $this->client($transport)->query(self::QUERY);

        self::assertStringContainsString('"variables":{}', $transport->requests[0]->body);
    }

    public function testThrottledQueryWaitsUntilTheBucketHoldsItsCost(): void
    {
        // Needs 500 points, has 100, restores 100 per second: 4 seconds in total.
        $transport = new FakeTransport(Reply::throttled(500, 100, 100), Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport)->query(self::QUERY));
        self::assertEqualsWithDelta(4.0, array_sum($this->clock->sleeps), 0.001);
    }

    public function testThrottledMutationIsRetriedBecauseShopifyDidNotRunIt(): void
    {
        $transport = new FakeTransport(Reply::throttled(), Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport)->mutate(self::MUTATION));
        self::assertCount(2, $transport->requests);
    }

    public function testRetryAfterReplacesTheBackoff(): void
    {
        $transport = new FakeTransport(
            Reply::json(['errors' => 'Too many requests'], 429, ['retry-after' => '7']),
            Reply::data([]),
        );
        $this->client($transport)->query(self::QUERY);

        self::assertSame([7.0], $this->clock->sleeps);
    }

    /** @return iterable<string, array{HttpResponse|TransportException}> */
    public static function unclearFailures(): iterable
    {
        yield 'timeout' => [new TransportException('Timed out')];
        yield 'HTTP 502 with an HTML page' => [new HttpResponse(502, [], '<html>Bad gateway</html>')];
        yield 'internal error with HTTP 200' => [Reply::error('INTERNAL_SERVER_ERROR')];
        yield 'HTTP 200 with a cut-off body' => [new HttpResponse(200, [], '{"data":')];
    }

    #[DataProvider('unclearFailures')]
    public function testQueryIsRetriedAfterAnUnclearFailure(HttpResponse|TransportException $failure): void
    {
        $transport = new FakeTransport($failure, Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport)->query(self::QUERY));
    }

    #[DataProvider('unclearFailures')]
    public function testMutationIsNotRepeatedAfterAnUnclearFailure(HttpResponse|TransportException $failure): void
    {
        $transport = new FakeTransport($failure);

        try {
            $this->client($transport)->mutate(self::MUTATION);
            self::fail('Expected an exception.');
        } catch (OutcomeUnknownException) {
            self::assertCount(1, $transport->requests);
        }
    }

    #[DataProvider('unclearFailures')]
    public function testRepeatableMutationIsRetried(HttpResponse|TransportException $failure): void
    {
        $transport = new FakeTransport($failure, Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport)->mutate(self::MUTATION, repeatable: true));
    }

    /** @return iterable<string, array{array<mixed>}> */
    public static function responsesOfMutationsThatRan(): iterable
    {
        $error = static fn (array $path): array => [[
            'message' => 'Access denied',
            'path' => $path,
            'extensions' => ['code' => 'ACCESS_DENIED'],
        ]];

        yield 'payload with one failed field' => [[
            'data' => ['productUpdate' => ['product' => null, 'userErrors' => []]],
            'errors' => $error(['productUpdate', 'product', 'inventory']),
        ]];
        yield 'whole payload lost because of a failed field' => [[
            'data' => ['productUpdate' => null],
            'errors' => $error(['productUpdate', 'product', 'inventory']),
        ]];
    }

    /** @param array<mixed> $response */
    #[DataProvider('responsesOfMutationsThatRan')]
    public function testMutationThatRanIsNotReportedAsAPlainFailure(array $response): void
    {
        try {
            $this->client(new FakeTransport(Reply::json($response)))->mutate(self::MUTATION);
            self::fail('Expected an exception.');
        } catch (OutcomeUnknownException $exception) {
            $previous = $exception->getPrevious();
            self::assertInstanceOf(GraphQLException::class, $previous);
            self::assertSame($response['data'], $previous->data);
        }
    }

    public function testRefusedMutationIsAPlainFailure(): void
    {
        $transport = new FakeTransport(Reply::json([
            'data' => ['productUpdate' => null],
            'errors' => [['message' => 'Access denied', 'path' => ['productUpdate'], 'extensions' => ['code' => 'ACCESS_DENIED']]],
        ]));

        $this->expectException(GraphQLException::class);
        $this->client($transport)->mutate(self::MUTATION);
    }

    public function testDoesNotWaitWhenShopifyAsksForTooLong(): void
    {
        $transport = new FakeTransport(new HttpResponse(429, ['retry-after' => '86400'], ''), Reply::data([]));

        try {
            $this->client($transport)->query(self::QUERY);
            self::fail('Expected an exception.');
        } catch (HttpException $exception) {
            self::assertSame(86400.0, $exception->response->retryAfter());
            self::assertSame([], $this->clock->sleeps);
        }
    }

    /** @return iterable<string, array{HttpResponse|TransportException}> */
    public static function temporaryTokenFailures(): iterable
    {
        yield 'timeout' => [new TransportException('Timed out')];
        yield 'HTTP 503' => [new HttpResponse(503, [], '')];
    }

    #[DataProvider('temporaryTokenFailures')]
    public function testFailedTokenRequestIsRetriedEvenForAMutation(HttpResponse|TransportException $failure): void
    {
        $tokens = $this->credentials(new FakeTransport($failure, Reply::json(['access_token' => 'new', 'expires_in' => 86399])));
        $transport = new FakeTransport(Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport, tokens: $tokens)->mutate(self::MUTATION));
        self::assertSame('new', $transport->requests[0]->headers['X-Shopify-Access-Token']);
    }

    public function testWrongCredentialsAreNotRetried(): void
    {
        $tokenTransport = new FakeTransport(new HttpResponse(400, [], ''));

        try {
            $this->client(new FakeTransport(), tokens: $this->credentials($tokenTransport))->query(self::QUERY);
            self::fail('Expected an exception.');
        } catch (HttpException) {
            self::assertCount(1, $tokenTransport->requests);
        }
    }

    public function testMutationIsRetriedWhenTheConnectionWasNeverMade(): void
    {
        $transport = new FakeTransport(new TransportException('No connection', neverSent: true), Reply::data(['ok' => 1]));

        self::assertSame(['ok' => 1], $this->client($transport)->mutate(self::MUTATION));
    }

    public function testGivesUpAfterTheLastAttempt(): void
    {
        $transport = new FakeTransport(...array_fill(0, 3, new HttpResponse(503, [], '')));

        try {
            $this->client($transport, attempts: 3)->query(self::QUERY);
            self::fail('Expected an exception.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->response->status);
            self::assertCount(3, $transport->requests);
            self::assertSame([1.0, 2.0], $this->clock->sleeps);
        }
    }

    public function testPermanentGraphQLErrorIsNotRetried(): void
    {
        $transport = new FakeTransport(Reply::error('MAX_COST_EXCEEDED'));

        $this->expectException(GraphQLException::class);
        $this->client($transport)->query(self::QUERY);
    }

    public function testWaitsBeforeAQueryThatWouldBeThrottled(): void
    {
        // The first response says: this document costs 300 and only 50 points are left.
        $transport = new FakeTransport(Reply::data([], 300, 50, 100), Reply::data([], 300, 0, 100));
        $client = $this->client($transport);

        $client->query(self::QUERY);
        $this->clock->advance(1.0); // 100 points come back, 150 are still missing
        $client->query(self::QUERY);

        self::assertCount(1, $this->clock->sleeps);
        self::assertEqualsWithDelta(1.5, $this->clock->sleeps[0], 0.001);
    }

    public function testDoesNotWaitWhenTheBucketHasEnough(): void
    {
        $transport = new FakeTransport(Reply::data([], 300, 400), Reply::data([], 300, 100));
        $client = $this->client($transport);
        $client->query(self::QUERY);
        $client->query(self::QUERY);

        self::assertSame([], $this->clock->sleeps);
    }

    public function testUserErrorsBecomeAnException(): void
    {
        $transport = new FakeTransport(Reply::data(['productUpdate' => [
            'product' => null,
            'userErrors' => [['field' => ['title'], 'message' => "Title can't be blank"]],
        ]]));

        try {
            $this->client($transport)->mutate(self::MUTATION);
            self::fail('Expected an exception.');
        } catch (UserErrorsException $exception) {
            self::assertSame('productUpdate', $exception->field);
            self::assertSame("Title can't be blank", $exception->userErrors[0]['message']);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function mutationDocuments(): iterable
    {
        yield 'plain' => [self::MUTATION];
        yield 'after a comment' => ["# note\nmutation X { a }"];
        yield 'after a fragment' => ["fragment F on Product { id }\nmutation X { a }"];
    }

    #[DataProvider('mutationDocuments')]
    public function testQueryRefusesMutations(string $document): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(new FakeTransport())->query($document);
    }

    public function testQueryMayMentionTheWordMutation(): void
    {
        $transport = new FakeTransport(Reply::data([]));
        $this->client($transport)->query("# } mutation\n{ products(query: \"} mutation\", first: 1) { nodes { id } } }");

        self::assertCount(1, $transport->requests);
    }

    public function testPaginatesWithTheCursorOfThePreviousPage(): void
    {
        $page = static fn (array $ids, bool $more, ?string $cursor): HttpResponse => Reply::data(['products' => [
            'nodes' => array_map(static fn (int $id): array => ['id' => $id], $ids),
            'pageInfo' => ['hasNextPage' => $more, 'endCursor' => $cursor],
        ]]);
        $transport = new FakeTransport($page([1, 2], true, 'abc'), $page([3], false, 'def'));

        $nodes = iterator_to_array($this->client($transport)->paginate('query($cursor: String) { ... }', 'products'));

        self::assertSame([['id' => 1], ['id' => 2], ['id' => 3]], $nodes);
        self::assertStringContainsString('"cursor":null', $transport->requests[0]->body);
        self::assertStringContainsString('"cursor":"abc"', $transport->requests[1]->body);
    }

    public function testPaginationStopsWhenTheCursorDoesNotMove(): void
    {
        $page = Reply::data(['products' => ['nodes' => [], 'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'abc']]]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cursor did not move');
        iterator_to_array($this->client(new FakeTransport($page, $page))->paginate('{ ... }', 'products'));
    }

    public function testRenewsTheTokenOnceAfter401(): void
    {
        $tokens = new class implements TokenProvider {
            public int $version = 1;

            public function token(): string
            {
                return "token-{$this->version}";
            }

            public function invalidate(): bool
            {
                $this->version++;

                return true;
            }
        };
        $transport = new FakeTransport(new HttpResponse(401, [], ''), new HttpResponse(401, [], ''));

        try {
            $this->client($transport, tokens: $tokens)->query(self::QUERY);
            self::fail('Expected an exception.');
        } catch (HttpException) {
            self::assertCount(2, $transport->requests);
            self::assertSame('token-2', $transport->requests[1]->headers['X-Shopify-Access-Token']);
        }
    }
}
