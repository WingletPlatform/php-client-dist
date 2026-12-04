<?php
declare(strict_types=1);

namespace Winglet\Client\Bridge\Winglet;

use Winglet\Client\Core\Auth\InboundBearerProviderInterface;

/**
 * Reads forwarded inbound bearer token from a Winglet app context object when available.
 *
 * The bridge intentionally avoids a hard dependency to a specific Winglet Core AppContext
 * class so this package can stay installable and IDE-friendly also outside Winglet Core.
 */
final class WingletInboundBearerProvider implements InboundBearerProviderInterface
{
    /**
     * @param object $ctx Winglet application context or compatible object.
     */
    public function __construct(private readonly object $ctx) {}

    public function inboundBearerToken(): ?string
    {
        $token = null;

        if (property_exists($this->ctx, 'bearerToken')) {
            /** @var mixed $token */
            $token = $this->ctx->bearerToken;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }
}
