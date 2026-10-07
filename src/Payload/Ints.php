<?php

namespace Wireprobe\Companion\Payload;

/** Every integer in the payload stays within what JSON parsing keeps exact: ±(2^53 − 1). */
final class Ints
{
    public const MAX = 9007199254740991;

    public static function safe(int $value): int
    {
        return max(-self::MAX, min(self::MAX, $value));
    }
}
