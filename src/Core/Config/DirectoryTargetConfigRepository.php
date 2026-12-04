<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Config;

use Winglet\Client\Core\Exception\ConfigurationException;

final class DirectoryTargetConfigRepository implements TargetConfigRepositoryInterface
{
    public function __construct(
        private readonly string $dir,
        private readonly string $extension = 'php',
    ) {}

    public function has(string $target): bool
    {
        return is_file($this->pathFor($target));
    }

    private function pathFor(string $target): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '', $target) ?: $target;
        return rtrim($this->dir, '/') . '/' . $safe . '.' . $this->extension;
    }

    public function get(string $target): TargetConfig
    {
        $path = $this->pathFor($target);
        if (!is_file($path)) {
            throw new ConfigurationException("Target config not found: {$target}", 0, null, ['path' => $path]);
        }

        $data = null;
        if ($this->extension === 'php') {
            $data = require $path;
        } elseif ($this->extension === 'json') {
            $raw = file_get_contents($path);
            $data = is_string($raw) ? json_decode($raw, true) : null;
        }

        if (!is_array($data)) {
            throw new ConfigurationException("Target config must return array: {$path}");
        }

        return TargetConfig::fromArray($data);
    }
}
