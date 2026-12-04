<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http\Middleware;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Winglet\Client\Core\Auth\InboundBearerProviderInterface;
use Winglet\Client\Core\Auth\TokenProviderInterface;
use Winglet\Client\Core\Http\MiddlewareInterface;

final class AuthMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ?TokenProviderInterface $serviceTokenProvider,
        private readonly bool $forwardInboundBearer = false,
        private readonly ?InboundBearerProviderInterface $inboundBearer = null,
    ) {}

    public function handle(RequestInterface $request, callable $next): ResponseInterface
    {
        // Do not overwrite explicit Authorization
        if ($request->hasHeader('Authorization')) {
            return $next($request);
        }

        if ($this->forwardInboundBearer && $this->inboundBearer) {
            $token = $this->inboundBearer->inboundBearerToken();
            if ($token !== null && trim($token) !== '') {
                return $next($request->withHeader('Authorization', 'Bearer ' . trim($token)));
            }
        }

        if ($this->serviceTokenProvider) {
            $t = $this->serviceTokenProvider->getToken();
            return $next($request->withHeader('Authorization', $t->type . ' ' . $t->token));
        }

        return $next($request);
    }
}
