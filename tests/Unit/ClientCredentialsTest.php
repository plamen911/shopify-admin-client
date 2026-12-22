<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Plamen911\ShopifyAdmin\ClientCredentials;
use Plamen911\ShopifyAdmin\Exception\HttpException;
use Plamen911\ShopifyAdmin\HttpResponse;
use Plamen911\ShopifyAdmin\Shop;
use Plamen911\ShopifyAdmin\Tests\Support\FakeClock;
use Plamen911\ShopifyAdmin\Tests\Support\FakeTransport;
use Plamen911\ShopifyAdmin\Tests\Support\Reply;

final class ClientCredentialsTest extends TestCase
{
    public function testKeepsTheTokenAndRenewsItBeforeItExpires(): void
    {
        $clock = new FakeClock();
        $transport = new FakeTransport(
            Reply::json(['access_token' => 'first', 'expires_in' => 86399]),
            Reply::json(['access_token' => 'second', 'expires_in' => 86399]),
        );
        $tokens = $this->tokens($transport, $clock);

        self::assertSame('first', $tokens->token());
        $clock->advance(86000);
        self::assertSame('first', $tokens->token());
        $clock->advance(350);
        self::assertSame('second', $tokens->token());

        self::assertSame('https://test-store.myshopify.com/admin/oauth/access_token', $transport->requests[0]->url);
        self::assertSame('application/x-www-form-urlencoded', $transport->requests[0]->headers['Content-Type']);
        self::assertSame('grant_type=client_credentials&client_id=id&client_secret=s%26cret', $transport->requests[0]->body);
    }

    public function testARefusalDoesNotShowTheSecret(): void
    {
        $tokens = $this->tokens(new FakeTransport(new HttpResponse(400, [], '{"error":"shop_not_permitted"}')), new FakeClock());

        try {
            $tokens->token();
            self::fail('Expected an exception.');
        } catch (HttpException $exception) {
            self::assertStringNotContainsString('s&cret', (string) $exception);
            self::assertStringNotContainsString('s%26cret', (string) $exception);
        }
    }

    private function tokens(FakeTransport $transport, FakeClock $clock): ClientCredentials
    {
        return new ClientCredentials(new Shop('test-store.myshopify.com'), 'id', 's&cret', $transport, $clock);
    }
}
