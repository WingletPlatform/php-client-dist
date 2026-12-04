<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

final class AccessToken
{
    public function __construct(
        public readonly string $token,
        public readonly \DateTimeImmutable $expiresAt,
        public readonly string $type = 'Bearer',
    ) {}

    public function isExpired(int $skewSeconds = 0): bool
    {
        $now = new \DateTimeImmutable();
        return $this->expiresAt->getTimestamp() <= ($now->getTimestamp() + $skewSeconds);
    }
}
