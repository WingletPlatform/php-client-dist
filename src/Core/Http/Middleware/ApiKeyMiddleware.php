<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http\Middleware;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Winglet\Client\Core\Http\MiddlewareInterface;

final class ApiKeyMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $headerName,
        private readonly string $value,
    ) {}

    public function handle(RequestInterface $request, callable $next): ResponseInterface
    {
        if (!$request->hasHeader($this->headerName)) {
            $request = $request->withHeader($this->headerName, $this->value);
        }
        return $next($request);
    }
}
