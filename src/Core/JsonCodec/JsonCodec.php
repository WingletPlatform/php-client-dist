<?php
declare(strict_types=1);

namespace Winglet\Client\Core\JsonCodec;

use JsonException;

/** Strict lossless JSON syntax codec with schema-directed application mapping. */
final class JsonCodec
{
    private const DECIMAL_MAX = '79228162514264337593543950335';

    public static function decode(string $json, CodecLimits $limits): mixed
    {
        return (new JsonParser($json, $limits))->parse();
    }

    /** @param array<string,mixed> $schema */
    public static function decodeTyped(string $json, array $schema, CodecLimits $limits): mixed
    {
        return self::mapDecoded(self::decode($json, $limits), $schema, '$');
    }

    /** @param array<string,mixed> $schema */
    public static function encodeTyped(mixed $value, array $schema, CodecLimits $limits): string
    {
        $nodes = 0;
        $members = 0;
        $mapped = self::mapEncoded($value, $schema, '$', 0, $nodes, $members, $limits);
        $json = self::write($mapped, 0, $nodes, $members, $limits);
        if (strlen($json) > $limits->bodyBytes) throw new JsonCodecException('JSON body byte limit exceeded.');
        return $json;
    }

    private static function mapDecoded(mixed $value, array $schema, string $path): mixed
    {
        if (($schema['type'] ?? null) === 'any') return $value;
        if ($value === null) {
            if (($schema['nullable'] ?? false) === true) return null;
            throw new JsonCodecException($path . ': null is not allowed.');
        }
        return match ($schema['type'] ?? null) {
            'string' => is_string($value) ? $value : throw new JsonCodecException($path . ': expected a string.'),
            'boolean' => is_bool($value) ? $value : throw new JsonCodecException($path . ': expected a boolean.'),
            'int32' => self::decodeInt($value, 32, $path),
            'int64' => self::decodeInt($value, 64, $path, $schema),
            'double' => self::decodeDouble($value, $path),
            'decimal' => self::decodeDecimal($value, $path, $schema),
            'array' => self::mapArrayDecoded($value, $schema, $path),
            'object' => self::mapObjectDecoded($value, $schema, $path),
            default => throw new JsonCodecException($path . ': unsupported schema type.'),
        };
    }

    private static function decodeInt(mixed $value, int $bits, string $path, array $schema = []): int
    {
        if (!$value instanceof JsonNumber || preg_match('/\A-?(?:0|[1-9][0-9]*)\z/D', $value->token) !== 1) {
            throw new JsonCodecException($path . ': expected an integral JSON number token.');
        }
        $min = $bits === 32 ? '-2147483648' : '-9223372036854775808';
        $max = $bits === 32 ? '2147483647' : '9223372036854775807';
        $token = $value->token;
        $negative = str_starts_with($token, '-');
        $digits = ltrim($negative ? substr($token, 1) : $token, '0');
        $digits = $digits === '' ? '0' : $digits;
        $bound = $negative ? substr($min, 1) : $max;
        if (strlen($digits) > strlen($bound) || (strlen($digits) === strlen($bound) && strcmp($digits, $bound) > 0)) {
            throw new JsonCodecException($path . ': signed Int' . $bits . ' range exceeded.');
        }
        if (isset($schema['minimum']) && (int) $token < $schema['minimum']) throw new JsonCodecException($path . ': minimum exceeded.');
        if (isset($schema['maximum']) && (int) $token > $schema['maximum']) throw new JsonCodecException($path . ': maximum exceeded.');
        return (int) $token;
    }

    private static function decodeDouble(mixed $value, string $path): float
    {
        if (!$value instanceof JsonNumber) throw new JsonCodecException($path . ': expected a JSON number token.');
        $number = (float) $value->token;
        if (!is_finite($number)) throw new JsonCodecException($path . ': double must be finite.');
        return $number;
    }

