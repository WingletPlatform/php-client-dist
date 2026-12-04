<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Config\TargetConfig;
use Winglet\Client\Core\Exception\HttpException;
use Winglet\Client\Core\Exception\TransportException;
use Winglet\Client\Core\Exception\ValidationException;
use Winglet\Client\Core\JsonCodec\CodecLimits;
use Winglet\Client\Core\JsonCodec\JsonCodec;
use Winglet\Client\Core\JsonCodec\JsonCodecException;
use Winglet\Client\Core\Http\Middleware\CorrelationIdMiddleware;
use Winglet\Client\Core\Http\Middleware\RetryMiddleware;

final class ServiceClient
{
    /** @var list<MiddlewareInterface> */
    private array $middleware = [];

    public function __construct(
        private readonly TargetConfig $config,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly ?LoggerInterface $log = null,
    ) {
        $this->middleware[] = new CorrelationIdMiddleware();
    }

    public function withMiddleware(MiddlewareInterface $mw): self
    {
        $c = clone $this;
        $c->middleware[] = $mw;
        return $c;
    }

    public function baseUrl(): string { return $this->config->baseUrl(); }

    public function request(string $method, string $path, ?string $body = null, ?RequestOptions $options = null, ?int $maxErrorBodyBytes = null): \Psr\Http\Message\ResponseInterface
    {
        if ($maxErrorBodyBytes !== null && $maxErrorBodyBytes < 1) throw new \InvalidArgumentException('Error body byte limit must be positive.');
        $options ??= RequestOptions::defaults();

        $url = $this->config->baseUrl() . '/' . ltrim($path, '/');
        $req = $this->requests->createRequest($method, $url);

        foreach ($this->config->headers() as $k => $v) {
            $req = $req->withHeader($k, $v);
        }
        if (is_array($options->headers)) {
            foreach ($options->headers as $k => $v) {
                $req = $req->withHeader($k, $v);
            }
        }

        $m = strtoupper($method);
        if ($body !== null && $body !== '' && $m !== 'GET' && $m !== 'HEAD') {
            $req = $req->withBody($this->streams->createStream($body));
        }

        // If our Curl client is used, support timeouts per request.
        $http = $this->http;
        if ($http instanceof CurlHttpClient) {
            $http = $http->withTimeouts(
                $options->connectTimeoutSeconds ?? $this->config->connectTimeoutSeconds(),
                $options->requestTimeoutSeconds ?? $this->config->requestTimeoutSeconds(),
            );
        }

        $attempts = $options->retryAttempts ?? $this->config->retryAttempts();
        $backoff  = $options->retryBackoffSeconds ?? $this->config->retryBackoffSeconds();

        $middleware = $this->middleware;
        if ($attempts > 1) {
            $middleware[] = new RetryMiddleware($attempts, $backoff, $this->log);
        }

        $handler = function($request) use ($http) {
            try {
                return $http->sendRequest($request);
            } catch (\Throwable $e) {
                throw new TransportException('Transport error: ' . $e->getMessage(), 0, $e);
            }
        };

        foreach (array_reverse($middleware) as $mw) {
            $next = $handler;
            $handler = fn($request) => $mw->handle($request, $next);
        }

        $resp = $handler($req);

        if ($resp->getStatusCode() >= 400) {
            $bodyText = $maxErrorBodyBytes === null
                ? (string) $resp->getBody()
                : $this->readErrorBodyWithinLimit($resp, $maxErrorBodyBytes);
            $reqId = $resp->getHeaderLine('X-Request-Id') ?: $resp->getHeaderLine('X-Correlation-Id') ?: null;
            throw new HttpException(
                'HTTP error ' . $resp->getStatusCode(),
                $resp->getStatusCode(),
                $m,
                $url,
                $bodyText,
                $reqId,
            );
        }

        return $resp;
    }

