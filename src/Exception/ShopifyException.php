<?php

declare(strict_types=1);

namespace Plamen911\ShopifyAdmin\Exception;

/** Base class: catch this to catch everything the client throws about a request. */
abstract class ShopifyException extends \RuntimeException
{
}