    private static function decodeDecimal(mixed $value, string $path, array $schema): string
    {
        if (!$value instanceof JsonNumber) throw new JsonCodecException($path . ': expected a JSON decimal number token.');
        self::validateDecimal($value->token, $path, isset($schema['maxScale']) ? (int) $schema['maxScale'] : 28);
        if (($schema['positive'] ?? false) === true && self::isNonPositive($value->token)) {
            throw new JsonCodecException($path . ': decimal must be positive.');
        }
        return $value->token;
    }

    private static function mapArrayDecoded(mixed $value, array $schema, string $path): array
    {
        if (!is_array($value)) throw new JsonCodecException($path . ': expected an array.');
        $out = [];
        foreach ($value as $i => $item) $out[] = self::mapDecoded($item, $schema['items'] ?? [], $path . '[' . $i . ']');
        return $out;
    }

    private static function mapObjectDecoded(mixed $value, array $schema, string $path): \stdClass
    {
        if (!$value instanceof JsonObject) throw new JsonCodecException($path . ': expected an object.');
        $properties = $schema['properties'] ?? [];
        $required = $schema['required'] ?? [];
        $out = new \stdClass();
        foreach ($required as $key) if (!$value->has($key)) throw new JsonCodecException($path . '.' . $key . ': required field is missing.');
        foreach ($value->members() as [$key, $member]) {
            if (!array_key_exists($key, $properties)) throw new JsonCodecException($path . '.' . $key . ': field has no declared schema.');
            $out->{$key} = self::mapDecoded($member, $properties[$key], $path . '.' . $key);
        }
        return $out;
    }

    private static function mapEncoded(mixed $value, array $schema, string $path, int $depth, int &$nodes, int &$members, CodecLimits $limits): mixed
    {
        if ($depth > $limits->depth) throw new JsonCodecException($path . ': JSON depth limit exceeded.');
        if (++$nodes > $limits->nodes) throw new JsonCodecException($path . ': JSON node limit exceeded.');
        $type = $schema['type'] ?? null;
        if ($type === 'any') return self::mapUntyped($value, $path, $depth, $nodes, $members, $limits, false);
        if ($value === null) {
            if (($schema['nullable'] ?? false) === true) return null;
            throw new JsonCodecException($path . ': null is not allowed.');
        }
        if ($type === 'string') {
            if (!is_string($value)) throw new JsonCodecException($path . ': expected a string.');
            self::checkString($value, $limits, $path);
            return $value;
        }
        if ($type === 'boolean') {
            if (!is_bool($value)) throw new JsonCodecException($path . ': expected a boolean.');
            return $value;
        }
        if ($type === 'int32' || $type === 'int64') {
            $bits = $type === 'int32' ? 32 : 64;
            if (!is_int($value)) throw new JsonCodecException($path . ': expected a PHP int.');
            $min = $bits === 32 ? -2147483648 : PHP_INT_MIN;
            $max = $bits === 32 ? 2147483647 : PHP_INT_MAX;
            if ($value < $min || $value > $max) throw new JsonCodecException($path . ': signed Int' . $bits . ' range exceeded.');
            if (isset($schema['minimum']) && $value < $schema['minimum']) throw new JsonCodecException($path . ': minimum exceeded.');
            if (isset($schema['maximum']) && $value > $schema['maximum']) throw new JsonCodecException($path . ': maximum exceeded.');
            return new JsonNumber((string) $value);
        }
        if ($type === 'decimal') {
            if (!is_string($value)) throw new JsonCodecException($path . ': expected an exact decimal string.');
            $scale = isset($schema['maxScale']) ? (int) $schema['maxScale'] : 28;
            self::validateDecimal($value, $path, $scale);
            if (($schema['positive'] ?? false) === true && self::isNonPositive($value)) throw new JsonCodecException($path . ': decimal must be positive.');
            return new JsonNumber($value);
        }
        if ($type === 'double') {
            if (!is_float($value) && !is_int($value)) throw new JsonCodecException($path . ': expected a finite PHP float.');
            if (!is_finite((float) $value)) throw new JsonCodecException($path . ': double must be finite.');
            return (float) $value;
        }
        if ($type === 'array') {
            if (!is_array($value) || !array_is_list($value)) throw new JsonCodecException($path . ': expected a list.');
            $out = [];
            foreach ($value as $i => $item) {
                if (++$members > $limits->members) throw new JsonCodecException($path . ': JSON member limit exceeded.');
                $out[] = self::mapEncoded($item, $schema['items'] ?? [], $path . '[' . $i . ']', $depth + 1, $nodes, $members, $limits);
            }
            return $out;
        }
        if ($type === 'object') {
            if (!$value instanceof \stdClass) throw new JsonCodecException($path . ': expected stdClass to represent an object.');
            $properties = $schema['properties'] ?? [];
            $required = $schema['required'] ?? [];
            $out = new JsonObject();
            $vars = get_object_vars($value);
            foreach ($required as $key) if (!array_key_exists($key, $vars)) throw new JsonCodecException($path . '.' . $key . ': required field is missing.');
            foreach ($vars as $key => $item) {
                if (!array_key_exists($key, $properties)) throw new JsonCodecException($path . '.' . $key . ': field has no declared schema.');
                self::checkString((string) $key, $limits, $path);
                if (++$members > $limits->members) throw new JsonCodecException($path . ': JSON member limit exceeded.');
                $out->set((string) $key, self::mapEncoded($item, $properties[$key], $path . '.' . $key, $depth + 1, $nodes, $members, $limits));
            }
            return $out;
        }
        throw new JsonCodecException($path . ': unsupported schema type.');
    }

