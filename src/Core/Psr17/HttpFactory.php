<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr17;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;
use Winglet\Client\Core\Psr7\Request;
use Winglet\Client\Core\Psr7\Response;
use Winglet\Client\Core\Psr7\Stream;
use Winglet\Client\Core\Psr7\Uri;

final class HttpFactory implements RequestFactoryInterface, ResponseFactoryInterface, StreamFactoryInterface, UriFactoryInterface
{
    public function createRequest(string $method, $uri): RequestInterface
    {
        $u = $uri instanceof UriInterface ? $uri : new Uri((string)$uri);
        return new Request($method, $u);
    }

    public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
    {
        return (new Response($code))->withStatus($code, $reasonPhrase);
    }

    public function createStream(string $content = ''): StreamInterface
    {
        return Stream::fromString($content);
    }

    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        $r = fopen($filename, $mode);
        if ($r === false) {
            throw new \RuntimeException('Unable to open file stream: ' . $filename);
        }
        return new Stream($r);
    }

    public function createStreamFromResource($resource): StreamInterface
    {
        return new Stream($resource);
    }

    public function createUri(string $uri = ''): UriInterface
    {
        return new Uri($uri);
    }
}
