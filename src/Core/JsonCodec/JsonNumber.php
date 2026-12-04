<?php
declare(strict_types=1);

namespace Winglet\Client\Core\JsonCodec;

use InvalidArgumentException;

/**
 * Immutable syntactically valid JSON number lexeme; construction never accepts raw JSON fragments.
 * Value-model concept derived from mbolli/php-ron 0.5.0 (MIT), commit
 * 0224dc0ff32718e5807266e7edec2536f703e77a; this implementation is independently
 * validated and recorded in docs/json-codec-maintenance.md.
 */
final class JsonNumber
{
    public function __construct(public readonly string $token)
    {
        if (preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/D', $token) !== 1) {
            throw new InvalidArgumentException('Invalid JSON number token.');
        }
    }
}
