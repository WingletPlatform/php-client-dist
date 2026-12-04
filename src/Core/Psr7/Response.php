<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr7;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class Response implements ResponseInterface
{
    use MessageTrait;

    private int $statusCode;
    private string $reasonPhrase = '';
    private StreamInterface $body;

    public function __construct(int $statusCode = 200, ?StreamInterface $body = null)
    {
        $this->statusCode = $statusCode;
        $this->body = $body ?? Stream::fromString('');
    }

    public function getStatusCode(): int { return $this->statusCode; }

    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
    {
        $c = clone $this;
        $c->statusCode = $code;
        $c->reasonPhrase = $reasonPhrase;
        return $c;
    }

    public function getReasonPhrase(): string { return $this->reasonPhrase; }

    public function getBody(): StreamInterface { return $this->body; }

    public function withBody(StreamInterface $body): ResponseInterface
    {
        $c = clone $this;
        $c->body = $body;
        return $c;
    }
}
