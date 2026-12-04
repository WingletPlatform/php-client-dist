<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Config;

interface TargetConfigRepositoryInterface
{
    public function has(string $target): bool;

    public function get(string $target): TargetConfig;
}