    private static function mapUntyped(mixed $value, string $path, int $depth, int &$nodes, int &$members, CodecLimits $limits, bool $countNode = true): mixed
    {
        if ($depth > $limits->depth || ($countNode && ++$nodes > $limits->nodes)) throw new JsonCodecException($path . ': JSON complexity limit exceeded.');
        if ($value instanceof JsonNumber) return new JsonNumber($value->token);
        if ($value === null || is_bool($value) || is_int($value) || is_string($value)) {
            if (is_string($value)) self::checkString($value, $limits, $path);
            return $value;
        }
        if (is_float($value)) {
            if (!is_finite($value)) throw new JsonCodecException($path . ': double must be finite.');
            return $value;
        }
        if (is_array($value) && array_is_list($value)) {
            $out = [];
            foreach ($value as $i => $item) {
                if (++$members > $limits->members) throw new JsonCodecException($path . ': JSON member limit exceeded.');
                $out[] = self::mapUntyped($item, $path . '[' . $i . ']', $depth + 1, $nodes, $members, $limits);
            }
            return $out;
        }
        if ($value instanceof \stdClass) {
            $object = new JsonObject();
            foreach (get_object_vars($value) as $key => $item) {
                if (++$members > $limits->members) throw new JsonCodecException($path . ': JSON member limit exceeded.');
                $object->set((string) $key, self::mapUntyped($item, $path . '.' . $key, $depth + 1, $nodes, $members, $limits));
            }
            return $object;
        }
        if ($value instanceof JsonObject) {
            $object = new JsonObject();
            foreach ($value->members() as [$key, $item]) {
                if (++$members > $limits->members) throw new JsonCodecException($path . ': JSON member limit exceeded.');
                self::checkString($key, $limits, $path);
                $object->set($key, self::mapUntyped($item, $path . '.' . $key, $depth + 1, $nodes, $members, $limits));
            }
            return $object;
        }
        throw new JsonCodecException($path . ': unsupported untyped value.');
    }

