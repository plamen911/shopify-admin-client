<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use Plamen911\ShopifyAdmin\Exception\HttpException;

/**
 * Exchanges a Dev Dashboard app's client ID and secret for a short-lived access token.
 * Works only for an app and a store in the same Shopify organization.
 */
final class ClientCredentials implements TokenProvider
{
    /** Renew a little early, so a token does not expire while a request is on its way. */
    private const RENEW_BEFORE_EXPIRY = 60.0;

    private ?string $token = null;
    private float $expiresAt = 0.0;

    public function __construct(
        private readonly Shop $shop,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        private readonly Transport $transport = new CurlTransport(),
        private readonly Clock $clock = new SystemClock(),
    ) {
    }

    public function token(): string
    {
        if ($this->token !== null && $this->clock->now() < $this->expiresAt) {
            return $this->token;
        }

        $response = $this->transport->send(new HttpRequest(
            $this->shop->url('/admin/oauth/access_token'),
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'],
            http_build_query([
                'grant_type' => 'client_credentials',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ]),
        ));

        $json = $response->json();
        $token = $json['access_token'] ?? null;
        if ($response->status !== 200 || !is_string($token) || $token === '') {
            throw new HttpException('Shopify refused the client credentials', $response);
        }

        $this->expiresAt = $this->clock->now() + (float) ($json['expires_in'] ?? 0) - self::RENEW_BEFORE_EXPIRY;

        return $this->token = $token;
    }

    public function invalidate(): bool
    {
        $this->token = null;

        return true;
    }
}
