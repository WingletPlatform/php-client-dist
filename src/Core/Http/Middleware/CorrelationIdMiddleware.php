<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http\Middleware;

use Closure;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Winglet\Client\Core\Http\MiddlewareInterface;

final class CorrelationIdMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly string $headerName = 'X-Correlation-Id',
        ?callable $idGenerator = null,
    ) {
        $this->idGenerator = $idGenerator !== null ? Closure::fromCallable($idGenerator) : null;
    }

    private readonly ?Closure $idGenerator;

    public function handle(RequestInterface $request, callable $next): ResponseInterface
    {
        if (!$request->hasHeader($this->headerName)) {
            $gen = $this->idGenerator ?? fn() => bin2hex(random_bytes(16));
            $request = $request->withHeader($this->headerName, (string)$gen());
        }
        return $next($request);
    }
}
