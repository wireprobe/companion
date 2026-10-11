<?php

namespace Wireprobe\Companion\Queries;

use BackedEnum;
use DateTimeInterface;
use Stringable;
use UnitEnum;
use Wireprobe\Companion\Payload\Caps;
use Wireprobe\Companion\Payload\Ints;

/** Bindings as the contract carries them: scalars only, each string and the list capped. */
final class Bindings
{
    public const MAX = Caps::BINDINGS;

    public const STRING_MAX_CHARS = Caps::BINDING_CHARS;

    /**
     * @param  array<mixed>  $bindings
     * @return array{0: list<string|int|float|bool|null>, 1: bool} the values, and whether anything was cut
     */
    public static function normalize(array $bindings): array
    {
        $cut = count($bindings) > self::MAX;
        $out = [];
        foreach (array_slice(array_values($bindings), 0, self::MAX) as $value) {
            [$value, $clipped] = self::value($value);
            $cut = $cut || $clipped;
            $out[] = $value;
        }

        return [$out, $cut];
    }

    /** @return array{0: string|int|float|bool|null, 1: bool} */
    private static function value(mixed $value): array
    {
        return match (true) {
            $value === null, is_bool($value) => [$value, false],
            is_int($value) => abs($value) > Ints::MAX ? [(string) $value, false] : [$value, false],
            is_float($value) => is_finite($value) ? [$value, false] : [(string) $value, false],
            is_string($value) => self::string($value),
            $value instanceof DateTimeInterface => [$value->format('Y-m-d H:i:s.u'), false],
            $value instanceof BackedEnum => self::value($value->value),
            $value instanceof UnitEnum => [$value->name, false],
            $value instanceof Stringable => self::string((string) $value),
            default => [get_debug_type($value), false],
        };
    }

    /** @return array{0: string, 1: bool} */
    private static function string(string $value): array
    {
        if (! mb_check_encoding($value, 'UTF-8')) {
            // Binary (a packed UUID, a hash): shown as hex, never emitted raw.
            $hex = '0x'.bin2hex(substr($value, 0, (self::STRING_MAX_CHARS - 2) >> 1));

            return [$hex, strlen($value) > (self::STRING_MAX_CHARS - 2) >> 1];
        }

        return mb_strlen($value) > self::STRING_MAX_CHARS
            ? [mb_substr($value, 0, self::STRING_MAX_CHARS), true]
            : [$value, false];
    }
}
