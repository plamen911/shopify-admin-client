<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use Plamen911\ShopifyAdmin\Exception\TransportException;

final class CurlTransport implements Transport
{
    /** With these errors the request cannot have reached Shopify, so repeating it is always safe. */
    private const NEVER_SENT = [CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT];

    public function __construct(
        private readonly int $connectTimeout = 5,
        private readonly int $timeout = 30,
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = "{$name}: {$value}";
        }

        $responseHeaders = [];
        $curl = curl_init($request->url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $request->body,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            // A redirect could carry the access token to another host.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    // A new header block, e.g. after "100 Continue" or a proxy's reply.
                    $responseHeaders = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);

        $body = curl_exec($curl);
        if (!is_string($body)) {
            throw new TransportException(
                'Request to Shopify failed: ' . curl_error($curl),
                neverSent: in_array(curl_errno($curl), self::NEVER_SENT, true),
            );
        }

        return new HttpResponse((int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }
}
