<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

/**
 * Allows bridging frameworks (like Winglet) to expose inbound bearer token.
 */
interface InboundBearerProviderInterface
{
    public function inboundBearerToken(): ?string;
}
