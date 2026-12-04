<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Exception\AuthException;
use Winglet\Client\Core\Exception\HttpException;
use Winglet\Client\Core\Http\ServiceClient;

/**
 * Gets a bearer token by calling an Identity-compatible session token endpoint.
 *
 * Expected response shape:
 * - token: string
 * - expiresAt: ISO-8601 access-token expiry, or expiresIn: lifetime in seconds
 *
 * The session object may be present for application/session semantics, but its
 * endsAt value is not the expiry of the bearer token.
 *
 * The provider first tries the token endpoint without creating a session. If the
 * endpoint reports that no session exists and auto-create is enabled, it retries
 * once with ?new=true. This avoids unconditional session creation and prevents
 * auth/token loops on applications where automatic session creation is disabled.
 */
final class IdentitySessionTokenProvider implements TokenProviderInterface
{
    public function __construct(
        private readonly ServiceClient $identityClient,
        private readonly string $sessionPath = '/auth/token',
        private readonly ?LoggerInterface $log = null,
        private readonly bool $autoCreateSession = true,
    ) {}

    public function getToken(): AccessToken
    {
        $resp = $this->fetchSessionToken();

        $token = trim((string)($resp['token'] ?? ''));
        if ($token === '') {
            throw new AuthException('Identity session returned empty token');
        }

        $expiresAt = $this->readAccessTokenExpiry($resp);

        return new AccessToken($token, $expiresAt, 'Bearer');
    }

    /** @param array<string,mixed> $response */
    private function readAccessTokenExpiry(array $response): \DateTimeImmutable
    {
        $expiresAtRaw = $response['expiresAt'] ?? null;
        if (is_string($expiresAtRaw) && trim($expiresAtRaw) !== '') {
            try {
                return new \DateTimeImmutable($expiresAtRaw);
            } catch (\Throwable) {
                // Try expiresIn below before failing the response.
            }
        }

        $expiresIn = $this->positiveLifetimeSeconds($response['expiresIn'] ?? null);
        if ($expiresIn !== null) {
            return new \DateTimeImmutable('+' . $expiresIn . ' seconds');
        }

        throw new AuthException(
            'Identity session response is missing valid access-token expiry; expected expiresAt or expiresIn',
        );
    }

    private function positiveLifetimeSeconds(mixed $value): ?int
    {
        if (!is_numeric($value)) {
            return null;
        }

        $seconds = (float) $value;
        if (!is_finite($seconds) || $seconds <= 0) {
            return null;
        }

        return (int) ceil($seconds);
    }

    /** @return array<string,mixed> */
    private function fetchSessionToken(): array
    {
        try {
            return $this->identityClient->getJson($this->buildPath(false));
        } catch (HttpException $e) {
            if (!$this->autoCreateSession || !$this->isMissingSessionStatus($e->statusCode())) {
                throw $e;
            }

            $this->log?->info('Identity session was missing; retrying token endpoint with session auto-create enabled', [
                'status' => $e->statusCode(),
                'path' => $this->sessionPath,
            ]);

            return $this->identityClient->getJson($this->buildPath(true));
        }
    }

    private function isMissingSessionStatus(int $statusCode): bool
    {
        return $statusCode === 404 || $statusCode === 409;
    }

    private function buildPath(bool $new): string
    {
        if (!$new) {
            return $this->sessionPath;
        }

        $separator = str_contains($this->sessionPath, '?') ? '&' : '?';
        return $this->sessionPath . $separator . 'new=true';
    }
}