    private static function write(mixed $value, int $depth, int &$nodes, int &$members, CodecLimits $limits): string
    {
        if ($depth > $limits->depth || ++$nodes > $limits->nodes) throw new JsonCodecException('JSON output complexity limit exceeded.');
        if ($value instanceof JsonNumber) {
            if (strlen($value->token) > $limits->numberTokenBytes) throw new JsonCodecException('JSON number token byte limit exceeded.');
            return $value->token;
        }
        if ($value === null) return 'null';
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_int($value) || is_float($value)) {
            try { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES); }
            catch (JsonException $e) { throw new JsonCodecException('Value cannot be represented as JSON.', 0, $e); }
        }
        if (is_string($value)) return self::quote($value, $limits);
        if (is_array($value)) {
            if (!array_is_list($value)) throw new JsonCodecException('Associative arrays are ambiguous JSON objects.');
            $parts = [];
            foreach ($value as $item) {
                if (++$members > $limits->members) throw new JsonCodecException('JSON member limit exceeded.');
                $parts[] = self::write($item, $depth + 1, $nodes, $members, $limits);
            }
            return '[' . implode(',', $parts) . ']';
        }
        if ($value instanceof JsonObject) {
            $parts = [];
            foreach ($value->members() as [$key, $member]) {
                if (++$members > $limits->members) throw new JsonCodecException('JSON member limit exceeded.');
                $parts[] = self::quote($key, $limits) . ':' . self::write($member, $depth + 1, $nodes, $members, $limits);
            }
            return '{' . implode(',', $parts) . '}';
        }
        throw new JsonCodecException('Unsupported JSON value.');
    }

    private static function quote(string $value, CodecLimits $limits): string
    {
        self::checkString($value, $limits, 'JSON string');
        try { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
        catch (JsonException $e) { throw new JsonCodecException('Invalid UTF-8 string cannot be represented as JSON.', 0, $e); }
    }

    private static function checkString(string $value, CodecLimits $limits, string $path): void
    {
        if (strlen($value) > $limits->stringBytes) throw new JsonCodecException($path . ': JSON string byte limit exceeded.');
        if (preg_match('//u', $value) !== 1) throw new JsonCodecException($path . ': malformed UTF-8 string.');
    }

    private static function validateDecimal(string $token, string $path, int $maxScale): void
    {
        if (strlen($token) > 4096 || $maxScale < 0 || $maxScale > 28
            || preg_match('/\A(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?\z/D', $token, $m) !== 1) {
            throw new JsonCodecException($path . ': invalid or oversized decimal token.');
        }
        $expText = $m[4] ?? '0';
        $expNegative = str_starts_with($expText, '-');
        $expDigits = ltrim($expNegative || str_starts_with($expText, '+') ? substr($expText, 1) : $expText, '0');
        $expDigits = $expDigits === '' ? '0' : $expDigits;
        if (strlen($expDigits) > 4 || (strlen($expDigits) === 4 && strcmp($expDigits, '1000') > 0)) {
            throw new JsonCodecException($path . ': decimal exponent is out of range.');
        }
        $exp = (int) (($expNegative ? '-' : '') . $expDigits);
        $fraction = $m[3] ?? '';
        $digits = ltrim($m[2] . $fraction, '0');
        if ($digits === '') return; // exact zero remains representable at every bounded exponent
        $scale = strlen($fraction) - $exp;
        while ($scale > 0 && str_ends_with($digits, '0')) { $digits = substr($digits, 0, -1); --$scale; }
        if ($scale < 0) {
            if (strlen($digits) - $scale > strlen(self::DECIMAL_MAX)) throw new JsonCodecException($path . ': .NET decimal range exceeded.');
            $digits .= str_repeat('0', -$scale);
            $scale = 0;
        }
        if ($scale > 28 || $scale > $maxScale) throw new JsonCodecException($path . ': decimal scale exceeds ' . $maxScale . '.');
        if (strlen($digits) > strlen(self::DECIMAL_MAX) || (strlen($digits) === strlen(self::DECIMAL_MAX) && strcmp($digits, self::DECIMAL_MAX) > 0)) {
            throw new JsonCodecException($path . ': .NET decimal range exceeded.');
        }
    }

    private static function isNonPositive(string $token): bool
    {
        if (!preg_match('/\A(-?)(0|[1-9][0-9]*)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?\z/D', $token, $m)) return true;
        if ($m[1] === '-') return true;
        return trim($m[2] . ($m[3] ?? ''), '0') === '';
    }
}
