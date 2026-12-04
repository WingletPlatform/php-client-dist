<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr7;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

final class Request implements RequestInterface
{
    use MessageTrait;

    private string $method;
    private UriInterface $uri;
    private ?StreamInterface $body = null;
    private string $requestTarget = '';

    public function __construct(string $method, UriInterface $uri)
    {
        $this->method = strtoupper($method);
        $this->uri = $uri;
    }

    public function getRequestTarget(): string
    {
        if ($this->requestTarget !== '') return $this->requestTarget;
        $t = $this->uri->getPath();
        if ($t === '') $t = '/';
        $q = $this->uri->getQuery();
        return $q !== '' ? $t . '?' . $q : $t;
    }

    public function withRequestTarget(string $requestTarget): RequestInterface
    {
        $c = clone $this;
        $c->requestTarget = $requestTarget;
        return $c;
    }

    public function getMethod(): string { return $this->method; }

    public function withMethod(string $method): RequestInterface
    {
        $c = clone $this;
        $c->method = strtoupper($method);
        return $c;
    }

    public function getUri(): UriInterface { return $this->uri; }

    public function withUri(UriInterface $uri, bool $preserveHost = false): RequestInterface
    {
        $c = clone $this;
        $c->uri = $uri;
        if (!$preserveHost && $uri->getHost() !== '') {
            $c = $c->withHeader('Host', $uri->getHost());
        }
        return $c;
    }

    public function getBody(): StreamInterface
    {
        return $this->body ??= Stream::fromString('');
    }

    public function withBody(StreamInterface $body): RequestInterface
    {
        $c = clone $this;
        $c->body = $body;
        return $c;
    }
}
