<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr7;

trait MessageTrait
{
    /** @var array<string, array<int,string>> */
    private array $headers = [];

    private string $protocolVersion = '1.1';

    public function getProtocolVersion(): string { return $this->protocolVersion; }
    public function withProtocolVersion(string $version): self { $c = clone $this; $c->protocolVersion = $version; return $c; }

    /** @return array<string, array<int,string>> */
    public function getHeaders(): array { return $this->headers; }

    public function hasHeader(string $name): bool
    {
        $k = strtolower($name);
        foreach ($this->headers as $hn => $_) {
            if (strtolower($hn) === $k) return true;
        }
        return false;
    }

    /** @return list<string> */
    public function getHeader(string $name): array
    {
        $k = strtolower($name);
        foreach ($this->headers as $hn => $vals) {
            if (strtolower($hn) === $k) return $vals;
        }
        return [];
    }

    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    public function withHeader(string $name, $value): self
    {
        $c = clone $this;
        $c->headers[$name] = self::normalizeHeaderValue($value);
        return $c;
    }

    public function withAddedHeader(string $name, $value): self
    {
        $c = clone $this;
        $vals = self::normalizeHeaderValue($value);
        $existing = $c->getHeader($name);
        $c->headers[$name] = array_merge($existing, $vals);
        return $c;
    }

    public function withoutHeader(string $name): self
    {
        $c = clone $this;
        $k = strtolower($name);
        foreach (array_keys($c->headers) as $hn) {
            if (strtolower($hn) === $k) unset($c->headers[$hn]);
        }
        return $c;
    }

    /** @return list<string> */
    private static function normalizeHeaderValue(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (is_array($value)) {
            return array_values(array_map(static fn (mixed $item): string => (string)$item, $value));
        }

        return [(string)$value];
    }
}
