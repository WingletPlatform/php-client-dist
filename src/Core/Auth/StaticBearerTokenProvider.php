<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

use Winglet\Client\Core\Exception\AuthException;

final class StaticBearerTokenProvider implements TokenProviderInterface
{
    public function __construct(private readonly string $token, ?\DateTimeImmutable $expiresAt = null)
    {
        $this->expiresAt = $expiresAt ?? (new \DateTimeImmutable('+10 years'));
    }

    private \DateTimeImmutable $expiresAt;

    public function getToken(): AccessToken
    {
        $t = trim($this->token);
        if ($t === '') {
            throw new AuthException('Static bearer token is empty');
        }
        return new AccessToken($t, $this->expiresAt, 'Bearer');
    }
}
