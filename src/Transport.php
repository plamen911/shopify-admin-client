<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin;

use Plamen911\ShopifyAdmin\Exception\TransportException;

interface Transport
{
    /** @throws TransportException when no complete HTTP response was received */
    public function send(HttpRequest $request): HttpResponse;
}
