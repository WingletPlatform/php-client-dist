<?php
declare(strict_types=1);

namespace Winglet\Client\Core\JsonCodec;

use InvalidArgumentException;

/** Explicit codec limits. Values are caller-selected; this class defines no production default. */
final class CodecLimits
{
    public function __construct(
        public readonly int $bodyBytes,
        public readonly int $depth,
        public readonly int $nodes,
        public readonly int $members,
        public readonly int $stringBytes,
        public readonly int $numberTokenBytes,
    ) {
        foreach ([$bodyBytes, $depth, $nodes, $members, $stringBytes, $numberTokenBytes] as $limit) {
            if ($limit < 1) {
                throw new InvalidArgumentException('Codec limits must be positive integers.');
            }
        }
    }

    /** Candidate profile for review only; production use requires an owner decision. */
    public static function reviewCandidate(): self
    {
        return new self(1_048_576, 128, 100_000, 100_000, 1_048_576, 4_096);
    }
}
