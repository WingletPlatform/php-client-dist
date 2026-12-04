<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Http;

final class RequestOptions
{
    public function __construct(
        public readonly ?float $connectTimeoutSeconds = null,
        public readonly ?float $requestTimeoutSeconds = null,
        public readonly ?int $retryAttempts = null,
        public readonly ?float $retryBackoffSeconds = null,
        /** @var array<string,string>|null */
        public readonly ?array $headers = null,
        public readonly ?bool $asUser = null, // for bridges, optional
    ) {}

    public static function defaults(): self { return new self(); }
}
