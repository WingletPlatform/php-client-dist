<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Factory;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Auth\CachedTokenProvider;
use Winglet\Client\Core\Auth\FileTokenCache;
use Winglet\Client\Core\Auth\IdentitySessionTokenProvider;
use Winglet\Client\Core\Auth\InboundBearerProviderInterface;
use Winglet\Client\Core\Auth\ServiceTokenProvider;
use Winglet\Client\Core\Auth\StaticBearerTokenProvider;
use Winglet\Client\Core\Auth\TokenProviderInterface;
use Winglet\Client\Core\Config\TargetConfig;
use Winglet\Client\Core\Config\TargetConfigRepositoryInterface;
use Winglet\Client\Core\Exception\ConfigurationException;
use Winglet\Client\Core\Http\CurlHttpClient;
use Winglet\Client\Core\Http\Middleware\ApiKeyMiddleware;
use Winglet\Client\Core\Http\Middleware\AuthMiddleware;
use Winglet\Client\Core\Http\ServiceClient;

/**
 * Creates configured ServiceClient instances for targets.
 */
final class ClientFactory
{
    private FileTokenCache $tokenCache;

    public function __construct(
        private readonly TargetConfigRepositoryInterface $repo,
        string $tokenCacheDir = '/var/www/environment/cache/clients',
        private readonly ?ClientInterface $http = null,
        private readonly ?RequestFactoryInterface $requests = null,
        private readonly ?StreamFactoryInterface $streams = null,
        private readonly ?LoggerInterface $log = null,
        private readonly ?InboundBearerProviderInterface $inboundBearer = null,
        private readonly bool $tlsVerifyDefault = true,
    ) {
        $this->tokenCache = new FileTokenCache($tokenCacheDir);
    }

    public function create(string $targetName): ServiceClient
    {
        $cfg = $this->repo->get($targetName);

        $http = $this->http ?? new CurlHttpClient(
            $cfg->connectTimeoutSeconds(),
            $cfg->requestTimeoutSeconds(),
            $this->tlsVerifyDefault,
        );

        // configure mTLS if requested and supported
        $auth = $cfg->auth();
        if (($auth['mode'] ?? null) === 'mtls' && $http instanceof CurlHttpClient) {
            $mtls = is_array($auth['mtls'] ?? null) ? $auth['mtls'] : [];
            $http = $http->withMtls(
                isset($mtls['cert_path']) ? (string)$mtls['cert_path'] : null,
                isset($mtls['key_path']) ? (string)$mtls['key_path'] : null,
                isset($mtls['passphrase']) ? (string)$mtls['passphrase'] : null,
            );
        }

        $requests = $this->requests ?? new \Winglet\Client\Core\Psr17\HttpFactory();
        $streams  = $this->streams  ?? $requests; // HttpFactory implements StreamFactoryInterface too

        $client = new ServiceClient($cfg, $http, $requests, $streams, $this->log);

        // global headers + auth middleware
        $client = $this->applyAuth($targetName, $cfg, $client);

        return $client;
    }

    private function applyAuth(string $targetName, TargetConfig $cfg, ServiceClient $client): ServiceClient
    {
        $auth = $cfg->auth();
        $mode = (string)($auth['mode'] ?? 'none');

        // optional API key header (can be used alone or in composite; we support 'api_key' as mode)
        if ($mode === 'api_key') {
            $ak = is_array($auth['api_key'] ?? null) ? $auth['api_key'] : [];
            $header = isset($ak['header']) ? (string)$ak['header'] : 'X-API-Key';
            $value  = isset($ak['value']) ? (string)$ak['value'] : '';
            if ($value === '') {
                throw new ConfigurationException("api_key auth requires api_key.value for target {$targetName}");
            }
            $client = $client->withMiddleware(new ApiKeyMiddleware($header, $value));
        }

        $forwardInbound = (bool)($auth['forward_inbound_bearer'] ?? false) || $mode === 'forward_inbound_bearer';

        $serviceTokenProvider = $this->buildTokenProvider($targetName, $cfg);

        if ($forwardInbound || $serviceTokenProvider !== null) {
            $client = $client->withMiddleware(new AuthMiddleware($serviceTokenProvider, $forwardInbound, $this->inboundBearer));
        }

        return $client;
    }

