<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Psr7;

use Psr\Http\Message\StreamInterface;

final class Stream implements StreamInterface
{
    /** @var resource|null */
    private $resource;

    public function __construct($resource)
    {
        $this->resource = $resource;
    }

    public static function fromString(string $content): self
    {
        $r = fopen('php://temp', 'r+');
        fwrite($r, $content);
        rewind($r);
        return new self($r);
    }

    public function __toString(): string
    {
        if (!$this->resource) return '';
        try {
            $this->seek(0);
            return (string)stream_get_contents($this->resource);
        } catch (\Throwable) {
            return '';
        }
    }

    public function close(): void
    {
        if ($this->resource) {
            fclose($this->resource);
            $this->resource = null;
        }
    }

    public function detach()
    {
        $r = $this->resource;
        $this->resource = null;
        return $r;
    }

    public function getSize(): ?int
    {
        if (!$this->resource) return null;
        $stats = fstat($this->resource);
        return is_array($stats) ? (int)$stats['size'] : null;
    }

    public function tell(): int
    {
        if (!$this->resource) throw new \RuntimeException('Stream detached');
        $pos = ftell($this->resource);
        if ($pos === false) throw new \RuntimeException('Unable to tell');
        return $pos;
    }

    public function eof(): bool
    {
        return !$this->resource || feof($this->resource);
    }

    public function isSeekable(): bool
    {
        if (!$this->resource) return false;
        $meta = stream_get_meta_data($this->resource);
        return (bool)$meta['seekable'];
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if (!$this->resource) throw new \RuntimeException('Stream detached');
        if (fseek($this->resource, $offset, $whence) !== 0) {
            throw new \RuntimeException('Unable to seek');
        }
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        if (!$this->resource) return false;
        $meta = stream_get_meta_data($this->resource);
        $mode = (string)$meta['mode'];
        return str_contains($mode, 'w') || str_contains($mode, '+') || str_contains($mode, 'a') || str_contains($mode, 'x') || str_contains($mode, 'c');
    }

    public function write(string $string): int
    {
        if (!$this->resource) throw new \RuntimeException('Stream detached');
        $n = fwrite($this->resource, $string);
        if ($n === false) throw new \RuntimeException('Unable to write');
        return $n;
    }

    public function isReadable(): bool
    {
        if (!$this->resource) return false;
        $meta = stream_get_meta_data($this->resource);
        $mode = (string)$meta['mode'];
        return str_contains($mode, 'r') || str_contains($mode, '+');
    }

    public function read(int $length): string
    {
        if (!$this->resource) throw new \RuntimeException('Stream detached');
        $data = fread($this->resource, $length);
        if ($data === false) throw new \RuntimeException('Unable to read');
        return $data;
    }

    public function getContents(): string
    {
        if (!$this->resource) throw new \RuntimeException('Stream detached');
        $data = stream_get_contents($this->resource);
        if ($data === false) throw new \RuntimeException('Unable to get contents');
        return $data;
    }

    public function getMetadata(?string $key = null): mixed
    {
        if (!$this->resource) return $key === null ? [] : null;
        $meta = stream_get_meta_data($this->resource);
        if ($key === null) return $meta;
        return $meta[$key] ?? null;
    }
}
