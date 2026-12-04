<?php
declare(strict_types=1);

namespace Winglet\Client\Core\JsonCodec;

/**
 * Restricted derivative of mbolli/php-ron 0.5.0 JsonParser.
 * Source pin: 0224dc0ff32718e5807266e7edec2536f703e77a; source hash:
 * poc/numeric-codec/deep-review/corpus-manifest.json. Eventteri changes are
 * recorded in docs/json-codec-maintenance.md. This parser handles JSON only.
 */
final class JsonParser
{
    private const WS = " \t\n\r";
    private int $position = 0;
    private int $nodes = 0;
    private int $members = 0;
    private readonly int $length;

    public function __construct(private readonly string $source, private readonly CodecLimits $limits)
    {
        $this->length = strlen($source);
        if ($this->length > $limits->bodyBytes) throw new JsonCodecException('JSON body byte limit exceeded.');
        if (preg_match('//u', $source) !== 1) throw new JsonCodecException('Malformed UTF-8 in JSON input.');
    }

    public function parse(): mixed
    {
        $value = $this->value(0);
        $this->whitespace();
        if ($this->position !== $this->length) throw $this->error('Trailing JSON input');
        return $value;
    }

    private function value(int $depth): mixed
    {
        $this->whitespace();
        if ($depth > $this->limits->depth) throw $this->error('JSON depth limit exceeded');
        if (++$this->nodes > $this->limits->nodes) throw $this->error('JSON node limit exceeded');
        if ($this->position >= $this->length) throw $this->error('Expected JSON value');
        return match ($this->source[$this->position]) {
            '{' => $this->object($depth),
            '[' => $this->array($depth),
            '"' => $this->string(),
            't' => $this->literal('true', true),
            'f' => $this->literal('false', false),
            'n' => $this->literal('null', null),
            default => $this->number(),
        };
    }

    private function object(int $depth): JsonObject
    {
        ++$this->position;
        $object = new JsonObject();
        $this->whitespace();
        if ($this->take('}')) return $object;
        while (true) {
            $this->whitespace();
            if ($this->position >= $this->length || $this->source[$this->position] !== '"') throw $this->error('Expected JSON object key');
            $key = $this->string();
            if (strlen($key) > $this->limits->stringBytes) throw $this->error('JSON string byte limit exceeded');
            if ($object->has($key)) throw $this->error('Duplicate JSON object key');
            $this->whitespace();
            if (!$this->take(':')) throw $this->error('Expected colon');
            if (++$this->members > $this->limits->members) throw $this->error('JSON member limit exceeded');
            $object->set($key, $this->value($depth + 1));
            $this->whitespace();
            if ($this->take('}')) return $object;
            if (!$this->take(',')) throw $this->error('Expected comma or object end');
        }
    }

    /** @return list<mixed> */
    private function array(int $depth): array
    {
        ++$this->position;
        $result = [];
        $this->whitespace();
        if ($this->take(']')) return $result;
        while (true) {
            if (++$this->members > $this->limits->members) throw $this->error('JSON member limit exceeded');
            $result[] = $this->value($depth + 1);
            $this->whitespace();
            if ($this->take(']')) return $result;
            if (!$this->take(',')) throw $this->error('Expected comma or array end');
        }
    }

    private function string(): string
    {
        ++$this->position;
        $start = $this->position;
        $result = '';
        while ($this->position < $this->length) {
            $c = $this->source[$this->position];
            if ($c === '"') {
                $result .= substr($this->source, $start, $this->position - $start);
                ++$this->position;
                if (strlen($result) > $this->limits->stringBytes) throw $this->error('JSON string byte limit exceeded');
                return $result;
            }
            if (ord($c) < 0x20) throw $this->error('Control character in JSON string');
            if ($c !== '\\') { ++$this->position; continue; }
            $result .= substr($this->source, $start, $this->position - $start);
            ++$this->position;
            if ($this->position >= $this->length) throw $this->error('Incomplete JSON escape');
            $escape = $this->source[$this->position++];
            $result .= match ($escape) {
                '"' => '"', '\\' => '\\', '/' => '/', 'b' => "\x08", 'f' => "\x0c",
                'n' => "\n", 'r' => "\r", 't' => "\t", 'u' => $this->unicodeEscape(),
                default => throw $this->error('Invalid JSON escape'),
            };
            $start = $this->position;
        }
        throw $this->error('Unterminated JSON string');
    }

    private function unicodeEscape(): string
    {
        $high = $this->hex4();
        if ($high >= 0xD800 && $high <= 0xDBFF) {
            if (substr($this->source, $this->position, 2) !== '\\u') throw $this->error('Unpaired high surrogate');
            $this->position += 2;
            $low = $this->hex4();
            if ($low < 0xDC00 || $low > 0xDFFF) throw $this->error('Invalid low surrogate');
            $point = 0x10000 + (($high - 0xD800) << 10) + ($low - 0xDC00);
        } elseif ($high >= 0xDC00 && $high <= 0xDFFF) {
            throw $this->error('Unpaired low surrogate');
        } else {
            $point = $high;
        }
        return self::encodeCodePoint($point);
    }

    private function hex4(): int
    {
        $hex = substr($this->source, $this->position, 4);
        if (strlen($hex) !== 4 || preg_match('/\A[0-9a-fA-F]{4}\z/D', $hex) !== 1) throw $this->error('Invalid Unicode escape');
        $this->position += 4;
        return hexdec($hex);
    }

    private static function encodeCodePoint(int $p): string
    {
        if ($p < 0x80) return chr($p);
        if ($p < 0x800) return chr(0xC0 | ($p >> 6)) . chr(0x80 | ($p & 0x3F));
        if ($p < 0x10000) return chr(0xE0 | ($p >> 12)) . chr(0x80 | (($p >> 6) & 0x3F)) . chr(0x80 | ($p & 0x3F));
        return chr(0xF0 | ($p >> 18)) . chr(0x80 | (($p >> 12) & 0x3F)) . chr(0x80 | (($p >> 6) & 0x3F)) . chr(0x80 | ($p & 0x3F));
    }

    private function number(): JsonNumber
    {
        if (preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $this->source, $m, 0, $this->position) !== 1) {
            throw $this->error('Invalid JSON token');
        }
        $token = $m[0];
        if (strlen($token) > $this->limits->numberTokenBytes) throw $this->error('JSON number token byte limit exceeded');
        $this->position += strlen($token);
        return new JsonNumber($token);
    }

    private function literal(string $word, mixed $value): mixed
    {
        if (substr($this->source, $this->position, strlen($word)) !== $word) throw $this->error('Invalid JSON literal');
        $this->position += strlen($word);
        return $value;
    }

    private function whitespace(): void
    {
        while ($this->position < $this->length && str_contains(self::WS, $this->source[$this->position])) ++$this->position;
    }

    private function take(string $char): bool
    {
        if (($this->source[$this->position] ?? null) !== $char) return false;
        ++$this->position;
        return true;
    }

    private function error(string $message): JsonCodecException
    {
        return new JsonCodecException($message . ' at byte ' . $this->position . '.');
    }
}
