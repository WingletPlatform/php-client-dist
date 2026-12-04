<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Exception;

final class HttpException extends ClientException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
        private readonly string $method,
        private readonly string $url,
        private readonly ?string $responseBody = null,
        private readonly ?string $requestId = null,
        ?\Throwable $previous = null,
        array $context = [],
    ) {
        parent::__construct($message, $statusCode, $previous, $context);
    }

    public function statusCode(): int { return $this->statusCode; }
    public function method(): string { return $this->method; }
    public function url(): string { return $this->url; }
    public function responseBody(): ?string { return $this->responseBody; }
    public function requestId(): ?string { return $this->requestId; }
}
