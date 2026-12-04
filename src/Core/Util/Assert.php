<?php
declare(strict_types=1);

namespace Winglet\Client\Core\Util;

use Winglet\Client\Core\Exception\ValidationException;

final class Assert
{
    public static function key(array $arr, string $key, string $message = ''): void
    {
        if (!array_key_exists($key, $arr)) {
            throw new ValidationException($message !== '' ? $message : "Missing key: {$key}");
        }
    }

    public static function string(mixed $v, string $message = 'Expected string'): string
    {
        if (!is_string($v)) {
            throw new ValidationException($message);
        }
        return $v;
    }

    public static function array(mixed $v, string $message = 'Expected array'): array
    {
        if (!is_array($v)) {
            throw new ValidationException($message);
        }
        return $v;
    }

    public static function bool(mixed $v, string $message = 'Expected boolean'): bool
    {
        if (!is_bool($v)) {
            throw new ValidationException($message);
        }
        return $v;
    }
}
