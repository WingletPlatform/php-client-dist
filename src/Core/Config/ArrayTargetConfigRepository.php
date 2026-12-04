<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Config;

use Winglet\Client\Core\Exception\ConfigurationException;

final class ArrayTargetConfigRepository implements TargetConfigRepositoryInterface
{
    /** @var array<string, TargetConfig> */
    private array $targets = [];

    /** @param array<string, array<string,mixed>|TargetConfig> $targets */
    public function __construct(array $targets)
    {
        foreach ($targets as $name => $cfg) {
            $this->targets[$name] = $cfg instanceof TargetConfig ? $cfg : TargetConfig::fromArray($cfg);
        }
    }

    public function has(string $target): bool
    {
        return isset($this->targets[$target]);
    }

    public function get(string $target): TargetConfig
    {
        if (!isset($this->targets[$target])) {
            throw new ConfigurationException("Target config not found: {$target}");
        }
        return $this->targets[$target];
    }
}
