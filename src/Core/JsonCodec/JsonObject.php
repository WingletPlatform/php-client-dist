<?php
declare(strict_types=1);

namespace Winglet\Client\Core\JsonCodec;

/**
 * Ordered object preserving string keys, including numeric-looking keys.
 * Value-model concept derived from mbolli/php-ron 0.5.0 (MIT), commit
 * 0224dc0ff32718e5807266e7edec2536f703e77a; tombstone indexing is an Eventteri Oy change.
 */
final class JsonObject
{
    /** @var list<array{key:string,value:mixed,active:bool}> */
    private array $entries = [];
    /** @var array<string,int> */
    private array $latest = [];

    public function set(string $key, mixed $value): void
    {
        if (isset($this->latest[$key])) {
            $this->entries[$this->latest[$key]]['active'] = false;
        }
        $i = count($this->entries);
        $this->entries[] = ['key' => $key, 'value' => $value, 'active' => true];
        $this->latest[$key] = $i;
    }

    public function has(string $key): bool { return isset($this->latest[$key]); }
    public function get(string $key): mixed { return $this->entries[$this->latest[$key]]['value'] ?? null; }
    public function count(): int { return count($this->latest); }

    /** @return list<array{0:string,1:mixed}> */
    public function members(): array
    {
        $result = [];
        foreach ($this->entries as $entry) {
            if ($entry['active']) $result[] = [$entry['key'], $entry['value']];
        }
        return $result;
    }
}
