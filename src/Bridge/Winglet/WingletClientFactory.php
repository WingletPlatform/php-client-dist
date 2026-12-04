<?php
declare(strict_types=1);

namespace Winglet\Client\Bridge\Winglet;

use Psr\Log\LoggerInterface;
use Winglet\Client\Core\Config\DirectoryTargetConfigRepository;
use Winglet\Client\Core\Factory\ClientFactory;

/**
 * Winglet bridge factory:
 * - loads target configs from /var/www/environment/config/clients by default
 * - stores tokens to /var/www/environment/cache/clients by default
 *
 * Returns WingletServiceClient which maps core exceptions to Winglet framework exceptions.
 *
 * The bridge intentionally avoids a hard dependency to a specific Winglet Core AppContext
 * class so the client library remains usable both inside and outside Winglet.
 */
final class WingletClientFactory
{
    /**
     * @param object $ctx Winglet application context or compatible object.
     */
    public function __construct(
        private readonly object $ctx,
        private readonly string $configDir = '/var/www/environment/config/clients',
        private readonly string $cacheDir = '/var/www/environment/cache/clients',
        private readonly string $extension = 'php',
    ) {}

    public function client(string $targetName): WingletServiceClient
    {
        $repo = new DirectoryTargetConfigRepository($this->configDir, $this->extension);
        $inbound = new WingletInboundBearerProvider($this->ctx);

        $factory = new ClientFactory(
            repo: $repo,
            tokenCacheDir: $this->cacheDir,
            http: null,
            requests: null,
            streams: null,
            log: $this->extractLogger($this->ctx),
            inboundBearer: $inbound,
        );

        return new WingletServiceClient($factory->create($targetName));
    }

    private function extractLogger(object $ctx): ?LoggerInterface
    {
        $log = null;

        if (method_exists($ctx, 'get')) {
            try {
                /** @var mixed $candidate */
                $candidate = $ctx->get(LoggerInterface::class);
                if ($candidate instanceof LoggerInterface) {
                    return $candidate;
                }
            } catch (\Throwable) {
                // Compatible contexts may expose get() but not have a PSR logger binding.
            }
        }

        if (method_exists($ctx, 'logger')) {
            try {
                /** @var mixed $candidate */
                $candidate = $ctx->logger();
                if ($candidate instanceof LoggerInterface) {
                    return $candidate;
                }
            } catch (\Throwable) {
                // Fall back to property-based compatibility below.
            }
        }

        if (property_exists($ctx, 'log')) {
            /** @var mixed $log */
            $log = $ctx->log;
        }

        return $log instanceof LoggerInterface ? $log : null;
    }
}