    /** @return array<string,mixed> */
    public function getJson(string $path, ?RequestOptions $options = null): array
    {
        $resp = $this->request('GET', $path, null, $options);
        $raw = (string)$resp->getBody();
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid JSON response');
        }
        return $data;
    }

    /** @param array<string,mixed> $payload @return array<string,mixed> */
    public function postJson(string $path, array $payload, ?RequestOptions $options = null): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $options ??= RequestOptions::defaults();
        $headers = $options->headers ?? [];
        $headers['Content-Type'] = 'application/json';

        $options = new RequestOptions(
            $options->connectTimeoutSeconds,
            $options->requestTimeoutSeconds,
            $options->retryAttempts,
            $options->retryBackoffSeconds,
            $headers,
            $options->asUser,
        );

        $resp = $this->request('POST', $path, $body === false ? '{}' : $body, $options);
        $raw = (string)$resp->getBody();
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('Invalid JSON response');
        }
        return $data;
    }

    /** Decode a schema-owned JSON response without converting exact numbers through float. */
    public function getTypedJson(string $path, array $schema, CodecLimits $limits, ?RequestOptions $options = null): mixed
    {
        $response = $this->request('GET', $path, null, $options, $limits->bodyBytes);
        try {
            return JsonCodec::decodeTyped($this->readLimitedBody($response, $limits), $schema, $limits);
        } catch (JsonCodecException $e) {
            throw new ValidationException('Invalid typed JSON response: ' . $e->getMessage(), 0, $e);
        }
    }

    /** Validate and serialize a typed request before any credential or transport middleware runs. */
    public function postTypedJson(string $path, mixed $payload, array $schema, CodecLimits $limits, ?RequestOptions $options = null): mixed
    {
        try {
            $body = JsonCodec::encodeTyped($payload, $schema, $limits);
        } catch (JsonCodecException $e) {
            throw new ValidationException('Invalid typed JSON request: ' . $e->getMessage(), 0, $e);
        }

        $options = $this->jsonOptions($options);
        $response = $this->request('POST', $path, $body, $options, $limits->bodyBytes);
        try {
            return JsonCodec::decodeTyped($this->readLimitedBody($response, $limits), $schema, $limits);
        } catch (JsonCodecException $e) {
            throw new ValidationException('Invalid typed JSON response: ' . $e->getMessage(), 0, $e);
        }
    }

    private function jsonOptions(?RequestOptions $options): RequestOptions
    {
        $options ??= RequestOptions::defaults();
        $headers = $options->headers ?? [];
        $headers['Content-Type'] = 'application/json';
        return new RequestOptions(
            $options->connectTimeoutSeconds,
            $options->requestTimeoutSeconds,
            $options->retryAttempts,
            $options->retryBackoffSeconds,
            $headers,
            $options->asUser,
        );
    }

    private function readLimitedBody(\Psr\Http\Message\ResponseInterface $response, CodecLimits $limits): string
    {
        $stream = $response->getBody();
        $size = $stream->getSize();
        if ($size !== null && $size > $limits->bodyBytes) throw new ValidationException('Typed JSON response body byte limit exceeded.');
        $contentLength = trim($response->getHeaderLine('Content-Length'));
        if ($contentLength !== '') {
            if (preg_match('/\A[0-9]+\z/D', $contentLength) !== 1) throw new ValidationException('Invalid Content-Length on typed JSON response.');
            $digits = ltrim($contentLength, '0');
            $digits = $digits === '' ? '0' : $digits;
            $limit = (string) $limits->bodyBytes;
            if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
                throw new ValidationException('Typed JSON response body byte limit exceeded.');
            }
        }
        if (!$stream->isReadable()) throw new ValidationException('Typed JSON response stream is not readable.');
        $body = '';
        while (!$stream->eof()) {
            try {
                $chunk = $stream->read(8192);
            } catch (\Throwable $e) {
                throw new ValidationException('Unable to read typed JSON response stream.', 0, $e);
            }
            if ($chunk === '') throw new ValidationException('Typed JSON response stream made no read progress.');
            if (strlen($chunk) > $limits->bodyBytes - strlen($body)) throw new ValidationException('Typed JSON response body byte limit exceeded.');
            $body .= $chunk;
        }
        return $body;
    }

    /** Return a complete bounded error body, or null when it exceeds the limit or cannot be read. */
    private function readErrorBodyWithinLimit(\Psr\Http\Message\ResponseInterface $response, int $maxBytes): ?string
    {
        $stream = $response->getBody();
        $size = $stream->getSize();
        if ($size !== null && $size > $maxBytes) return null;
        $contentLength = trim($response->getHeaderLine('Content-Length'));
        if ($contentLength !== '') {
            if (preg_match('/\A[0-9]+\z/D', $contentLength) !== 1) return null;
            $digits = ltrim($contentLength, '0');
            $digits = $digits === '' ? '0' : $digits;
            $limit = (string) $maxBytes;
            if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) return null;
        }
        if (!$stream->isReadable()) return null;
        $body = '';
        while (!$stream->eof()) {
            try {
                $chunk = $stream->read(min(8192, $maxBytes - strlen($body) + 1));
            } catch (\Throwable) {
                return null;
            }
            if ($chunk === '' || strlen($chunk) > $maxBytes - strlen($body)) return null;
            $body .= $chunk;
        }
        return $body;
    }
}
