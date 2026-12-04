<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Auth;

use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Exception\AuthException;

/**
 * Wraps another provider and caches token on disk.
 * Refreshes 5 minutes before expiry, uses lock to avoid simultaneous refresh.
 * Keeps old token until it's expired if refresh fails.
 */
final class CachedTokenProvider implements TokenProviderInterface
{
    public function __construct(
        private readonly string $targetName,
        private readonly TokenProviderInterface $inner,
        private readonly FileTokenCache $cache,
        private readonly ?LoggerInterface $log = null,
        private readonly int $refreshSkewSeconds = 300, // 5 minutes
    ) {}

    public function getToken(): AccessToken
    {
        return $this->cache->withLock($this->targetName, function () {
            $cached = $this->cache->read($this->targetName);

            if ($cached instanceof AccessToken && !$cached->isExpired($this->refreshSkewSeconds)) {
                return $cached;
            }

            // try refresh
            try {
                $fresh = $this->inner->getToken();
                $this->cache->write($this->targetName, $fresh);
                return $fresh;
            } catch (\Throwable $e) {
                $this->log?->warning('Token refresh failed', [
                    'target' => $this->targetName,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);

                // keep old until actual expiry
                if ($cached instanceof AccessToken && !$cached->isExpired(0)) {
                    return $cached;
                }

                throw $e instanceof AuthException
                    ? $e
                    : new AuthException('Token refresh failed and no usable cached token exists', 0, $e);
            }
        });
    }
}
