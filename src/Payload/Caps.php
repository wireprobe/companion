<?php

namespace Wireprobe\Companion\Payload;

/**
 * Every cap the package applies, in one place, each set BELOW the extension's
 * (M6.2 §6): the extension's caps in its protocol are the backstop, never the
 * working limit, so a payload the package emits is never cut by the reader. A
 * cap that fires marks `truncated` at the level it cut and adds a note.
 *
 * The extension's value is in each comment; a test holds every pair to "below"
 * by reading the vendored schema.
 */
final class Caps
{
    /** UTF-8 bytes of one payload, script-safe encoded (extension: 128 KiB, dropped whole above it). */
    public const PAYLOAD_BYTES = 96 * 1024;

    /** Components per payload (extension: 100). */
    public const COMPONENTS = 80;

    /** Query rows per component, and at request level (extension: 100). */
    public const ROWS = 80;

    /** Stored variants per row (extension: 25). */
    public const VARIANTS = 20;

    /** Cross-component rollup entries (extension: 25). */
    public const ACROSS = 20;

    /** Bindings per variant (extension: 50). */
    public const BINDINGS = 40;

    /** Execution numbers listed per query row, `runs` (extension: 50). */
    public const RUNS = 40;

    /** Characters of one string binding (extension: 512). */
    public const BINDING_CHARS = 384;

    /** Characters of a statement shape or a sample (extension: 4096). */
    public const SQL_CHARS = 3072;

    /** Validation entries per component (extension: 50). */
    public const VALIDATION = 40;

    /** Messages, and rule names, per validation key (extension: 10). */
    public const MESSAGES = 8;

    /** Characters of a message or a note's text (extension: 1024). */
    public const MESSAGE_CHARS = 768;

    /** Effects per component (extension: 50). */
    public const EFFECTS = 40;

    /** Notes per payload (extension: 16). */
    public const NOTES = 12;

    /** Characters of ids, names, tables, columns, connections, keys, rule names, environments (extension: 256). */
    public const NAME_CHARS = 192;

    /** Characters of an origin path (extension: 512); a longer one is dropped, never cut. */
    public const ORIGIN_CHARS = 384;

    /** The query collector's own, with no counterpart in the extension: shapes held per request. */
    public const SHAPES = 400;

    /** …and backtraces taken per request (`origin` costs one per new row). */
    public const BACKTRACES = 200;

    /** …and statements whose scan is kept for reuse, by count and by SQL bytes; past either, scanned each time. */
    public const SCANS = 512;

    public const SCAN_BYTES = 1024 * 1024;

    /**
     * SQL as the collector holds it: one character past the emitted cap, so the
     * emitter still knows to mark it cut, and nothing larger is kept in memory.
     */
    public static function keep(string $sql): string
    {
        return strlen($sql) > self::SQL_CHARS ? mb_substr($sql, 0, self::SQL_CHARS + 1) : $sql;
    }

    /** @param-out bool $clipped */
    public static function clip(string $value, int $max, bool &$clipped): string
    {
        if (mb_strlen($value) <= $max) {
            return $value;
        }

        $clipped = true;

        return mb_substr($value, 0, $max);
    }
}