    private function buildTokenProvider(string $targetName, TargetConfig $cfg): ?TokenProviderInterface
    {
        $auth = $cfg->auth();
        $mode = (string)($auth['mode'] ?? 'none');

        if ($mode === 'none' || $mode === 'api_key' || $mode === 'mtls' || $mode === 'local' || $mode === 'forward_inbound_bearer') {
            // no bearer token provider by default
            return null;
        }

        if ($mode === 'static_bearer') {
            $token = isset($auth['static_bearer']) ? (string)$auth['static_bearer'] : '';
            $inner = new StaticBearerTokenProvider($token);
            return new CachedTokenProvider($targetName, $inner, $this->tokenCache, $this->log);
        }


        if ($mode === 'service_token') {
            $st = $this->serviceTokenOptions($auth);
            $tokenUrl = isset($st['token_url']) ? (string) $st['token_url'] : '';
            $clientId = isset($st['client_id']) ? (string) $st['client_id'] : '';
            $clientSecret = isset($st['client_secret']) ? (string) $st['client_secret'] : '';
            if (trim($tokenUrl) === '' || trim($clientId) === '' || trim($clientSecret) === '') {
                throw new ConfigurationException("service_token auth requires token_url, client_id and client_secret for target {$targetName}");
            }

            $tokenHttp = $this->http ?? new CurlHttpClient(
                $cfg->connectTimeoutSeconds(),
                $cfg->requestTimeoutSeconds(),
                $this->tlsVerifyDefault,
            );
            $tokenRequests = $this->requests ?? new \Winglet\Client\Core\Psr17\HttpFactory();
            $tokenStreams = $this->streams ?? $tokenRequests;

            $inner = new ServiceTokenProvider(
                $tokenHttp,
                $tokenRequests,
                $tokenStreams,
                $tokenUrl,
                $clientId,
                $clientSecret,
                is_array($st['headers'] ?? null) ? array_map('strval', $st['headers']) : [],
                $this->log,
            );

            return new CachedTokenProvider($targetName, $inner, $this->tokenCache, $this->log);
        }

        if ($mode === 'identity_session') {
            $is = is_array($auth['identity_session'] ?? null) ? $auth['identity_session'] : [];
            $identityBaseUrl = isset($is['identity_base_url']) ? (string)$is['identity_base_url'] : null;
            if ($identityBaseUrl === null || trim($identityBaseUrl) === '') {
                throw new ConfigurationException("identity_session auth requires auth.identity_session.identity_base_url for target {$targetName}");
            }
            $sessionPath = isset($is['session_path']) ? (string)$is['session_path'] : '/auth/token';
            $autoCreateSession = (bool)($is['auto_create_session'] ?? true);

            $identityTargetCfg = TargetConfig::fromArray([
                'base_url' => rtrim($identityBaseUrl, '/'),
                'headers' => is_array($is['headers'] ?? null) ? $is['headers'] : [],
                'timeouts' => [
                    'connect' => $cfg->connectTimeoutSeconds(),
                    'request' => $cfg->requestTimeoutSeconds(),
                ],
                'retry' => [
                    'attempts' => $cfg->retryAttempts(),
                    'backoff_seconds' => $cfg->retryBackoffSeconds(),
                ],
                'auth' => ['mode' => 'none'],
            ]);

            $http = $this->http ?? new CurlHttpClient(
                $identityTargetCfg->connectTimeoutSeconds(),
                $identityTargetCfg->requestTimeoutSeconds(),
                $this->tlsVerifyDefault,
            );
            $requests = $this->requests ?? new \Winglet\Client\Core\Psr17\HttpFactory();
            $streams  = $this->streams  ?? $requests;

            $identityClient = new ServiceClient($identityTargetCfg, $http, $requests, $streams, $this->log);
            $inner = new IdentitySessionTokenProvider($identityClient, $sessionPath, $this->log, $autoCreateSession);

            return new CachedTokenProvider($targetName, $inner, $this->tokenCache, $this->log);
        }

        throw new ConfigurationException("Unsupported auth.mode '{$mode}' for target {$targetName}");
    }

    /**
     * @param array<string,mixed> $auth
     * @return array<string,mixed>
     */
    private function serviceTokenOptions(array $auth): array
    {
        $nested = is_array($auth['service_token'] ?? null) ? $auth['service_token'] : [];

        // Prefer the documented nested form, but accept the flat form to make
        // target configs concise for generic clients.
        return array_merge(
            [
                'token_url' => $auth['token_url'] ?? null,
                'client_id' => $auth['client_id'] ?? null,
                'client_secret' => $auth['client_secret'] ?? null,
                'headers' => $auth['headers'] ?? null,
            ],
            $nested,
        );
    }
}
