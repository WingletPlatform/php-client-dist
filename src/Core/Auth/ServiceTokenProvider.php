<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Exception\AuthException;

/**
 * Gets a bearer token by calling an Identity service-token endpoint.
 *
 * The endpoint contract is intentionally generic so Winglet and non-Winglet
 * service clients can use the same clientId/clientSecret based flow:
 *
 * POST {tokenUrl}
 * {"clientId":"...","clientSecret":"..."}
 *
 * Expected response:
 * {"accessToken":"...","tokenType":"Bearer","expiresIn":900,"expiresAt":"..."}
 *
 * expiresAt/expiresIn describe the access token itself. Session lifetime is
 * intentionally not considered a fallback because it can outlive the JWT.
 */
final class ServiceTokenProvider implements TokenProviderInterface
{
    /** @param array<string,string> $headers */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        private readonly string $tokenUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly array $headers = [],
        private readonly ?LoggerInterface $log = null,
    ) {}

    public function getToken(): AccessToken
    {
        $clientId = trim($this->clientId);
        $clientSecret = trim($this->clientSecret);
        if ($clientId === '' || $clientSecret === '') {
            throw new AuthException('service_token auth requires non-empty client_id and client_secret');
        }

        $json = json_encode([
            'clientId' => $clientId,
            'clientSecret' => $clientSecret,
        ], JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new AuthException('Failed to encode service token request JSON');
        }

        $request = $this->requests->createRequest('POST', $this->tokenUrl)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->streams->createStream($json));

        foreach ($this->headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();

        if ($status < 200 || $status >= 300) {
            $this->log?->warning('Service token endpoint returned non-success response', [
                'status' => $status,
                'token_url' => $this->tokenUrl,
            ]);
            throw new AuthException("Service token endpoint returned HTTP {$status}");
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new AuthException('Service token endpoint returned invalid JSON');
        }

        $token = $this->readToken($data);
        $type = $this->readTokenType($data);
        $expiresAt = $this->readExpiresAt($data);

        if (!$expiresAt instanceof \DateTimeImmutable) {
            throw new AuthException(
                'Service token endpoint returned missing or invalid access-token expiry; expected expiresAt or expiresIn',
            );
        }

        return new AccessToken($token, $expiresAt, $type);
    }

    /** @param array<string,mixed> $data */
    private function readToken(array $data): string
    {
        $rawToken = $data['accessToken'] ?? $data['access_token'] ?? $data['token'] ?? null;
        $token = is_string($rawToken) ? trim($rawToken) : '';
        if ($token === '') {
            throw new AuthException('Service token endpoint returned empty accessToken');
        }

        return $token;
    }

    /** @param array<string,mixed> $data */
    private function readTokenType(array $data): string
    {
        $rawType = $data['tokenType'] ?? $data['token_type'] ?? 'Bearer';
        $type = is_string($rawType) ? trim($rawType) : 'Bearer';

        return $type !== '' ? $type : 'Bearer';
    }

    /** @param array<string,mixed> $data */
    private function readExpiresAt(array $data): ?\DateTimeImmutable
    {
        $topLevelExpiry = $data['expiresAt'] ?? null;
        if (is_string($topLevelExpiry) && trim($topLevelExpiry) !== '') {
            try {
                return new \DateTimeImmutable($topLevelExpiry);
            } catch (\Throwable) {
                // Try expiresIn below before failing the response.
            }
        }

        $expiresIn = $data['expiresIn'] ?? null;
        if (is_numeric($expiresIn)) {
            $seconds = (float) $expiresIn;
            if (is_finite($seconds) && $seconds > 0) {
                return new \DateTimeImmutable('+' . (int) ceil($seconds) . ' seconds');
            }
        }

        return null;
    }
}
