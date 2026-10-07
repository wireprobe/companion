<?php

namespace Wireprobe\Companion\Queries;

/**
 * One lexical pass over a statement, dialect-aware, never a parser. It knows
 * where string literals, quoted identifiers and comments begin and end, which
 * is all three of its readers need: the normalizer (blank single-quoted
 * contents), the classifier (every identifier) and the literal-free check
 * (any literal or comment at all).
 *
 * Quoting, as Laravel's grammars write it (M6.2 unit 1, pin 4): backticks on
 * MySQL and MariaDB, double quotes on Postgres and SQLite, brackets on SQL
 * Server. A `"` opens a STRING on MySQL, MariaDB and SQL Server —
 * conservatively, since ANSI_QUOTES or QUOTED_IDENTIFIER would make it an
 * identifier — and an identifier elsewhere.
 */
final class SqlScanner
{
    /** @var list<string> every identifier segment outside strings and comments, lower-cased */
    public array $identifiers = [];

    /** A string literal of any kind (single, double where it is a string, dollar-quoted). */
    public bool $literal = false;

    /** A comment of any kind. */
    public bool $comment = false;

    /** The statement with every single-quoted string's contents replaced by `?`. */
    public string $normalized = '';

    public static function scan(string $sql, string $driver): self
    {
        $scan = new self;
        $mysql = in_array($driver, ['mysql', 'mariadb'], true);
        $doubleIsString = $mysql || $driver === 'sqlsrv';
        $length = strlen($sql);
        $out = '';
        $i = 0;

        while ($i < $length) {
            $c = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($c === "'") {
                $end = self::closing($sql, $i, "'", $mysql);
                $scan->literal = true;
                $out .= "'?'";
                $i = $end + 1;

                continue;
            }

            if ($c === '"') {
                $end = self::closing($sql, $i, '"', $mysql);
                if ($doubleIsString) {
                    $scan->literal = true;
                } else {
                    $scan->identifiers[] = strtolower(str_replace('""', '"', substr($sql, $i + 1, $end - $i - 1)));
                }
                $out .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;

                continue;
            }

            if ($c === '`' || $c === '[') {
                $close = $c === '`' ? '`' : ']';
                $end = strpos($sql, $close, $i + 1);
                $end = $end === false ? $length - 1 : $end;
                $scan->identifiers[] = strtolower(substr($sql, $i + 1, $end - $i - 1));
                $out .= substr($sql, $i, $end - $i + 1);
                $i = $end + 1;

                continue;
            }

            if ($driver === 'pgsql' && $c === '$' && preg_match('/\G\$([A-Za-z_][A-Za-z0-9_]*)?\$/', $sql, $m, 0, $i)) {
                $tag = $m[0];
                $end = strpos($sql, $tag, $i + strlen($tag));
                $end = $end === false ? $length : $end + strlen($tag);
                $scan->literal = true;
                $out .= substr($sql, $i, $end - $i);
                $i = $end;

                continue;
            }

            if (($c === '-' && $next === '-') || ($mysql && $c === '#')) {
                $end = strpos($sql, "\n", $i);
                $end = $end === false ? $length : $end;
                $scan->comment = true;
                $out .= substr($sql, $i, $end - $i);
                $i = $end;

                continue;
            }

            if ($c === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $end = $end === false ? $length : $end + 2;
                $scan->comment = true;
                $out .= substr($sql, $i, $end - $i);
                $i = $end;

                continue;
            }

            if (ctype_alpha($c) || $c === '_') {
                preg_match('/\G[A-Za-z_][A-Za-z0-9_$]*/', $sql, $m, 0, $i);
                $word = $m[0] ?? $c;
                $scan->identifiers[] = strtolower($word);
                $out .= $word;
                $i += strlen($word);

                continue;
            }

            $out .= $c;
            $i++;
        }

        $scan->normalized = $out;

        return $scan;
    }

    /** Index of the quote closing the one at $start; a doubled quote is an escape, and on MySQL so is a backslash. */
    private static function closing(string $sql, int $start, string $quote, bool $backslash): int
    {
        $length = strlen($sql);
        for ($i = $start + 1; $i < $length; $i++) {
            if ($backslash && $sql[$i] === '\\') {
                $i++;

                continue;
            }
            if ($sql[$i] === $quote) {
                if (($sql[$i + 1] ?? '') === $quote) {
                    $i++;

                    continue;
                }

                return $i;
            }
        }

        return $length - 1;
    }

    public function literalFree(): bool
    {
        return ! $this->literal && ! $this->comment;
    }
}
