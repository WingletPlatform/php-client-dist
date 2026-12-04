<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http\Middleware;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Http\MiddlewareInterface;

/**
 * Retries network failures and transient responses (429, 502, 503, 504) for idempotent methods by default.
 * Exponential backoff starting at baseBackoffSeconds with jitter.
 */
final class RetryMiddleware implements MiddlewareInterface
{
    /** @var array<int,bool> */
    private array $retryStatus = [429=>true, 502=>true, 503=>true, 504=>true];

    /** @var array<string,bool> */
    private array $idempotent = ['GET'=>true,'HEAD'=>true,'PUT'=>true,'DELETE'=>true,'OPTIONS'=>true];

    /** @var array<string,bool> */
    private array $skipPathPrefixes;

    public function __construct(
        private readonly int $attempts = 3,
        private readonly float $baseBackoffSeconds = 3.0,
        private readonly ?LoggerInterface $log = null,
        array $skipPathPrefixes = ['/auth/token', '/auth/login'],
    ) {
        $this->skipPathPrefixes = [];
        foreach ($skipPathPrefixes as $prefix) {
            $prefix = '/' . ltrim((string)$prefix, '/');
            if ($prefix !== '/') {
                $this->skipPathPrefixes[$prefix] = true;
            }
        }
    }

    public function handle(RequestInterface $request, callable $next): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        $canRetry = ($this->idempotent[$method] ?? false) && !$this->isSkippedPath($request);

        $max = max(1, $this->attempts);
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $next($request);
            } catch (\Throwable $e) {
                if (!$canRetry || $attempt >= $max) {
                    throw $e;
                }

                $this->log?->warning('Retrying after transport error', [
                    'attempt' => $attempt,
                    'method' => $method,
                    'url' => (string)$request->getUri(),
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);

                $this->sleepBackoff($attempt);
                continue;
            }

            $status = $response->getStatusCode();
            $isTransient = isset($this->retryStatus[$status]);

            if (!$canRetry || !$isTransient) {
                return $response;
            }

            if ($attempt >= $max) {
                return $response;
            }

            $this->log?->warning('Retrying after transient HTTP response', [
                'attempt' => $attempt,
                'method' => $method,
                'url' => (string)$request->getUri(),
                'status' => $status,
            ]);

            $this->sleepBackoff($attempt);
        }
    }

    private function isSkippedPath(RequestInterface $request): bool
    {
        $path = $request->getUri()->getPath();

        foreach ($this->skipPathPrefixes as $prefix => $_) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    private function sleepBackoff(int $attempt): void
    {
        $base = max(0.0, $this->baseBackoffSeconds);
        $delay = $base * (2 ** max(0, $attempt - 1));
        $jitter = 0.5 + (random_int(0, 1000) / 1000);
        $sleep = $delay * $jitter;
        usleep((int)round($sleep * 1_000_000));
    }
}
